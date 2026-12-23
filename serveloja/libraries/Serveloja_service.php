<?php

defined('BASEPATH') or exit('No direct script access allowed');

/**
 * Regras do gateway: criação das cobranças (Pix, boleto/carnê e venda no cartão), conciliação com a API,
 * baixa automática na fatura, estorno e cancelamento.
 *
 * Sem webhook: a Serveloja aceita um webhook por evento no estabelecimento (que pode já estar em uso por outro sistema da empresa).
 * O pagamento é confirmado consultando a API — pela página do cliente (Pix), pelo cron e pelo admin. No cartão, pela
 * resposta da venda e, quando ela não basta, pela consulta da venda.
 */
class Serveloja_service
{
    // Descrição que aparece na fatura do cartão (7 a 13 letras/números, regra da Serveloja)
    const NOME_FATURA_PADRAO = 'SERVELOJABR';

    // Tentativas de cartão recusadas por IP por hora (evita teste de cartões pelo link público)
    const LIMITE_CARTAO_IP = 5;

    private $CI;
    private $api;

    public function __construct()
    {
        $this->CI = &get_instance();
        $this->CI->load->model('serveloja/serveloja_transacoes_model');
        $this->CI->load->model('invoices_model');
        $this->CI->load->model('payments_model');
    }

    /** @return Serveloja_gateway */
    public function gateway()
    {
        if (!isset($this->CI->serveloja_gateway)) {
            $this->CI->load->library('serveloja/serveloja_gateway');
        }

        return $this->CI->serveloja_gateway;
    }

    private function modelo()
    {
        return $this->CI->serveloja_transacoes_model;
    }

    public function api()
    {
        if (!$this->api) {
            $gateway   = $this->gateway();
            $this->api = new Serveloja_api([
                // Só para homologação local (ex.: API simulada); em produção a URL vem do ambiente escolhido
                'base'    => defined('SERVELOJA_API_BASE') ? SERVELOJA_API_BASE : '',
                'chave'   => $gateway->decryptSetting('api_key'),
                'sandbox' => $gateway->getSetting('sandbox') === '1',
            ]);
        }

        return $this->api;
    }

    public function configurado()
    {
        return $this->api()->configurada();
    }

    public function metodos_habilitados()
    {
        $gateway = $this->gateway();
        $metodos = [];
        foreach (Serveloja_util::METODOS as $metodo) {
            if ($gateway->getSetting('metodo_' . $metodo) === '1') {
                $metodos[] = $metodo;
            }
        }

        return $metodos;
    }

    public function descricao($invoice)
    {
        $modelo = $this->gateway()->getSetting('descricao') ?: 'Fatura {invoice_number}';

        return Serveloja_util::texto(str_replace(
            ['{invoice_number}', '{company}'],
            [format_invoice_number($invoice->id), get_option('companyname')],
            $modelo
        ), 100);
    }

    public function max_parcelas()
    {
        return max(1, min(12, (int) $this->gateway()->getSetting('cartao_max_parcelas')));
    }

    public function repassar_juros()
    {
        return $this->gateway()->getSetting('cartao_repassar_juros') === '1';
    }

    public function nome_fatura_cartao()
    {
        $valor = preg_replace('/[^A-Za-z0-9]/', '', Serveloja_util::sem_acentos($this->gateway()->getSetting('cartao_nome_fatura')));
        $valor = strtoupper(substr($valor, 0, 13));

        return strlen($valor) >= 7 ? $valor : self::NOME_FATURA_PADRAO;
    }

    /* ============================== Pagador ============================== */

    /**
     * Campos obrigatórios por método (os que faltarem no cadastro são pedidos na página de pagamento).
     */
    const CAMPOS_OBRIGATORIOS = [
        'pix'    => ['documento'],
        'boleto' => ['documento', 'email', 'telefone', 'cep', 'logradouro', 'bairro', 'cidade', 'uf'],
        'cartao' => ['documento', 'email', 'telefone'],
    ];

    /**
     * Cancelamento automático do boleto que sobrou em fatura paga: tentativas ao todo (cerca de 5 dias) e por execução do cron.
     */
    const CANCELAMENTO_TENTATIVAS = 10;
    const CANCELAMENTOS_POR_CRON  = 3;

    /**
     * Campos pedidos quando faltam, mas que não impedem a cobrança (a API aceita o boleto sem número).
     */
    const CAMPOS_OPCIONAIS = [
        'boleto' => ['numero'],
    ];

    /**
     * 2.3.3 — "Outra pessoa vai pagar": o que se pede de quem paga, por método. Tudo vem do formulário,
     * nada do cadastro. No cartão, o nome é o impresso no cartão (titular), pedido no próprio formulário.
     */
    const CAMPOS_TERCEIRO = [
        'pix'    => ['nome', 'documento'],
        'boleto' => ['nome', 'documento', 'email', 'telefone', 'cep', 'logradouro', 'numero', 'bairro', 'cidade', 'uf'],
        'cartao' => ['documento', 'email', 'telefone'],
    ];

