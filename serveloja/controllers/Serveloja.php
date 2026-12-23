<?php

defined('BASEPATH') or exit('No direct script access allowed');

/**
 * Admin: transações Serveloja (consulta, estorno, cancelamento) e ações de configuração.
 *
 * @property Serveloja_service $serveloja_service
 * @property Serveloja_transacoes_model $serveloja_transacoes_model
 */
class Serveloja extends AdminController
{
    public function __construct()
    {
        parent::__construct();
        $this->load->library('serveloja/serveloja_service');
    }

    public function index()
    {
        redirect(admin_url('serveloja/transacoes'));
    }

    public function transacoes()
    {
        if (staff_cant('view', 'payments')) {
            access_denied('payments');
        }

        $filtros = [
            'status'     => in_array($this->input->get('status'), $this->status(), true) ? $this->input->get('status') : '',
            'metodo'     => in_array($this->input->get('metodo'), Serveloja_util::METODOS, true) ? $this->input->get('metodo') : '',
            'invoice_id' => (int) $this->input->get('invoice_id'),
        ];
        $pagina  = max(1, (int) $this->input->get('pagina'));
        $total   = $this->serveloja_transacoes_model->contar($filtros);

        $this->load->view('admin/transacoes', [
            'title'       => _l('serveloja_transacoes'),
            'filtros'     => $filtros,
            'transacoes'  => $this->serveloja_transacoes_model->listar($filtros, 50, ($pagina - 1) * 50),
            'total'       => $total,
            'pagina'      => $pagina,
            'paginas'     => max(1, (int) ceil($total / 50)),
            'status'      => $this->status(),
            'configurado' => $this->serveloja_service->configurado(),
        ]);
    }

    public function transacao($id = '')
    {
        if (staff_cant('view', 'payments')) {
            access_denied('payments');
        }
        $tx = $this->serveloja_transacoes_model->get($id);
        if (!$tx) {
            show_404();
        }

        $this->load->view('admin/transacao', [
            'title'   => _l('serveloja_transacao') . ' #' . $tx->id,
            'tx'      => $tx,
            'invoice' => $this->invoices_model->get($tx->invoice_id),
            'eventos' => $this->serveloja_transacoes_model->eventos($tx->id),
        ]);
    }

    /**
     * Consulta a cobrança na Serveloja agora.
     */
    public function atualizar($id = '')
    {
        $tx = $this->transacao_post($id, 'view');
        $tx = $this->serveloja_service->conciliar($tx, 'admin');
        set_alert($tx->erro ? 'warning' : 'success', $tx->erro ? e($tx->erro) : _l('serveloja_status_atualizado') . ': ' . _l('serveloja_status_' . $tx->status));
        $this->voltar($tx);
    }

    /**
     * Estorno (devolução do Pix ou da venda no cartão). Somente administradores.
     */
    public function estornar($id = '')
    {
        if (!is_admin()) {
            access_denied('serveloja');
        }
        $tx = $this->transacao_post($id, 'view');

        try {
            $tx = $this->serveloja_service->estornar($tx, 'admin');
            set_alert('success', _l('serveloja_estorno_ok') . ' ' . _l('serveloja_status_' . $tx->status));
        } catch (Serveloja_api_exception $e) {
            $this->serveloja_transacoes_model->evento($tx->id, 'admin', 'Estorno recusado: ' . $e->getMessage(), $this->serveloja_service->resumo($e->detalhes));
            set_alert('danger', e($e->getMessage()));
        }
        $this->voltar($tx);
    }

    public function cancelar($id = '')
    {
        $tx = $this->transacao_post($id, 'edit');

        try {
            $tx = $this->serveloja_service->cancelar($tx, 'admin');
            // Sem cancelar, só chega aqui o boleto que mudou de situação (por exemplo, foi pago)
            $cancelado = $tx->status === Serveloja_util::CANCELADO;
            set_alert($cancelado ? 'success' : 'warning', $cancelado ? _l('serveloja_cancelado_ok') : _l('serveloja_status_atualizado') . ': ' . _l('serveloja_status_' . $tx->status));
        } catch (Serveloja_api_exception $e) {
            $this->serveloja_transacoes_model->evento($tx->id, 'admin', 'Cancelamento recusado: ' . $e->getMessage(), $this->serveloja_service->resumo($e->detalhes));
            set_alert('danger', e($e->getMessage()));
        }
        $this->voltar($tx);
    }

    /* ----------------------------- Configuração (administrador) ----------------------------- */

    /**
     * Cartão com resultado incerto, conferido no portal Serveloja (somente administradores).
     */
    public function resolver_incerto($id = '')
    {
        if (!is_admin()) {
            access_denied('serveloja');
        }
        $tx = $this->transacao_post($id, 'edit');

        try {
            $tx = $this->serveloja_service->resolver_incerto($tx, $this->input->post('aprovado') === '1', (string) $this->input->post('venda_id'));
            set_alert('success', _l('serveloja_status_atualizado') . ': ' . _l('serveloja_status_' . $tx->status));
        } catch (Serveloja_api_exception $e) {
            set_alert('danger', e($e->getMessage()));
        }
        $this->voltar($tx);
    }

    /* ----------------------------- Configuração (administrador) ----------------------------- */

    public function testar_conexao()
    {
        $this->somente_admin_post();

        $r = $this->serveloja_service->testar_conexao();
        if ($r['pix'] && $r['cartao']) {
            set_alert('success', _l('serveloja_conexao_ok') . ($r['estabelecimento'] !== '' ? ' ' . _l('serveloja_conexao_estabelecimento', e($r['estabelecimento'])) : ''));
        } elseif ($r['pix'] || $r['cartao']) {
            set_alert('warning', _l('serveloja_conexao_parcial') . ' ' . e(implode(' ', $r['erros'])));
        } else {
            set_alert('danger', _l('serveloja_conexao_falhou') . ' ' . e(implode(' ', $r['erros'])));
        }
        redirect(admin_url('settings?group=payment_gateways&tab=online_payments_serveloja_tab'));
    }

    /* ----------------------------- Auxiliares ----------------------------- */

    private function status()
    {
        return [Serveloja_util::PENDENTE, Serveloja_util::PAGO, Serveloja_util::EXPIRADO, Serveloja_util::CANCELADO, Serveloja_util::RECUSADO,
            Serveloja_util::ESTORNO_SOLICITADO, Serveloja_util::ESTORNADO, Serveloja_util::INCERTO, Serveloja_util::ERRO];
    }

    private function transacao_post($id, $permissao)
    {
        if ($this->input->method() !== 'post') {
            show_404();
        }
        if (staff_cant($permissao, 'payments')) {
            access_denied('payments');
        }
        $tx = $this->serveloja_transacoes_model->get($id);
        if (!$tx) {
            show_404();
        }

        return $tx;
    }

    private function somente_admin_post()
    {
        if (!is_admin()) {
            access_denied('serveloja');
        }
        if ($this->input->method() !== 'post') {
            show_404();
        }
    }

    private function voltar($tx)
    {
        $destino = $this->input->post('voltar') === 'lista' ? admin_url('serveloja/transacoes') : admin_url('serveloja/transacao/' . $tx->id);
        redirect($destino);
    }
}
