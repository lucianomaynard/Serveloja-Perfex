<?php

defined('BASEPATH') or exit('No direct script access allowed');

/**
 * Páginas de pagamento do cliente (acesso pelo hash da fatura, como o link público da fatura).
 *
 * @property Serveloja_service $serveloja_service
 * @property Serveloja_transacoes_model $serveloja_transacoes_model
 */
class Pagamento extends App_Controller
{
    // Limite de cobranças novas por fatura por hora (evita gerar cobranças em massa pelo link público)
    const LIMITE_POR_HORA = 10;

    // Campos do pagador aceitos no formulário
    const CAMPOS_PAGADOR = ['nome', 'documento', 'email', 'telefone', 'cep', 'logradouro', 'numero', 'bairro', 'complemento', 'cidade', 'uf'];

    public function __construct()
    {
        parent::__construct();
        $this->load->library('serveloja/serveloja_service');
    }

    /**
     * Escolha do meio de pagamento (e dados do pagador que faltarem).
     */
    public function index($id = '', $hash = '')
    {
        $invoice = $this->fatura($id, $hash, true);
        $valor   = $this->valor($invoice);
        $metodos = $this->metodos();

        $abertas = array_filter($this->serveloja_transacoes_model->por_fatura($invoice->id), function ($tx) {
            return $tx->status === Serveloja_util::PENDENTE && $tx->serveloja_id && $tx->metodo !== 'cartao'
                && ($tx->metodo === 'boleto' || !$tx->expira_em || strtotime($tx->expira_em) > time() + 60);
        });

        $this->pagina('pagamento/escolha', [
            'invoice' => $invoice,
            'valor'   => $valor,
            'metodos' => $metodos,
            'pagador' => $this->serveloja_service->pagador($invoice),
            'abertas' => $abertas,
        ]);
    }

    /**
     * Gera (ou reaproveita) o Pix ou o boleto; cartão segue para o formulário do cartão.
     */
    public function gerar($id = '', $hash = '')
    {
        $invoice = $this->fatura($id, $hash, true);
        $voltar  = site_url('serveloja/pagamento/index/' . $invoice->id . '/' . $invoice->hash);
        if ($this->input->method() !== 'post') {
            redirect($voltar);
        }

        $metodo = (string) $this->input->post('metodo');
        if (!in_array($metodo, $this->metodos(), true)) {
            set_alert('danger', _l('serveloja_metodo_indisponivel'));
            redirect($voltar);
        }
        if ($metodo === 'cartao') {
            redirect(site_url('serveloja/pagamento/cartao/' . $invoice->id . '/' . $invoice->hash));
        }

        $this->limitar_tentativas($invoice, $voltar);

        $informado = $this->informado();
        $terceiro  = $this->input->post('terceiro') === '1';
        $pagador   = $this->serveloja_service->pagador($invoice, $informado, $terceiro);
        if ($pagador['faltando'][$metodo]) {
            set_alert('danger', _l($terceiro ? 'serveloja_dados_terceiro_faltando' : ($metodo === 'boleto' ? 'serveloja_dados_boleto_faltando' : 'serveloja_dados_pagador_faltando')));
            redirect($voltar . '?metodo=' . $metodo);
        }

        try {
            $valor = $this->valor($invoice);
            $tx    = $metodo === 'pix'
                ? $this->serveloja_service->criar_pix($invoice, $valor, $pagador)
                : $this->serveloja_service->criar_boleto($invoice, $valor, $pagador);
        } catch (Serveloja_api_exception $e) {
            log_message('error', 'Serveloja (fatura ' . $invoice->id . ', ' . $metodo . '): ' . $e->getMessage());
            set_alert('danger', _l('serveloja_falha_gerar') . ($e->recusa() ? ' ' . preg_replace('/^HTTP \d+ — /u', '', $e->getMessage()) : ''));
            redirect($voltar . '?metodo=' . $metodo);
        }

        // CPF de outra pessoa nunca vai para o cadastro do cliente (2.3.3)
        if (!empty($informado['documento']) && !$terceiro) {
            $this->serveloja_service->completar_documento_cliente($invoice, $pagador['documento']);
        }

        redirect(site_url('serveloja/pagamento/ver/' . $invoice->id . '/' . $invoice->hash . '/' . $tx->id));
    }