    /**
     * Dados do pagador a partir do cliente da fatura (o informado no formulário tem prioridade).
     *
     * 2.3.3 — $terceiro: outra pessoa vai pagar. Os dados vêm só do formulário (nada do cadastro do
     * cliente, que também não é alterado), e o nome passa a ser obrigatório no Pix e no boleto.
     *
     * @return array nome, documento, email, telefone, nascimento, endereco[], faltando[metodo => campos], opcionais[metodo => campos], terceiro
     */
    public function pagador($invoice, array $informado = [], $terceiro = false)
    {
        if ($terceiro) {
            return $this->pagador_terceiro($informado);
        }

        $cliente = $invoice->client ?? $this->CI->clients_model->get($invoice->clientid);
        $contato = $this->CI->db->where('userid', $invoice->clientid)->order_by('is_primary', 'DESC')->limit(1)
            ->get(db_prefix() . 'contacts')->row();
        $cf      = function ($slug, $tipo = 'customers', $rel = null) use ($invoice) {
            return function_exists('get_custom_field_value') ? (string) get_custom_field_value($rel ?: $invoice->clientid, $slug, $tipo, false) : '';
        };
        $primeiro = function (array $candidatos, callable $normalizar) {
            foreach ($candidatos as $candidato) {
                $valor = $normalizar($candidato);
                if ($valor !== '') {
                    return $valor;
                }
            }

            return '';
        };
        $texto = function ($limite) {
            return function ($v) use ($limite) {
                return Serveloja_util::texto($v, $limite);
            };
        };

        $documento = $primeiro([
            $informado['documento'] ?? '', $cliente->vat ?? '', $cf('customers_cpf_cnpj'),
            $contato ? $cf('contacts_cpf', 'contacts', $contato->id) : '',
        ], ['Serveloja_util', 'documento']);
        $email = $primeiro([$informado['email'] ?? '', $contato->email ?? '', $cf('customers_email_do_cliente')], ['Serveloja_util', 'email']);
        $telefone = $primeiro([
            $informado['telefone'] ?? '', $contato->phonenumber ?? '', $cf('customers_whatsapp'), $cliente->phonenumber ?? '',
        ], ['Serveloja_util', 'telefone']);

        // Sem logradouro em campo próprio, número e bairro costumam estar dentro do campo Endereço do cliente. Sem a cidade
        // no cadastro, o fim do endereço pode ser ela ("Rua Tal, 123 - Itabaiana"), então o bairro é perguntado
        $separado = $cf('customers_logradouro') === '' && trim((string) ($cliente->city ?? '')) !== '' ? Serveloja_util::separar_endereco($cliente->address ?? '', $cliente->city ?? '') : [];
        $endereco = [
            'cep'         => $primeiro([$informado['cep'] ?? '', $cliente->zip ?? ''], ['Serveloja_util', 'cep']),
            'logradouro'  => $primeiro([$informado['logradouro'] ?? '', $cf('customers_logradouro'), $separado['logradouro'] ?? '', $cliente->address ?? ''], $texto(100)),
            'numero'      => $primeiro([$informado['numero'] ?? '', $cf('customers_numero_do_endere_o'), $separado['numero'] ?? ''], $texto(10)),
            'bairro'      => $primeiro([$informado['bairro'] ?? '', $cf('customers_bairro'), $separado['bairro'] ?? ''], $texto(60)),
            'complemento' => $primeiro([$informado['complemento'] ?? '', $cf('customers_complemento')], $texto(60)),
            'cidade'      => $primeiro([$informado['cidade'] ?? '', $cliente->city ?? ''], $texto(60)),
            'uf'          => $primeiro([$informado['uf'] ?? '', $cliente->state ?? ''], ['Serveloja_util', 'uf']),
        ];

        $nome_contato = $contato ? trim($contato->firstname . ' ' . $contato->lastname) : '';
        $nome         = strlen($documento) === 14 || $nome_contato === '' ? ($cliente->company ?? '') : $nome_contato;

        $dados = [
            'nome'       => Serveloja_util::texto($nome !== '' ? $nome : $nome_contato, 100),
            'documento'  => $documento,
            'email'      => $email,
            'telefone'   => $telefone,
            'nascimento' => Serveloja_util::data_nascimento($cf('customers_data_de_nascimento')),
            'endereco'   => $endereco,
        ];

        $dados['faltando'] = [];
        foreach (self::CAMPOS_OBRIGATORIOS as $metodo => $campos) {
            $dados['faltando'][$metodo] = array_values(array_filter($campos, function ($campo) use ($dados) {
                return ($dados[$campo] ?? ($dados['endereco'][$campo] ?? '')) === '';
            }));
        }
        $dados['opcionais'] = [];
        foreach (self::CAMPOS_OPCIONAIS as $metodo => $campos) {
            $dados['opcionais'][$metodo] = array_values(array_filter($campos, function ($campo) use ($dados) {
                return ($dados['endereco'][$campo] ?? '') === '';
            }));
        }
        $dados['terceiro'] = false;

        return $dados;
    }

    /**
     * 2.3.3 — Pagador que não é o cliente da fatura: só o que foi digitado, validado como o do cadastro.
     */
    private function pagador_terceiro(array $informado)
    {
        $texto = function ($campo, $limite) use ($informado) {
            return Serveloja_util::texto($informado[$campo] ?? '', $limite);
        };
        $dados = [
            'nome'       => $texto('nome', 100),
            'documento'  => Serveloja_util::documento($informado['documento'] ?? ''),
            'email'      => Serveloja_util::email($informado['email'] ?? ''),
            'telefone'   => Serveloja_util::telefone($informado['telefone'] ?? ''),
            'nascimento' => '',
            'endereco'   => [
                'cep'         => Serveloja_util::cep($informado['cep'] ?? ''),
                'logradouro'  => $texto('logradouro', 100),
                'numero'      => $texto('numero', 10),
                'bairro'      => $texto('bairro', 60),
                'complemento' => $texto('complemento', 60),
                'cidade'      => $texto('cidade', 60),
                'uf'          => Serveloja_util::uf($informado['uf'] ?? ''),
            ],
            'terceiro'   => true,
        ];
        if (mb_strlen($dados['nome']) < 3) {
            $dados['nome'] = '';
        }

        $dados['faltando'] = [];
        foreach (self::CAMPOS_TERCEIRO as $metodo => $campos) {
            $dados['faltando'][$metodo] = array_values(array_filter($campos, function ($campo) use ($dados) {
                return ($dados[$campo] ?? ($dados['endereco'][$campo] ?? '')) === '';
            }));
        }

        return $dados;
    }

    /**
     * Grava o CPF/CNPJ informado no pagamento no cliente quando ele ainda não tem.
     */
    public function completar_documento_cliente($invoice, $documento)
    {
        $documento = Serveloja_util::documento($documento);
        if ($documento !== '') {
            $this->CI->db->where('userid', (int) $invoice->clientid)->group_start()->where('vat', '')->or_where('vat IS NULL', null, false)->group_end()
                ->update(db_prefix() . 'clients', ['vat' => $documento]);
        }
    }

    /* ============================== Criação das cobranças ============================== */

    private function validar_fatura($invoice, $valor)
    {
        if (!$this->configurado()) {
            throw new Serveloja_api_exception(_l('serveloja_nao_configurado'));
        }
        if (strtoupper((string) $invoice->currency_name) !== 'BRL') {
            throw new Serveloja_api_exception(_l('serveloja_somente_brl'));
        }
        $restante = (float) get_invoice_total_left_to_pay($invoice->id, $invoice->total);
        if ($valor <= 0 || $valor > $restante + 0.009) {
            throw new Serveloja_api_exception(_l('serveloja_valor_invalido'));
        }
    }

