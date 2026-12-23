<?php

defined('BASEPATH') or exit('No direct script access allowed');

/**
 * Erro da API Serveloja (corpo {"errors": [...]} ou RFC 9457: title, status, detail, errors).
 */
class Serveloja_api_exception extends Exception
{
    public $http_status;
    public $detalhes;

    public function __construct($mensagem, $http_status = 0, $detalhes = null)
    {
        parent::__construct($mensagem, (int) $http_status);
        $this->http_status = (int) $http_status;
        $this->detalhes    = $detalhes;
    }

    /**
     * Recusa definitiva: a Serveloja analisou os dados e não criou a cobrança.
     */
    public function recusa()
    {
        return in_array($this->http_status, [400, 422], true);
    }

    /**
     * A requisição foi barrada antes de virar cobrança: chave, permissão (ex.: PCI_APPROVAL_REQUIRED),
     * rota ou limite de requisições. Não é recusa do cartão.
     *
     * Fora daqui e de recusa() (408, 409, 5xx, sem resposta), o resultado é incerto: consultar antes de cobrar de novo.
     */
    public function nao_processada()
    {
        return in_array($this->http_status, [401, 403, 404, 405, 415, 429], true);
    }
}

/**
 * Cliente da API Serveloja para estabelecimentos (a mesma do plugin oficial da Serveloja para WooCommerce):
 * Cobranças (/cobrancas/v1: Pix e carnê/boleto) e Vendas (/vendas/v1: cartão de crédito).
 *
 * Autenticação: a chave de integração do estabelecimento nos headers x-serveloja-api-key e Authorization.
 * Não depende do Perfex: recebe a configuração no construtor (testável com uma API simulada).
 */
class Serveloja_api
{
    const BASE_PRODUCAO = 'https://api.serveloja.com.br';
    const BASE_SANDBOX  = 'https://apitesting.serveloja.com.br';

    // Consulta da venda feita com o cliente esperando a página (s)
    const TIMEOUT_CONSULTA_VENDA = 15;

    private $base;
    private $chave;
    private $timeout;

    /** @var callable|null fn(array $registro) — método, caminho, status e duração (sem chave, corpo ou dados de cartão) */
    private $registrar;

    public $ultima_resposta = [];

    public function __construct(array $config = [])
    {
        $this->configurar($config);
    }

    public function configurar(array $config)
    {
        $base = trim((string) ($config['base'] ?? ''));
        if ($base === '') {
            $base = !empty($config['sandbox']) ? self::BASE_SANDBOX : self::BASE_PRODUCAO;
        }

        $this->base      = rtrim($base, '/');
        $this->chave     = trim((string) ($config['chave'] ?? ''));
        $this->timeout   = (int) ($config['timeout'] ?? 45);
        $this->registrar = $config['registrar'] ?? null;

        return $this;
    }

    public function configurada()
    {
        return $this->chave !== '';
    }

    /* ----------------------------- Pix (QR Code) ----------------------------- */

    /**
     * @param array $dados valor, tempoExpiracao (s), descricao, cpfCnpjComprador, nomeComprador
     * @return array id, txid, codigo, qrCodeBase64, status, dataExpiracao
     */
    public function criar_pix(array $dados)
    {
        return $this->requisitar('POST', '/cobrancas/v1/pix-qr', $dados);
    }

    public function consultar_pix($id)
    {
        return $this->requisitar('GET', '/cobrancas/v1/pix-qr/' . $this->id($id));
    }

    public function buscar_pix_por_txid($txid)
    {
        $lista = $this->requisitar('GET', '/cobrancas/v1/pix-qr?' . http_build_query(['txid' => (string) $txid, 'paginaAtual' => 1, 'itensPorPagina' => 2]));
        foreach ((array) $lista as $item) {
            if (is_array($item) && isset($item['txid']) && hash_equals((string) $txid, (string) $item['txid'])) {
                return $item;
            }
        }

        return null;
    }

    /**
     * Lista os Pix de um txid. A API recusa a listagem sem ele (400), embora o Swagger o marque como opcional.
     */
    public function listar_pix($txid)
    {
        return $this->requisitar('GET', '/cobrancas/v1/pix-qr?' . http_build_query(['txid' => (string) $txid]));
    }

    public function devolver_pix($id)
    {
        return $this->requisitar('PUT', '/cobrancas/v1/pix-qr/' . $this->id($id) . '/devolucao');
    }

    /* ----------------------------- Boleto (carnê de uma parcela) ----------------------------- */