    /**
     * Formulário do cartão (GET) e pagamento (POST). Os dados do cartão são enviados à Serveloja e descartados.
     */
    public function cartao($id = '', $hash = '')
    {
        $invoice = $this->fatura($id, $hash, true);
        $valor   = $this->valor($invoice);
        $voltar  = site_url('serveloja/pagamento/cartao/' . $invoice->id . '/' . $invoice->hash);

        if (!in_array('cartao', $this->metodos(), true)) {
            set_alert('danger', _l('serveloja_metodo_indisponivel'));
            redirect(site_url('serveloja/pagamento/index/' . $invoice->id . '/' . $invoice->hash));
        }
        $this->exigir_https();
        // Página com dados de cartão: sem cache e sem ser exibida dentro de outros sites
        $this->output->set_header('Cache-Control: no-store, private')->set_header('X-Frame-Options: DENY');

        if ($this->input->method() !== 'post') {
            return $this->pagina('pagamento/cartao', [
                'invoice'   => $invoice,
                'valor'     => $valor,
                'pagador'   => $this->serveloja_service->pagador($invoice),
                'parcelas'  => $this->serveloja_service->max_parcelas(),
                'incerto'   => $this->serveloja_transacoes_model->cartao_incerto($invoice->id),
            ]);
        }

        $this->limitar_tentativas($invoice, $voltar);

        $informado = $this->informado();
        $terceiro  = $this->input->post('terceiro') === '1';
        $pagador   = $this->serveloja_service->pagador($invoice, $informado, $terceiro);
        if ($pagador['faltando']['cartao']) {
            set_alert('danger', _l($terceiro ? 'serveloja_dados_terceiro_faltando' : 'serveloja_dados_pagador_faltando'));
            redirect($voltar);
        }

        try {
            $tx = $this->serveloja_service->pagar_cartao($invoice, $valor, $pagador, [
                'numero'   => $this->input->post('cartao_numero'),
                'titular'  => $this->input->post('cartao_titular'),
                'validade' => $this->input->post('cartao_validade'),
                'cvv'      => $this->input->post('cartao_cvv'),
                'parcelas' => $this->input->post('cartao_parcelas'),
            ]);
        } catch (Serveloja_api_exception $e) {
            set_alert('danger', $e->getMessage());
            redirect($voltar);
        }

        if (!empty($informado['documento']) && !$terceiro) {
            $this->serveloja_service->completar_documento_cliente($invoice, $pagador['documento']);
        }

        set_alert('success', _l('serveloja_pagamento_confirmado'));
        redirect($this->url_fatura($invoice));
    }

    /**
     * Parcelas disponíveis para o cartão digitado (POST com os 6 primeiros e 4 últimos dígitos).
     */
    public function parcelas($id = '', $hash = '')
    {
        $invoice = $this->fatura($id, $hash, true);
        if ($this->input->method() !== 'post' || !in_array('cartao', $this->metodos(), true)) {
            show_404();
        }

        $valor  = $this->valor($invoice);
        $maximo = $this->serveloja_service->max_parcelas();
        $bin    = Serveloja_util::digitos($this->input->post('primeiros6'));
        $final  = Serveloja_util::digitos($this->input->post('ultimos4'));
        $opcoes = [];

        if ($maximo > 1 || $this->serveloja_service->repassar_juros()) {
            try {
                $planos = $this->serveloja_service->api()->simular_parcelas($valor, Serveloja_util::bandeira($bin) ?: 'VISA', $bin, $final, $maximo, $this->serveloja_service->repassar_juros());
                foreach ($planos as $numero => $plano) {
                    $total    = $this->serveloja_service->repassar_juros() ? max($valor, $plano['total']) : $valor;
                    $opcoes[] = [
                        'numero' => $numero,
                        'texto'  => $numero . 'x de ' . app_format_money($this->serveloja_service->repassar_juros() ? $plano['parcela'] : round($valor / $numero, 2), 'BRL')
                            . ($total > $valor + 0.009 ? ' (total ' . app_format_money($total, 'BRL') . ')' : ' ' . _l('serveloja_sem_juros')),
                    ];
                }
            } catch (Serveloja_api_exception $e) {
                log_message('error', 'Serveloja parcelas (fatura ' . $invoice->id . '): ' . $e->getMessage());
            }
        }
        if (!$opcoes) {
            $opcoes[] = ['numero' => 1, 'texto' => '1x de ' . app_format_money($valor, 'BRL')];
        }

        $this->json(['bandeira' => Serveloja_util::bandeira($bin), 'opcoes' => $opcoes]);
    }

    /**
     * Pix (QR Code e copia e cola) ou boleto (link do boleto e linha digitável).
     */
    public function ver($id = '', $hash = '', $tx_id = '')
    {
        $invoice = $this->fatura($id, $hash);
        $tx      = $this->transacao($invoice, $tx_id);

        if ($tx->status === Serveloja_util::PAGO) {
            set_alert('success', _l('serveloja_pagamento_confirmado'));
            redirect($this->url_fatura($invoice));
        }
        if ($tx->metodo === 'cartao') {
            redirect($this->url_fatura($invoice));
        }

        $this->pagina('pagamento/' . $tx->metodo, ['invoice' => $invoice, 'tx' => $tx]);
    }