    public function criar_pix($invoice, $valor, array $pagador, $origem = 'cliente')
    {
        $valor = Serveloja_util::valor($valor);
        $this->validar_fatura($invoice, $valor);
        if ($pagador['faltando']['pix']) {
            throw new Serveloja_api_exception(_l('serveloja_dados_pagador_faltando'));
        }

        if ($existente = $this->modelo()->reutilizavel($invoice->id, 'pix', $valor, null, $pagador['documento'])) {
            return $existente;
        }

        $horas = max(1, min(24, (int) ($this->gateway()->getSetting('pix_validade_horas') ?: 24)));
        $tx    = $this->modelo()->criar([
            'invoice_id'        => $invoice->id,
            'metodo'            => 'pix',
            'valor'             => $valor,
            'pagador_nome'      => $pagador['nome'],
            'pagador_documento' => $pagador['documento'],
            'pagador_email'     => $pagador['email'] ?: null,
            'pagador_terceiro'  => !empty($pagador['terceiro']) ? 1 : 0,
            'expira_em'         => date('Y-m-d H:i:s', time() + $horas * 3600),
            'staff_id'          => is_staff_logged_in() ? get_staff_user_id() : null,
        ]);

        try {
            $resposta = $this->api()->criar_pix([
                'tempoExpiracao'   => $horas * 3600,
                'valor'            => $valor,
                'descricao'        => $this->descricao($invoice),
                'cpfCnpjComprador' => $pagador['documento'],
                'nomeComprador'    => $pagador['nome'],
            ]);
        } catch (Serveloja_api_exception $e) {
            return $this->falhou($tx, $origem, $e);
        }

        $id = preg_replace('/\D+/', '', (string) ($resposta['id'] ?? ''));
        if ($id === '' || empty($resposta['txid']) || empty($resposta['codigo'])) {
            return $this->falhou($tx, $origem, new Serveloja_api_exception('A resposta da criação do Pix está incompleta.', 0, $this->resumo($resposta)));
        }

        $tx = $this->modelo()->atualizar($tx->id, [
            'serveloja_id' => $id,
            'txid'         => Serveloja_util::texto($resposta['txid'], 64),
            'status_api'   => $resposta['status'] ?? null,
            'codigo_pix'   => $resposta['codigo'],
            'qrcode'       => $resposta['qrCodeBase64'] ?? null,
            'expira_em'    => Serveloja_util::data_hora($resposta['dataExpiracao'] ?? null) ?: $tx->expira_em,
            'erro'         => null,
        ]);
        $this->modelo()->evento($tx->id, $origem, 'Pix gerado', $this->resumo($resposta));

        return $this->aplicar_status($tx, $resposta, $origem);
    }

    public function criar_boleto($invoice, $valor, array $pagador, $origem = 'cliente')
    {
        $valor = Serveloja_util::valor($valor);
        $this->validar_fatura($invoice, $valor);
        if ($pagador['faltando']['boleto']) {
            throw new Serveloja_api_exception(_l('serveloja_dados_boleto_faltando'));
        }

        $vencimento = Serveloja_util::vencimento_boleto($invoice->duedate, date('Y-m-d'));
        // 2.3.3 — com outro pagador ("Outra pessoa vai pagar"), sai um boleto novo em nome dele. Quando um
        // dos dois for pago, cancelar_outras_pendentes() cancela o outro.
        if ($existente = $this->modelo()->reutilizavel($invoice->id, 'boleto', $valor, $vencimento, $pagador['documento'])) {
            return $existente;
        }

        $tx = $this->modelo()->criar([
            'invoice_id'        => $invoice->id,
            'metodo'            => 'boleto',
            'valor'             => $valor,
            'vencimento'        => $vencimento,
            'pagador_nome'      => $pagador['nome'],
            'pagador_documento' => $pagador['documento'],
            'pagador_email'     => $pagador['email'],
            'pagador_terceiro'  => !empty($pagador['terceiro']) ? 1 : 0,
            'staff_id'          => is_staff_logged_in() ? get_staff_user_id() : null,
        ]);

        $endereco = $pagador['endereco'];
        $cliente  = array_filter([
            'nome'           => $pagador['nome'],
            'documento'      => $pagador['documento'],
            'email'          => $pagador['email'],
            'dataNascimento' => $pagador['nascimento'] ?: null,
            'telefone'       => Serveloja_util::telefone_api($pagador['telefone']),
            // Limites da API: logradouro com 45 caracteres e bairro com 15; acima disso, ela recusa o boleto
            'endereco'       => [
                'cep'         => $endereco['cep'],
                'logradouro'  => Serveloja_util::texto(Serveloja_util::sem_acentos($endereco['logradouro']), 45),
                'bairro'      => Serveloja_util::texto(Serveloja_util::sem_acentos($endereco['bairro']), 15),
                'numero'      => Serveloja_util::sem_acentos($endereco['numero']),
                'complemento' => Serveloja_util::sem_acentos($endereco['complemento']),
                'cidade'      => Serveloja_util::sem_acentos($endereco['cidade']),
                'uf'          => $endereco['uf'],
            ],
        ], function ($v) {
            return $v !== null && $v !== '';
        });

        $corpo = [
            'cliente' => $cliente,
            'carne'   => [
                'parcelas' => [[
                    'valor'      => $valor,
                    'observacao' => Serveloja_util::texto($this->descricao($invoice), 100),
                    'vencimento' => $vencimento . 'T00:00:00-03:00',
                    'desconto'   => 0,
                ]],
                // Sem juros e sem multa
                'jurosParcelamento' => 0,
                'jurosAtrasoDiario' => 0,
                'multaAtraso'       => 0,
                'retornarBase64'    => false,
                // Sem notificarEmail: a API não avisa mais o pagador e recusa o boleto quando ele vem ligado
            ],
        ];

        try {
            $resposta = $this->api()->criar_carne($corpo);
        } catch (Serveloja_api_exception $e) {
            return $this->falhou($tx, $origem, $e);
        }

        $id = preg_replace('/\D+/', '', (string) ($resposta['id'] ?? ''));
        if ($id === '') {
            return $this->falhou($tx, $origem, new Serveloja_api_exception('A resposta da emissão do boleto não tem identificador.', 0, $this->resumo($resposta)));
        }

        $parcela = Serveloja_util::parcela_carne($resposta);
        $url     = Serveloja_util::link_boleto($resposta);
        if ($url === '') {
            try {
                $url = Serveloja_util::link_boleto($this->api()->consultar_carne($id));
            } catch (Serveloja_api_exception $e) {
                // O boleto já foi emitido: o link entra na próxima consulta do cron (aplicar_status)
            }
        }
        $tx      = $this->modelo()->atualizar($tx->id, [
            'serveloja_id'    => $id,
            'status_api'      => Serveloja_util::primeiro($parcela, ['statusDescricao', 'status']) ?: null,
            'url_pagamento'   => $url ?: null,
            'linha_digitavel' => Serveloja_util::texto(Serveloja_util::primeiro($parcela, ['linhaDigitavel', 'linha_digitavel', 'codigoBarras']), 80) ?: null,
            'codigo_pix'      => Serveloja_util::primeiro($parcela, ['pixCopiaECola', 'copiaECola', 'emv']) ?: null,
            'erro'            => null,
        ]);
        $this->modelo()->evento($tx->id, $origem, 'Boleto emitido', $this->resumo($resposta));

        return $tx;
    }