    /**
     * @param array $dados ['cliente' => [...], 'carne' => ['parcelas' => [...], ...]]
     * @return array id, url, parcelas
     */
    public function criar_carne(array $dados)
    {
        return $this->requisitar('POST', '/cobrancas/v1/carnes', $dados);
    }

    public function consultar_carne($id)
    {
        return $this->requisitar('GET', '/cobrancas/v1/carnes/' . $this->id($id));
    }

    public function cancelar_carne($id)
    {
        return $this->requisitar('DELETE', '/cobrancas/v1/carnes/' . $this->id($id));
    }

    /* ----------------------------- Cartão de crédito ----------------------------- */

    /**
     * Venda com os dados do cartão (repassados à Serveloja; nunca registrados).
     *
     * @param array $dados comprador{email,documento,telefone}, pagamento{valor,nomeFatura,parcelas},
     *                     cartaoCredito{numeroCartao,titular,dataExpiracao,codigoSeguranca}
     * @param string $chave_idempotencia UUID da tentativa, gravado antes do envio. A mesma chave localiza a venda
     *                                   em consultar_venda_por_referencia()
     */
    public function criar_venda(array $dados, $chave_idempotencia = '')
    {
        $headers = Serveloja_util::uuid_valido($chave_idempotencia) ? ['Idempotency-Key: ' . $chave_idempotencia] : [];

        return $this->requisitar('POST', '/vendas/v1/vendas', $dados, $headers);
    }

    public function consultar_venda($id)
    {
        return $this->requisitar('GET', '/vendas/v1/vendas/' . $this->id($id), null, [], self::TIMEOUT_CONSULTA_VENDA);
    }

    /**
     * Venda da tentativa, pela Idempotency-Key enviada na criação (não precisa do id).
     */
    public function consultar_venda_por_referencia($referencia)
    {
        if (!Serveloja_util::uuid_valido($referencia)) {
            throw new Serveloja_api_exception('Referência da venda inválida.');
        }

        return $this->requisitar('GET', '/vendas/v1/vendas?' . http_build_query(['referencia' => $referencia]), null, [], self::TIMEOUT_CONSULTA_VENDA);
    }

    public function devolver_venda($id, $descricao)
    {
        $descricao = Serveloja_util::texto($descricao, 500);
        if (strlen($descricao) < 10) {
            $descricao = 'Estorno solicitado no CRM.';
        }

        return $this->requisitar('PUT', '/vendas/v1/vendas/' . $this->id($id) . '/devolucao', [
            'motivo'    => 'OUTROS',
            'descricao' => $descricao,
        ]);
    }

    /**
     * Simulação das parcelas (sem repasse de taxas, o valor da parcela é o total dividido).
     *
     * @return array [numero => ['parcela' => float, 'total' => float]]
     */
    public function simular_parcelas($valor, $bandeira, $primeiros6, $ultimos4, $maximo, $repassar_taxas = false)
    {
        $linhas = $this->requisitar('GET', '/vendas/v1/vendas/parcelas?' . http_build_query([
            'valor'                   => number_format((float) $valor, 2, '.', ''),
            'bandeira'                => strtoupper((string) $bandeira) ?: 'VISA',
            'primeiros6'              => preg_match('/^\d{6}$/', (string) $primeiros6) ? $primeiros6 : '000000',
            '4ultimos'                => preg_match('/^\d{4}$/', (string) $ultimos4) ? $ultimos4 : '0000',
            'parcelas'                => max(1, min(12, (int) $maximo)),
            'repassarTaxas'           => $repassar_taxas ? 'true' : 'false',
            'repassarTaxaAntecipacao' => $repassar_taxas ? 'true' : 'false',
        ]));

        $planos = [];
        foreach ((array) $linhas as $linha) {
            $numero  = (int) ($linha['numeroParcela'] ?? 0);
            $parcela = Serveloja_util::dinheiro($linha['valorParcelamento'] ?? '');
            if ($numero >= 1 && $numero <= 12 && $parcela > 0) {
                $planos[$numero] = ['parcela' => $parcela, 'total' => round($parcela * $numero, 2)];
            }
        }
        ksort($planos);
        if (!$planos) {
            throw new Serveloja_api_exception('Simulação de parcelas vazia.', 0, $linhas);
        }

        return $planos;
    }

    public function bandeiras()
    {
        return $this->requisitar('GET', '/vendas/v1/bandeiras');
    }

    /* ----------------------------- Webhooks (somente leitura) ----------------------------- */

    /**
     * Webhooks do estabelecimento. O CRM nunca cadastra webhook: a Serveloja aceita um por evento e o
     * cadastro substituiria o de outro sistema da empresa (a confirmação no CRM é por consulta).
     */
    public function listar_webhooks()
    {
        return $this->requisitar('GET', '/cobrancas/v1/webhooks');
    }