    /**
     * JSON consultado pela página a cada poucos segundos; a API é consultada no máximo a cada 5 s por cobrança.
     */
    public function status($id = '', $hash = '', $tx_id = '')
    {
        $invoice = $this->fatura($id, $hash);
        $tx      = $this->transacao($invoice, $tx_id);

        $intervalo = $tx->metodo === 'boleto' ? 60 : 5;
        if ($tx->metodo !== 'cartao' && Serveloja_util::consultavel($tx) && (!$tx->consultado_em || strtotime($tx->consultado_em) < time() - $intervalo)) {
            $tx = $this->serveloja_service->conciliar($tx, 'cliente');
        }

        $this->json([
            'status'    => $tx->status,
            'pago'      => $tx->status === Serveloja_util::PAGO,
            'encerrado' => !Serveloja_util::status_aberto($tx->status),
            'redirect'  => $this->url_fatura($invoice),
        ]);
    }

    /* ----------------------------- Auxiliares ----------------------------- */

    /**
     * @param bool $nova_cobranca true nas páginas que criam cobrança: exige a Serveloja permitida na fatura
     */
    private function fatura($id, $hash, $nova_cobranca = false)
    {
        check_invoice_restrictions($id, $hash);
        $invoice = $this->invoices_model->get($id);
        load_client_language($invoice->clientid);

        if ($nova_cobranca && ((int) $invoice->status === Invoices_model::STATUS_CANCELLED || !is_payment_mode_allowed_for_invoice('serveloja', $invoice->id))) {
            set_alert('warning', _l('serveloja_nao_permitido_fatura'));
            redirect($this->url_fatura($invoice));
        }

        return $invoice;
    }

    private function metodos()
    {
        $metodos = $this->serveloja_service->metodos_habilitados();
        if (!$this->serveloja_service->configurado() || !$metodos) {
            set_alert('warning', _l('serveloja_nao_configurado'));
            redirect(site_url('clients'));
        }

        return $metodos;
    }

    private function transacao($invoice, $tx_id)
    {
        $tx = $this->serveloja_transacoes_model->da_fatura($invoice->id, $tx_id);
        if (!$tx) {
            show_404();
        }

        return $tx;
    }

    private function informado()
    {
        $dados = [];
        foreach (self::CAMPOS_PAGADOR as $campo) {
            $dados[$campo] = (string) $this->input->post($campo, true);
        }

        return $dados;
    }

    private function limitar_tentativas($invoice, $voltar)
    {
        $criadas = $this->db->where('invoice_id', $invoice->id)->where('created_at >', date('Y-m-d H:i:s', time() - 3600))
            ->count_all_results(db_prefix() . 'serveloja_transacoes');
        if ($criadas >= self::LIMITE_POR_HORA) {
            set_alert('danger', _l('serveloja_limite_tentativas'));
            redirect($voltar);
        }
    }

    /**
     * Dados de cartão só trafegam por HTTPS (exceto no servidor local de testes).
     */
    private function exigir_https()
    {
        $host = strtolower((string) parse_url(site_url(), PHP_URL_HOST));
        if (!is_https() && !in_array($host, ['127.0.0.1', 'localhost'], true)) {
            show_error(_l('serveloja_cartao_exige_https'), 403);
        }
    }

    /**
     * Valor escolhido em "Pagar agora" (sessão) limitado ao saldo; sem sessão, o saldo da fatura.
     */
    private function valor($invoice)
    {
        $restante = (float) get_invoice_total_left_to_pay($invoice->id, $invoice->total);
        if ($restante <= 0) {
            set_alert('success', _l('serveloja_fatura_paga'));
            redirect($this->url_fatura($invoice));
        }

        $escolhido = (float) $this->session->userdata('serveloja_valor_' . $invoice->id);

        return Serveloja_util::valor($escolhido > 0 && $escolhido <= $restante ? $escolhido : $restante);
    }

    private function url_fatura($invoice)
    {
        return site_url('invoice/' . $invoice->id . '/' . $invoice->hash);
    }

    private function json(array $dados)
    {
        $this->output->set_content_type('application/json')->set_header('Cache-Control: no-store')->set_output(json_encode($dados));
    }

    private function pagina($view, array $data)
    {
        $data['title'] = _l('serveloja_pagamento_fatura') . ' ' . format_invoice_number($data['invoice']->id);
        $this->load->view('serveloja/pagamento/topo', $data);
        $this->load->view('serveloja/' . $view, $data);
        $this->load->view('serveloja/pagamento/rodape', $data);
    }
}