    /**
     * Venda no cartão de crédito. Os dados do cartão só passam por esta chamada: não são gravados nem registrados.
     *
     * @param array $cartao numero, titular, validade (MM/AAAA), cvv, parcelas
     */
    public function pagar_cartao($invoice, $valor, array $pagador, array $cartao, $origem = 'cliente')
    {
        $valor = Serveloja_util::valor($valor);
        $this->validar_fatura($invoice, $valor);
        if ($pagador['faltando']['cartao']) {
            throw new Serveloja_api_exception(_l('serveloja_dados_pagador_faltando'));
        }

        $numero   = Serveloja_util::digitos($cartao['numero'] ?? '');
        $validade = Serveloja_util::validade_cartao($cartao['validade'] ?? '');
        $cvv      = Serveloja_util::digitos($cartao['cvv'] ?? '');
        $titular  = trim(preg_replace('/\s+/u', ' ', (string) ($cartao['titular'] ?? '')));
        $parcelas = (int) ($cartao['parcelas'] ?? 1);

        if (!Serveloja_util::luhn_valido($numero)) {
            throw new Serveloja_api_exception(_l('serveloja_cartao_numero_invalido'));
        }
        if ($validade === '') {
            throw new Serveloja_api_exception(_l('serveloja_cartao_validade_invalida'));
        }
        if (!preg_match('/^\d{3,4}$/', $cvv)) {
            throw new Serveloja_api_exception(_l('serveloja_cartao_cvv_invalido'));
        }
        if (!Serveloja_util::titular_valido($titular)) {
            throw new Serveloja_api_exception(_l('serveloja_cartao_titular_invalido'));
        }
        if ($parcelas < 1 || $parcelas > $this->max_parcelas()) {
            throw new Serveloja_api_exception(_l('serveloja_cartao_parcelas_invalidas'));
        }

        $ip = substr((string) $this->CI->input->ip_address(), 0, 45);
        if ($this->modelo()->recusas_cartao_por_ip($ip, 3600) >= self::LIMITE_CARTAO_IP) {
            throw new Serveloja_api_exception(_l('serveloja_limite_tentativas'));
        }

        $bandeira = Serveloja_util::bandeira($numero);
        $trava    = 'serveloja_cartao_' . (int) $invoice->id;
        // Um pagamento com cartão por fatura de cada vez (clique duplo, duas abas)
        if ((int) $this->CI->db->query('SELECT GET_LOCK(' . $this->CI->db->escape($trava) . ', 0) AS ok')->row()->ok !== 1) {
            throw new Serveloja_api_exception(_l('serveloja_cartao_em_andamento'));
        }

        try {
            // Venda com resultado incerto na mesma fatura: não cobra de novo até alguém conferir no portal
            if ($this->modelo()->cartao_incerto($invoice->id)) {
                throw new Serveloja_api_exception(_l('serveloja_cartao_incerto_bloqueio'));
            }

            $total = $valor;
            if ($parcelas > 1 || $this->repassar_juros()) {
                $planos = $this->api()->simular_parcelas($valor, $bandeira ?: 'VISA', substr($numero, 0, 6), substr($numero, -4), $this->max_parcelas(), $this->repassar_juros());
                if (!isset($planos[$parcelas])) {
                    throw new Serveloja_api_exception(_l('serveloja_cartao_parcelas_invalidas'));
                }
                $total = $this->repassar_juros() ? max($valor, $planos[$parcelas]['total']) : $valor;
            }

            $tx = $this->modelo()->criar([
                'invoice_id'        => $invoice->id,
                'metodo'            => 'cartao',
                'valor'             => $valor,
                'valor_pago'        => $total,
                'parcelas'          => $parcelas,
                'cartao_bandeira'   => $bandeira ?: null,
                'cartao_final'      => substr($numero, -4),
                'pagador_nome'      => Serveloja_util::texto($titular, 100),
                'pagador_documento' => $pagador['documento'],
                'pagador_email'     => $pagador['email'],
                'pagador_terceiro'  => !empty($pagador['terceiro']) ? 1 : 0,
                'status'            => Serveloja_util::INCERTO,
                'staff_id'          => is_staff_logged_in() ? get_staff_user_id() : null,
            ]);
            $this->modelo()->evento($tx->id, $origem, 'Pagamento com cartão enviado (' . ($bandeira ?: 'bandeira não identificada') . ' final ' . substr($numero, -4) . ', ' . $parcelas . 'x)');

            try {
                $resposta = $this->api()->criar_venda([
                    'comprador'     => [
                        'email'     => $pagador['email'],
                        'documento' => $pagador['documento'],
                        'telefone'  => Serveloja_util::telefone_api($pagador['telefone']),
                    ],
                    'pagamento'     => [
                        'valor'      => $total,
                        'nomeFatura' => $this->nome_fatura_cartao(),
                        'parcelas'   => $parcelas,
                    ],
                    'cartaoCredito' => [
                        'numeroCartao'    => $numero,
                        'titular'         => $titular,
                        'dataExpiracao'   => $validade,
                        'codigoSeguranca' => $cvv,
                    ],
                ], $tx->idempotencia);
            } catch (Serveloja_api_exception $e) {
                unset($numero, $cvv, $validade, $cartao);
                if ($e->recusa()) {
                    $tx = $this->modelo()->atualizar($tx->id, ['status' => Serveloja_util::RECUSADO, 'erro' => $e->getMessage()]);
                    $this->modelo()->evento($tx->id, $origem, 'Cartão recusado: ' . $e->getMessage());

                    throw new Serveloja_api_exception(_l('serveloja_cartao_recusado') . ' ' . $this->mensagem_cliente($e), $e->http_status, $e->detalhes);
                }
                if ($e->nao_processada()) {
                    // Chave, permissão (PCI) ou limite de requisições: o cartão não foi avaliado, então não é recusa
                    $this->modelo()->atualizar($tx->id, ['status' => Serveloja_util::ERRO, 'erro' => $e->getMessage()]);
                    $this->modelo()->evento($tx->id, $origem, 'Venda não aceita pela API, sem cobrança: ' . $e->getMessage(), $this->resumo($e->detalhes));
                    log_activity('Serveloja: pagamento com cartão indisponível (transação #' . $tx->id . '). ' . $e->getMessage());

                    throw new Serveloja_api_exception(_l('serveloja_cartao_indisponivel'), $e->http_status);
                }
                $tx = $this->modelo()->atualizar($tx->id, ['erro' => $e->getMessage()]);
                $this->modelo()->evento($tx->id, $origem, 'Resultado do cartão incerto: ' . $e->getMessage());

                return $this->confirmar_ou_avisar($tx, $origem);
            }
            unset($numero, $cvv, $validade, $cartao);

            $venda_id = preg_replace('/\D+/', '', (string) ($resposta['id'] ?? ''));
            $tx       = $this->modelo()->atualizar($tx->id, [
                'serveloja_id'    => $venda_id !== '' ? $venda_id : null,
                'txid'            => Serveloja_util::texto($resposta['codigoTransacao'] ?? '', 64) ?: null,
                'status_api'      => Serveloja_util::texto($resposta['status'] ?? '', 40) ?: null,
                'cartao_bandeira' => Serveloja_util::texto($resposta['bandeira'] ?? ($resposta['cartaoCredito']['bandeira'] ?? $bandeira), 20) ?: null,
            ]);

            // Resposta 2xx não basta: só "Autorizada", com os mesmos valor e parcelas, confirma o pagamento
            $motivo = Serveloja_util::divergencia_venda($tx, $resposta);
            if ($motivo !== '') {
                $tx = $this->modelo()->atualizar($tx->id, ['erro' => 'Venda não confirmada: ' . $motivo . '.']);
                $this->modelo()->evento($tx->id, $origem, 'Resultado do cartão incerto: ' . $motivo, $this->resumo($resposta));

                return $this->confirmar_ou_avisar($tx, $origem);
            }

            $this->modelo()->evento($tx->id, $origem, 'Cartão aprovado', $this->resumo($resposta));
            $tx = $this->registrar_pagamento($tx, ['dataPagamento' => date('c')], $origem, $total);
            if ($tx->status !== Serveloja_util::PAGO) {
                throw new Serveloja_api_exception(_l('serveloja_cartao_incerto'));
            }

            return $tx;
        } finally {
            $this->CI->db->query('SELECT RELEASE_LOCK(' . $this->CI->db->escape($trava) . ')');
        }
    }

