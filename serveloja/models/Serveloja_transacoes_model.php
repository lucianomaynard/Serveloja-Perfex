<?php

defined('BASEPATH') or exit('No direct script access allowed');

/**
 * Transações (cobranças criadas na Serveloja) e eventos de auditoria.
 */
class Serveloja_transacoes_model extends App_Model
{
    /** Início do evento gravado quando o cancelamento automático falha (mesmo texto desde a 2.3.x: conta as falhas antigas) */
    const FALHA_CANCELAMENTO = 'Não foi possível cancelar o boleto após a fatura ser paga';

    private $tabela;
    private $eventos;

    public function __construct()
    {
        parent::__construct();
        $this->tabela  = db_prefix() . 'serveloja_transacoes';
        $this->eventos = db_prefix() . 'serveloja_eventos';
    }

    public function criar(array $dados)
    {
        $agora = date('Y-m-d H:i:s');
        $dados = array_merge([
            'status'       => Serveloja_util::PENDENTE,
            'idempotencia' => Serveloja_util::uuid(),
            'created_at'   => $agora,
            'updated_at'   => $agora,
        ], $dados);

        // 2.3.3 — até o "Atualizar banco de dados" criar a coluna, a cobrança sai sem a marca de terceiro
        // (sem isso, todo Pix/boleto/cartão falharia entre a publicação e a atualização)
        if (array_key_exists('pagador_terceiro', $dados) && !$this->db->field_exists('pagador_terceiro', $this->tabela)) {
            unset($dados['pagador_terceiro']);
        }

        $this->db->insert($this->tabela, $dados);

        return $this->get((int) $this->db->insert_id());
    }

    public function atualizar($id, array $dados)
    {
        $dados['updated_at'] = date('Y-m-d H:i:s');
        $this->db->where('id', (int) $id)->update($this->tabela, $dados);

        return $this->get($id);
    }

    public function get($id)
    {
        return $this->db->where('id', (int) $id)->get($this->tabela)->row();
    }

    public function da_fatura($invoice_id, $id)
    {
        return $this->db->where('id', (int) $id)->where('invoice_id', (int) $invoice_id)->get($this->tabela)->row();
    }

    public function por_fatura($invoice_id)
    {
        return $this->db->where('invoice_id', (int) $invoice_id)->order_by('id', 'desc')->get($this->tabela)->result();
    }

    /**
     * Cobrança pendente que ainda serve para o mesmo pagamento (evita gerar Pix/boleto/link repetidos).
     *
     * @param string|null $documento CPF/CNPJ do pagador: com o cadastro corrigido ou outra pessoa pagando (2.3.3), a
     *                               cobrança antiga não é reaproveitada — sairia em nome de outro. No boleto, o
     *                               segundo que ficar em aberto é cancelado quando um deles é pago
     *                               (Serveloja_service::cancelar_outras_pendentes)
     */
    public function reutilizavel($invoice_id, $metodo, $valor, $vencimento = null, $documento = null)
    {
        $this->db->where('invoice_id', (int) $invoice_id)
            ->where('metodo', $metodo)
            ->where('status', Serveloja_util::PENDENTE)
            ->where('serveloja_id IS NOT NULL', null, false)
            ->where('valor', number_format((float) $valor, 2, '.', ''));

        if ($documento !== null) {
            $this->db->where('pagador_documento', $documento);
        }

        if ($metodo === 'boleto') {
            $this->db->where('vencimento', $vencimento);
        } else {
            // Pix/link com pelo menos 5 minutos de validade
            $this->db->group_start()
                ->where('expira_em IS NULL', null, false)
                ->or_where('expira_em >', date('Y-m-d H:i:s', time() + 300))
                ->group_end();
        }

        return $this->db->order_by('id', 'desc')->limit(1)->get($this->tabela)->row();
    }

    /**
     * Cobranças que ainda podem mudar, para a conciliação do cron; as mais antigas consultadas primeiro.
     */
    public function para_conciliar($limite = 30)
    {
        $agora = time();
        $this->db->group_start()
                // Pix: pendente (até 3 dias da criação) ou com devolução pedida (sem limite), a cada 2 minutos
                ->group_start()
                    ->where('metodo', 'pix')
                    ->where('serveloja_id IS NOT NULL', null, false)
                    ->group_start()
                        ->where('status', Serveloja_util::ESTORNO_SOLICITADO)
                        ->or_group_start()
                            ->where('status', Serveloja_util::PENDENTE)
                            ->where('created_at >', date('Y-m-d H:i:s', $agora - 3 * 86400))
                        ->group_end()
                    ->group_end()
                    ->group_start()->where('consultado_em IS NULL', null, false)->or_where('consultado_em <', date('Y-m-d H:i:s', $agora - 120))->group_end()
                ->group_end()
                // Pix expirado: o banco ainda pode confirmar o pagamento; por 24 h, a cada 10 minutos
                ->or_group_start()
                    ->where('metodo', 'pix')
                    ->where('status', Serveloja_util::EXPIRADO)
                    ->where('serveloja_id IS NOT NULL', null, false)
                    ->where('expira_em >', date('Y-m-d H:i:s', $agora - Serveloja_util::PIX_HORAS_APOS_EXPIRAR * 3600))
                    ->group_start()->where('consultado_em IS NULL', null, false)->or_where('consultado_em <', date('Y-m-d H:i:s', $agora - 600))->group_end()
                ->group_end()
                // Cartão com resultado incerto e localizável: de 2 minutos a 7 dias após o envio, a cada 5 minutos
                ->or_group_start()
                    ->where('metodo', 'cartao')
                    ->where('status', Serveloja_util::INCERTO)
                    ->group_start()->where('serveloja_id IS NOT NULL', null, false)->or_like('idempotencia', '-')->group_end()
                    ->where('created_at <', date('Y-m-d H:i:s', $agora - 120))
                    ->where('created_at >', date('Y-m-d H:i:s', $agora - 7 * 86400))
                    ->group_start()->where('consultado_em IS NULL', null, false)->or_where('consultado_em <', date('Y-m-d H:i:s', $agora - 300))->group_end()
                ->group_end()
                // Boleto: até 60 dias após o vencimento, a cada 30 minutos
                ->or_group_start()
                    ->where('metodo', 'boleto')
                    ->where_in('status', [Serveloja_util::PENDENTE, Serveloja_util::ESTORNO_SOLICITADO])
                    ->where('serveloja_id IS NOT NULL', null, false)
                    ->where('vencimento >=', date('Y-m-d', $agora - 60 * 86400))
                    ->group_start()->where('consultado_em IS NULL', null, false)->or_where('consultado_em <', date('Y-m-d H:i:s', $agora - 1800))->group_end()
                ->group_end()
            ->group_end()
            ->order_by('consultado_em IS NULL', 'DESC', false)
            ->order_by('consultado_em', 'ASC')
            ->limit((int) $limite);

        return $this->db->get($this->tabela)->result();
    }