    /* ----------------------------- HTTP ----------------------------- */

    private function id($id)
    {
        $id = preg_replace('/\D+/', '', (string) $id);
        if ($id === '') {
            throw new Serveloja_api_exception('Identificador da cobrança inválido.');
        }

        return $id;
    }

    /**
     * @param string[] $headers_extras ex.: Idempotency-Key
     * @param int|null $timeout        segundos; null = o da configuração
     *
     * @return array|string|null JSON decodificado
     *
     * @throws Serveloja_api_exception
     */
    public function requisitar($metodo, $caminho, $corpo = null, array $headers_extras = [], $timeout = null)
    {
        if ($this->chave === '') {
            throw new Serveloja_api_exception('Chave da API Serveloja não configurada.');
        }

        $headers = array_merge([
            'x-serveloja-api-key: ' . $this->chave,
            'Authorization: ' . $this->chave,
            'Accept: application/json',
            'X-Correlation-ID: ' . bin2hex(random_bytes(8)),
            'User-Agent: PerfexCRM-Serveloja/' . (defined('SERVELOJA_VERSION') ? SERVELOJA_VERSION : 'teste'),
        ], $headers_extras);

        $ch = curl_init($this->base . $caminho);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CUSTOMREQUEST  => $metodo,
            CURLOPT_CONNECTTIMEOUT => 10,
            CURLOPT_TIMEOUT        => $timeout ?: $this->timeout,
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2,
            CURLOPT_FOLLOWLOCATION => false,
        ]);

        if ($corpo !== null) {
            $headers[] = 'Content-Type: application/json';
            curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($corpo, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
        } elseif (in_array($metodo, ['POST', 'PUT', 'PATCH'], true)) {
            curl_setopt($ch, CURLOPT_POSTFIELDS, '');
        }
        curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);

        $inicio = microtime(true);
        $bruto  = curl_exec($ch);
        $status = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $erro   = curl_error($ch);
        curl_close($ch);
        unset($corpo);

        $this->ultima_resposta = ['status' => $status];

        if (is_callable($this->registrar)) {
            call_user_func($this->registrar, [
                'metodo'  => $metodo,
                // Consulta sem a query string (txid e simulações com BIN do cartão)
                'caminho' => strtok($caminho, '?'),
                'status'  => $status,
                'ms'      => (int) round((microtime(true) - $inicio) * 1000),
                'erro'    => $erro,
            ]);
        }

        if ($bruto === false) {
            throw new Serveloja_api_exception('Falha de comunicação com a Serveloja: ' . $erro, 0);
        }

        $vazio = trim($bruto) === '';
        $dados = $vazio ? null : json_decode($bruto, true);

        if ($status >= 200 && $status < 300) {
            return $vazio || $dados !== null ? $dados : $bruto;
        }

        throw new Serveloja_api_exception($this->mensagem_erro($status, is_array($dados) ? $dados : null), $status, $dados);
    }

    private function mensagem_erro($status, $dados)
    {
        $padrao = [
            400 => 'Dados recusados pela Serveloja.',
            401 => 'Chave da API inválida.',
            403 => 'A chave não tem acesso a este recurso.',
            404 => 'Cobrança não encontrada na Serveloja.',
            409 => 'Conflito na Serveloja (registro duplicado).',
            422 => 'Operação recusada pela Serveloja.',
            429 => 'Muitas requisições à Serveloja; tente novamente em instantes.',
        ];

        $partes = [];
        if ($dados) {
            foreach (['mensagem', 'message', 'detail'] as $chave) {
                if (!empty($dados[$chave]) && is_string($dados[$chave]) && stripos($dados[$chave], 'refer to the errors') === false) {
                    $partes[] = $dados[$chave];
                }
            }
            foreach ((array) ($dados['errors'] ?? []) as $chave => $erro) {
                if (is_array($erro)) {
                    $partes[] = trim(($erro['name'] ?? (is_string($chave) ? $chave : '')) . ': ' . ($erro['reason'] ?? implode(', ', array_filter($erro, 'is_string'))), ': ');
                } elseif (is_string($erro)) {
                    $partes[] = (is_string($chave) ? $chave . ': ' : '') . $erro;
                }
            }
        }

        $texto = Serveloja_util::texto(implode(' ', array_unique(array_filter($partes))), 400);

        return 'HTTP ' . $status . ' — ' . ($texto !== '' ? $texto : ($padrao[$status] ?? 'Erro na Serveloja.'));
    }
}