    /**
     * Mensagem da operadora que pode ser exibida ao cliente (sem o prefixo HTTP).
     */
    private function mensagem_cliente(Serveloja_api_exception $e)
    {
        return Serveloja_util::texto(preg_replace('/^HTTP \d+ — /u', '', $e->getMessage()), 200);
    }

    /**
     * Venda sem confirmação na resposta: consulta uma vez, ainda com o cliente na página. Sem confirmação,
     * a fatura fica bloqueada para cartão e o cron continua consultando.
     *
     * @return object transação paga
     *
     * @throws Serveloja_api_exception
     */
    private function confirmar_ou_avisar($tx, $origem)
    {
        $tx = $this->conciliar_venda($tx, $origem);
        if ($tx->status === Serveloja_util::PAGO) {
            return $tx;
        }
        $this->notificar_incerto($tx);

        throw new Serveloja_api_exception(_l('serveloja_cartao_incerto'));
    }

    private function notificar_incerto($tx)
    {
        log_activity('Serveloja: pagamento com cartão da fatura ' . format_invoice_number($tx->invoice_id) . ' com resultado incerto (transação #' . $tx->id . '). Confira no portal Serveloja.');
    }

    private function falhou($tx, $origem, Serveloja_api_exception $e)
    {
        $this->modelo()->atualizar($tx->id, ['status' => Serveloja_util::ERRO, 'erro' => $e->getMessage()]);
        $this->modelo()->evento($tx->id, $origem, 'Falha ao criar a cobrança: ' . $e->getMessage(), $this->resumo($e->detalhes));

        throw $e;
    }

    /* ============================== Conciliação ============================== */

    /**
     * Consulta a cobrança na API e aplica o status (baixa ou remoção do pagamento na fatura).
     */
    public function conciliar($tx, $origem = 'cron')
    {
        if ($tx && $tx->metodo === 'cartao') {
            return $this->conciliar_venda($tx, $origem);
        }
        if (!$tx || !$tx->serveloja_id || !in_array($tx->metodo, ['pix', 'boleto'], true)) {
            return $tx;
        }

        try {
            $resposta = $tx->metodo === 'pix' ? $this->api()->consultar_pix($tx->serveloja_id) : $this->api()->consultar_carne($tx->serveloja_id);
        } catch (Serveloja_api_exception $e) {
            $this->modelo()->atualizar($tx->id, ['consultado_em' => date('Y-m-d H:i:s'), 'erro' => $e->getMessage()]);
            if ($origem !== 'cron' && $origem !== 'cliente') {
                $this->modelo()->evento($tx->id, $origem, 'Falha na consulta: ' . $e->getMessage(), $this->resumo($e->detalhes));
            }

            return $this->modelo()->get($tx->id);
        }

        $tx = $this->modelo()->atualizar($tx->id, ['consultado_em' => date('Y-m-d H:i:s'), 'erro' => null]);

        return $this->aplicar_status($tx, $resposta, $origem);
    }

    /**
     * Cartão com resultado incerto: busca a venda pelo número ou, sem ele, pela Idempotency-Key enviada.
     * Só confirma. Venda não encontrada ou com outro status continua incerta: a API não documenta os status
     * de recusa, e liberar nova tentativa por engano cobraria o cliente duas vezes.
     */
    private function conciliar_venda($tx, $origem)
    {
        if (!Serveloja_util::consultavel($tx)) {
            return $tx;
        }

        $por_referencia = !$tx->serveloja_id;
        $venda          = null;
        try {
            $venda  = $por_referencia ? $this->api()->consultar_venda_por_referencia($tx->idempotencia) : $this->api()->consultar_venda($tx->serveloja_id);
            $motivo = Serveloja_util::divergencia_venda($tx, $venda, $por_referencia);
        } catch (Serveloja_api_exception $e) {
            $motivo = $e->getMessage();
        }

        if ($motivo !== '') {
            $erro = 'Venda ainda não confirmada: ' . $motivo;
            if ($erro !== $tx->erro || $origem === 'admin') {
                $this->modelo()->evento($tx->id, $origem, 'Consulta da venda: ' . $motivo, $this->resumo($venda));
            }

            return $this->modelo()->atualizar($tx->id, ['consultado_em' => date('Y-m-d H:i:s'), 'erro' => $erro]);
        }

        $tx = $this->modelo()->atualizar($tx->id, [
            'consultado_em' => date('Y-m-d H:i:s'),
            'erro'          => null,
            'serveloja_id'  => Serveloja_util::digitos($venda['id']),
            'txid'          => Serveloja_util::texto($venda['codigoTransacao'] ?? '', 64) ?: $tx->txid,
            'status_api'    => Serveloja_util::texto($venda['status'], 40),
        ]);
        $this->modelo()->evento($tx->id, $origem, 'Venda confirmada por consulta', $this->resumo($venda));

        return $this->registrar_pagamento($tx, ['dataPagamento' => date('c', strtotime($tx->created_at))], $origem, $tx->valor_pago ?: $tx->valor);
    }