    /**
     * Pagamento com cartão sem resultado confirmado nesta fatura (bloqueia nova tentativa até ser conferido).
     */
    public function cartao_incerto($invoice_id)
    {
        return $this->db->where('invoice_id', (int) $invoice_id)->where('metodo', 'cartao')->where('status', Serveloja_util::INCERTO)
            ->count_all_results($this->tabela) > 0;
    }

    /**
     * Cartões recusados a partir de um IP no período.
     */
    public function recusas_cartao_por_ip($ip, $segundos)
    {
        if ($ip === '') {
            return 0;
        }

        return (int) $this->db->where('origem', 'cliente')->where('ip', $ip)->like('descricao', 'Cartão recusado', 'after')
            ->where('created_at >', date('Y-m-d H:i:s', time() - (int) $segundos))
            ->count_all_results($this->eventos);
    }

    public function listar(array $filtros, $limite = 50, $inicio = 0)
    {
        $this->filtrar($filtros);

        // Cliente sem empresa (pessoa física) aparece com o nome do contato principal, como no resto do Perfex
        return $this->db->select('t.*, i.clientid')->select(get_sql_select_client_company(), false)
            ->from($this->tabela . ' t')
            ->join(db_prefix() . 'invoices i', 'i.id = t.invoice_id', 'left')
            ->join(db_prefix() . 'clients', db_prefix() . 'clients.userid = i.clientid', 'left')
            ->order_by('t.id', 'desc')
            ->limit((int) $limite, (int) $inicio)
            ->get()->result();
    }

    public function contar(array $filtros)
    {
        $this->filtrar($filtros);

        return (int) $this->db->from($this->tabela . ' t')->count_all_results();
    }

    private function filtrar(array $filtros)
    {
        if (!empty($filtros['status'])) {
            $this->db->where('t.status', $filtros['status']);
        }
        if (!empty($filtros['metodo'])) {
            $this->db->where('t.metodo', $filtros['metodo']);
        }
        if (!empty($filtros['invoice_id'])) {
            $this->db->where('t.invoice_id', (int) $filtros['invoice_id']);
        }
    }

    /* ----------------------------- Eventos ----------------------------- */

    public function evento($transacao_id, $origem, $descricao, $dados = null)
    {
        $CI = &get_instance();
        if ($dados !== null && !is_string($dados)) {
            $dados = json_encode($dados, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PARTIAL_OUTPUT_ON_ERROR);
        }

        $this->db->insert($this->eventos, [
            'transacao_id' => $transacao_id ? (int) $transacao_id : null,
            'origem'       => substr($origem, 0, 20),
            'descricao'    => Serveloja_util::texto($descricao, 255),
            'dados'        => $dados !== null ? substr($dados, 0, 60000) : null,
            'ip'           => is_cli() ? null : substr((string) $CI->input->ip_address(), 0, 45),
            'staff_id'     => is_staff_logged_in() ? get_staff_user_id() : null,
            'created_at'   => date('Y-m-d H:i:s'),
        ]);
    }

    /**
     * Tentativas automáticas de cancelar o boleto que falharam: total e horário da última.
     */
    public function falhas_cancelamento($transacao_id)
    {
        $l = $this->db->select('COUNT(*) AS total, MAX(created_at) AS ultima', false)
            ->where('transacao_id', (int) $transacao_id)->where('origem', 'sistema')->like('descricao', self::FALHA_CANCELAMENTO, 'after')
            ->get($this->eventos)->row();

        return ['total' => (int) $l->total, 'ultima' => $l->ultima];
    }

    public function eventos($transacao_id)
    {
        return $this->db->where('transacao_id', (int) $transacao_id)->order_by('id', 'desc')->limit(100)->get($this->eventos)->result();
    }

    public function eventos_recentes($limite = 30)
    {
        return $this->db->order_by('id', 'desc')->limit((int) $limite)->get($this->eventos)->result();
    }

    /**
     * Eventos com mais de 180 dias (payloads de webhook e registros de consulta).
     */
    public function limpar_eventos_antigos()
    {
        $this->db->where('created_at <', date('Y-m-d H:i:s', time() - 180 * 86400))->delete($this->eventos);
    }
}