    private function aplicar_status($tx, $resposta, $origem)
    {
        $resposta = is_array($resposta) ? $resposta : [];
        if ($tx->metodo === 'pix') {
            // A consulta precisa ser da mesma cobrança e do mesmo valor
            if ((isset($resposta['id']) && (string) $resposta['id'] !== (string) $tx->serveloja_id)
                || (isset($resposta['valor']) && abs((float) $resposta['valor'] - (float) $tx->valor) > 0.009)) {
                $this->modelo()->evento($tx->id, $origem, 'Consulta ignorada: cobrança ou valor diferente', $this->resumo($resposta));

                return $tx;
            }
            $status_api = (string) ($resposta['status'] ?? '');
            $novo       = Serveloja_util::status_pix($status_api);
        } else {
            $parcela    = Serveloja_util::parcela_carne($resposta);
            $status_api = Serveloja_util::primeiro($parcela, ['statusDescricao', 'status']);
            $novo       = Serveloja_util::status_boleto($status_api);
            if (!$tx->url_pagamento && ($url = Serveloja_util::link_boleto($resposta)) !== '') {
                $tx = $this->modelo()->atualizar($tx->id, ['url_pagamento' => $url]);
            }
            if ($novo === Serveloja_util::PAGO) {
                $resposta = $parcela;
            }
        }

        if ($novo === null) {
            return $tx;
        }

        if ($status_api !== '' && $tx->status_api !== Serveloja_util::texto($status_api, 40)) {
            $tx = $this->modelo()->atualizar($tx->id, ['status_api' => Serveloja_util::texto($status_api, 40)]);
        }

        if ($novo === Serveloja_util::PAGO) {
            // Estorno pedido e a cobrança ainda consta como paga: continua aguardando
            if ($tx->status === Serveloja_util::ESTORNO_SOLICITADO) {
                return $tx;
            }

            return $this->registrar_pagamento($tx, $resposta, $origem);
        }

        if ($novo === Serveloja_util::ESTORNADO) {
            return $this->registrar_estorno($tx, $origem);
        }

        // Pago não volta a pendente/expirado por uma consulta atrasada
        if ($novo !== $tx->status && $tx->status !== Serveloja_util::PAGO) {
            $tx = $this->modelo()->atualizar($tx->id, ['status' => $novo]);
            $this->modelo()->evento($tx->id, $origem, 'Status: ' . $novo . ' (' . $status_api . ')');
        }

        return $tx;
    }

    /**
     * Cria o pagamento na fatura uma única vez por cobrança (trava no MySQL contra cron + página simultâneos).
     * Sem a trava, nada é registrado: a cobrança continua na fila e a próxima consulta registra.
     */
    private function registrar_pagamento($tx, $resposta, $origem, $valor_cobrado = null)
    {
        $trava = 'serveloja_tx_' . (int) $tx->id;
        if ((int) $this->CI->db->query('SELECT GET_LOCK(' . $this->CI->db->escape($trava) . ', 10) AS ok')->row()->ok !== 1) {
            $this->modelo()->evento($tx->id, $origem, 'Pagamento confirmado, mas outra rotina está registrando esta cobrança; será conferido de novo');

            return $this->modelo()->get($tx->id);
        }

        try {
            $tx = $this->modelo()->get($tx->id);
            if ($tx->payment_record_id) {
                if ($tx->status !== Serveloja_util::PAGO) {
                    $tx = $this->modelo()->atualizar($tx->id, ['status' => Serveloja_util::PAGO]);
                }

                return $tx;
            }

            $referencia = $tx->metodo . '-' . $tx->serveloja_id;
            $existente  = $this->CI->db->where('paymentmode', $this->gateway()->getId())->where('transactionid', $referencia)
                ->get(db_prefix() . 'invoicepaymentrecords')->row();

            $recebido = $valor_cobrado !== null ? (float) $valor_cobrado
                : Serveloja_util::dinheiro(Serveloja_util::primeiro((array) $resposta, ['valorRecebido', 'valorPagamento', 'valorPago', 'valor_pago']));
            // Na fatura entra o valor da cobrança (juros de parcelamento repassados ao cliente não quitam a fatura)
            $valor_fatura = $tx->metodo === 'cartao' || $recebido <= 0 ? (float) $tx->valor : min((float) $tx->valor, $recebido);
            $data_api     = Serveloja_util::data_hora(Serveloja_util::primeiro((array) $resposta, ['dataConfirmacaoPagamento', 'dataPagamento', 'data_pagamento']));

            $rotulos    = ['pix' => 'Pix', 'boleto' => 'Boleto', 'cartao' => 'Cartão de crédito'];
            $duplicado  = !$existente && (float) get_invoice_total_left_to_pay($tx->invoice_id) <= 0;
            if (!$existente) {
                $nota = 'Serveloja: ' . ($rotulos[$tx->metodo] ?? $tx->metodo) . ' nº ' . $tx->serveloja_id
                    . ($tx->metodo === 'cartao' ? ' — ' . trim($tx->cartao_bandeira . ' final ' . $tx->cartao_final) . ', ' . (int) $tx->parcelas . 'x' . ($recebido > $tx->valor + 0.009 ? ', cobrado ' . app_format_money($recebido, 'BRL') : '') : '')
                    . ($data_api ? ' — pago em ' . _dt($data_api) : '')
                    // 2.3.3 — quem pagou não é o cliente: fica na baixa, para conferir o extrato
                    . (!empty($tx->pagador_terceiro) ? ' — pago por ' . $tx->pagador_nome
                        . ($tx->pagador_documento ? ' (' . strtoupper((string) Serveloja_util::tipo_documento($tx->pagador_documento)) . ' ' . Serveloja_util::documento_exibicao($tx->pagador_documento) . ')' : '')
                        . ', outra pessoa que não o cliente' : '');
                $this->gateway()->addPayment([
                    'amount'        => $valor_fatura,
                    'invoiceid'     => $tx->invoice_id,
                    'transactionid' => $referencia,
                    'paymentmethod' => $rotulos[$tx->metodo] ?? $tx->metodo,
                    'note'          => $nota,
                ]);
                $existente = $this->CI->db->where('paymentmode', $this->gateway()->getId())->where('transactionid', $referencia)
                    ->get(db_prefix() . 'invoicepaymentrecords')->row();
                if ($existente && $data_api) {
                    $this->CI->db->where('id', $existente->id)->update(db_prefix() . 'invoicepaymentrecords', ['date' => substr($data_api, 0, 10)]);
                }
            }

            $tx = $this->modelo()->atualizar($tx->id, [
                'status'            => Serveloja_util::PAGO,
                'valor_pago'        => $recebido > 0 ? $recebido : $tx->valor,
                'payment_record_id' => $existente ? $existente->id : null,
                'pago_em'           => $data_api ?: date('Y-m-d H:i:s'),
                'erro'              => $existente ? ($duplicado ? 'Fatura já estava paga: pagamento em duplicidade, avalie o estorno.' : null)
                    : 'Pagamento confirmado na Serveloja, mas não foi possível registrar na fatura.',
            ]);
            $this->modelo()->evento($tx->id, $origem, $existente ? 'Pagamento confirmado e registrado na fatura' : 'Pagamento confirmado sem registro na fatura', $this->resumo($resposta));
            if ($existente) {
                log_activity('Serveloja: pagamento ' . $referencia . ' registrado na fatura ' . format_invoice_number($tx->invoice_id) . ($duplicado ? ' (fatura já estava paga — duplicidade)' : ''));
                $this->cancelar_outras_pendentes($tx);
            }

            return $tx;
        } finally {
            $this->CI->db->query('SELECT RELEASE_LOCK(' . $this->CI->db->escape($trava) . ')');
        }
    }

    /**
     * Estorno confirmado: remove o pagamento da fatura (o Perfex recalcula o status).
     */
    private function registrar_estorno($tx, $origem)
    {
        if ($tx->status === Serveloja_util::ESTORNADO) {
            return $tx;
        }

        $registro = $tx->payment_record_id ? $this->CI->payments_model->get($tx->payment_record_id) : null;
        if ($registro) {
            $this->CI->payments_model->delete($tx->payment_record_id);
            log_activity('Serveloja: pagamento ' . $tx->metodo . '-' . $tx->serveloja_id . ' estornado e removido da fatura ' . format_invoice_number($tx->invoice_id));
        }

        $tx = $this->modelo()->atualizar($tx->id, [
            'status'       => Serveloja_util::ESTORNADO,
            'estornado_em' => date('Y-m-d H:i:s'),
        ]);
        $this->modelo()->evento($tx->id, $origem, $registro ? 'Estorno confirmado; pagamento removido da fatura' : 'Estorno confirmado');

        return $tx;
    }

    /**
     * Fatura quitada: boletos ainda abertos da mesma fatura são cancelados (Pix pendente expira sozinho).
     */
    private function cancelar_outras_pendentes($pago)
    {
        $invoice = $this->CI->invoices_model->get($pago->invoice_id);
        if (!$invoice || (int) $invoice->status !== Invoices_model::STATUS_PAID) {
            return;
        }

        foreach ($this->modelo()->por_fatura($pago->invoice_id) as $tx) {
            if ($tx->id != $pago->id && $tx->status === Serveloja_util::PENDENTE && $tx->metodo === 'boleto' && $tx->serveloja_id) {
                $this->cancelar_boleto_sobrando($tx);
            }
        }
    }

    /**
     * Uma tentativa de cancelar o boleto que sobrou na fatura quitada. A falha fica no histórico (é por ele que
     * repetir_cancelamento() conta e espaça as tentativas) e na lista de transações.
     */
    private function cancelar_boleto_sobrando($tx)
    {
        try {
            $this->cancelar($tx, 'sistema');
        } catch (Serveloja_api_exception $e) {
            $this->modelo()->evento($tx->id, 'sistema', Serveloja_transacoes_model::FALHA_CANCELAMENTO . ': ' . $e->getMessage(), $this->resumo($e->detalhes));
            $this->modelo()->atualizar($tx->id, ['erro' => _l('serveloja_boleto_sobrando')]);
        }
    }

    /**
     * Boleto ainda aberto em fatura quitada por outra cobrança da Serveloja: o cancelamento falhou (a API devolve
     * HTTP 500 de forma intermitente) e é repetido pelo cron, com espera crescente (30 min, 1 h, 2 h... até 24 h).
     * Fatura baixada à mão fica de fora: o cliente pode ter pago justamente este boleto, ainda em compensação.
     *
     * @param object $tx transação recém-consultada na Serveloja
     *
     * @return bool se houve uma tentativa agora
     */
    private function repetir_cancelamento($tx)
    {
        if (!$tx || $tx->metodo !== 'boleto' || $tx->status !== Serveloja_util::PENDENTE || !$tx->serveloja_id || $tx->erro
            || !$this->quitada_por_outra($tx)) {
            return false;
        }

        $falhas = $this->modelo()->falhas_cancelamento($tx->id);
        if ($falhas['total'] >= self::CANCELAMENTO_TENTATIVAS) {
            $this->modelo()->atualizar($tx->id, ['erro' => _l('serveloja_boleto_sobrando_limite')]);

            return false;
        }
        $espera = min(86400, 1800 * pow(2, max(0, $falhas['total'] - 1)));
        // Um minuto de folga: o cron não roda no segundo exato
        if ($falhas['total'] > 0 && strtotime($falhas['ultima']) > time() - $espera + 60) {
            $this->modelo()->atualizar($tx->id, ['erro' => _l('serveloja_boleto_sobrando')]);

            return false;
        }

        $this->cancelar_boleto_sobrando($tx);

        return true;
    }

    /**
     * A fatura está paga e o pagamento veio de outra cobrança da Serveloja (Pix, cartão ou outro boleto)?
     */
    private function quitada_por_outra($tx)
    {
        $invoice = $this->CI->invoices_model->get($tx->invoice_id);
        if (!$invoice || (int) $invoice->status !== Invoices_model::STATUS_PAID) {
            return false;
        }
        foreach ($this->modelo()->por_fatura($tx->invoice_id) as $outra) {
            if ($outra->id != $tx->id && $outra->status === Serveloja_util::PAGO && $outra->payment_record_id) {
                return true;
            }
        }

        return false;
    }

    public function conciliar_pendentes($limite = 30)
    {
        if (!$this->configurado()) {
            return 0;
        }

        $total = $cancelamentos = 0;
        foreach ($this->modelo()->para_conciliar($limite) as $tx) {
            $tx = $this->conciliar($tx, 'cron');
            $total++;
            // Poucos por vez: cada cancelamento pode levar dezenas de segundos e o cron é o mesmo do CRM inteiro
            if ($cancelamentos < self::CANCELAMENTOS_POR_CRON && $this->repetir_cancelamento($tx)) {
                $cancelamentos++;
            }
        }

        if (mt_rand(1, 50) === 1) {
            $this->modelo()->limpar_eventos_antigos();
        }

        return $total;
    }

    /* ============================== Estorno e cancelamento (admin) ============================== */

    public function estornar($tx, $origem = 'admin')
    {
        if ($tx->status !== Serveloja_util::PAGO) {
            throw new Serveloja_api_exception(_l('serveloja_estorno_somente_pago'));
        }

        if ($tx->metodo === 'pix') {
            $resposta = $this->api()->devolver_pix($tx->serveloja_id);
            $tx       = $this->modelo()->atualizar($tx->id, ['status' => Serveloja_util::ESTORNO_SOLICITADO, 'estornado_por' => get_staff_user_id() ?: null]);
            $this->modelo()->evento($tx->id, $origem, 'Devolução do Pix solicitada', $this->resumo($resposta));

            return $this->conciliar($tx, $origem);
        }

        if ($tx->metodo === 'cartao') {
            $resposta = $this->api()->devolver_venda($tx->serveloja_id, 'Estorno da fatura ' . format_invoice_number($tx->invoice_id) . ' solicitado no CRM.');
            $tx       = $this->modelo()->atualizar($tx->id, ['estornado_por' => get_staff_user_id() ?: null]);
            $this->modelo()->evento($tx->id, $origem, 'Estorno do cartão aceito pela Serveloja', $this->resumo($resposta));

            return $this->registrar_estorno($tx, $origem);
        }

        throw new Serveloja_api_exception(_l('serveloja_estorno_boleto'));
    }

    public function cancelar($tx, $origem = 'admin')
    {
        if ($tx->status !== Serveloja_util::PENDENTE || $tx->metodo !== 'boleto') {
            throw new Serveloja_api_exception(_l('serveloja_cancelar_somente_boleto'));
        }

        try {
            $this->api()->cancelar_carne($tx->serveloja_id);
        } catch (Serveloja_api_exception $e) {
            // A rotina automática consulta a situação antes da próxima tentativa; o administrador precisa da resposta agora
            if ($origem === 'sistema') {
                throw $e;
            }
            $tx = $this->conciliar($tx, $origem);
            if ($tx->status !== Serveloja_util::PENDENTE) {
                return $tx;
            }
            $quitada = $this->quitada_por_outra($tx);
            if ($quitada) {
                $this->modelo()->atualizar($tx->id, ['erro' => _l('serveloja_boleto_sobrando')]);
            }

            throw new Serveloja_api_exception(_l($quitada ? 'serveloja_cancelar_falhou_repete' : 'serveloja_cancelar_falhou') . ' (' . $e->getMessage() . ')', $e->http_status, $e->detalhes);
        }
        $tx = $this->modelo()->atualizar($tx->id, ['status' => Serveloja_util::CANCELADO, 'erro' => null]);
        $this->modelo()->evento($tx->id, $origem, 'Boleto cancelado na Serveloja');

        return $tx;
    }

    /**
     * Cartão com resultado incerto conferido no portal Serveloja pelo administrador.
     *
     * @param bool $aprovado true = a venda existe (registra o pagamento); false = não houve cobrança
     */
    public function resolver_incerto($tx, $aprovado, $venda_id = '')
    {
        if ($tx->metodo !== 'cartao' || $tx->status !== Serveloja_util::INCERTO) {
            throw new Serveloja_api_exception(_l('serveloja_incerto_somente'));
        }

        // A Serveloja pode já ter a resposta: venda autorizada é registrada, mesmo que a conferência diga outra coisa
        $tx = $this->conciliar($tx, 'admin');
        if ($tx->status === Serveloja_util::PAGO) {
            return $tx;
        }

        if (!$aprovado) {
            $tx = $this->modelo()->atualizar($tx->id, ['status' => Serveloja_util::RECUSADO]);
            $this->modelo()->evento($tx->id, 'admin', 'Conferido no portal: não houve cobrança');

            return $tx;
        }

        $venda_id = preg_replace('/\D+/', '', (string) $venda_id);
        if ($venda_id === '') {
            throw new Serveloja_api_exception(_l('serveloja_incerto_informe_venda'));
        }
        $tx = $this->modelo()->atualizar($tx->id, ['serveloja_id' => $venda_id]);
        $this->modelo()->evento($tx->id, 'admin', 'Conferido no portal: venda ' . $venda_id . ' aprovada');

        return $this->registrar_pagamento($tx, [], 'admin', $tx->valor_pago ?: $tx->valor);
    }

    /* ============================== Configuração ============================== */

    /**
     * Confere a chave (bandeiras de cartão e consulta de Pix) e lê os webhooks do estabelecimento.
     *
     * @return array ['pix' => bool, 'cartao' => bool, 'estabelecimento' => string, 'webhooks' => int]
     */
    public function testar_conexao()
    {
        $api       = $this->api();
        $resultado = ['cartao' => false, 'pix' => false, 'estabelecimento' => '', 'webhooks' => 0, 'erros' => []];

        // Pix: um txid que não existe devolve lista vazia se a chave tiver acesso
        foreach (['cartao' => ['bandeiras'], 'pix' => ['listar_pix', str_repeat('0', 32)]] as $chave => $chamada) {
            try {
                $api->{$chamada[0]}(...array_slice($chamada, 1));
                $resultado[$chave] = true;
            } catch (Serveloja_api_exception $e) {
                $resultado['erros'][] = $chave . ': ' . $e->getMessage();
            }
        }

        try {
            $webhooks = (array) $api->listar_webhooks();
            $resultado['webhooks'] = count($webhooks);
            foreach ($webhooks as $webhook) {
                if (!empty($webhook['estabelecimento']['matricula'])) {
                    $resultado['estabelecimento'] = Serveloja_util::texto($webhook['estabelecimento']['matricula'] . ' — ' . ($webhook['estabelecimento']['nome'] ?? ''), 120);
                    break;
                }
            }
        } catch (Serveloja_api_exception $e) {
            // Leitura opcional: só identifica o estabelecimento
        }

        return $resultado;
    }

    /**
     * Resposta sem dados volumosos/sensíveis para o registro de eventos.
     */
    public function resumo($resposta)
    {
        if (!is_array($resposta)) {
            return is_string($resposta) ? Serveloja_util::texto($resposta, 2000) : $resposta;
        }
        $limpar = function ($dados) use (&$limpar) {
            foreach ($dados as $chave => $valor) {
                $nome = strtolower((string) $chave);
                if (in_array($nome, ['qrcodebase64', 'codigo', 'cartaocredito', 'numerocartao', 'codigoseguranca', 'base64', 'pdf', 'telefone', 'endereco', 'email'], true)) {
                    unset($dados[$chave]);
                } elseif (in_array($nome, ['documento', 'cpfcnpjcomprador'], true) && is_scalar($valor)) {
                    $dados[$chave] = substr((string) $valor, 0, 3) . '***';
                } elseif (is_array($valor)) {
                    $dados[$chave] = $limpar($valor);
                } elseif (is_string($valor) && strlen($valor) > 500) {
                    $dados[$chave] = substr($valor, 0, 60) . '…';
                }
            }

            return $dados;
        };

        return $limpar($resposta);
    }
}
