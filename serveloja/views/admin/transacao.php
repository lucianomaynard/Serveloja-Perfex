<?php defined('BASEPATH') or exit('No direct script access allowed'); ?>
<?php init_head(); ?>
<div id="wrapper">
    <div class="content">
        <div class="row">
            <div class="col-md-7">
                <h4 class="tw-mt-0 tw-font-semibold"><?= e($title); ?> — <?= e(_l('serveloja_metodo_' . $tx->metodo)); ?></h4>
                <div class="panel_s">
                    <div class="panel-body">
                        <table class="table table-condensed">
                            <tr><th><?= _l('invoice'); ?></th><td><a href="<?= admin_url('invoices/list_invoices/' . $tx->invoice_id); ?>"><?= e(format_invoice_number($tx->invoice_id)); ?></a><?= $invoice ? ' — ' . e(trim((string) get_company_name($invoice->clientid)) ?: ($invoice->client->company ?? '')) : ''; ?></td></tr>
                            <tr><th><?= _l('serveloja_status'); ?></th><td><?php $this->load->view('serveloja/admin/_status', ['status' => $tx->status]); ?> <span class="text-muted"><?= e($tx->status_api); ?></span></td></tr>
                            <tr><th><?= _l('serveloja_valor'); ?></th><td><?= e(app_format_money($tx->valor, 'BRL')); ?><?= $tx->valor_pago !== null ? ' · ' . _l('serveloja_valor_pago') . ' ' . e(app_format_money($tx->valor_pago, 'BRL')) : ''; ?></td></tr>
                            <tr><th><?= _l('serveloja_id_serveloja'); ?></th><td><?= e($tx->serveloja_id ?: '—'); ?><?= $tx->txid && $tx->metodo === 'pix' ? ' · txid ' . e($tx->txid) : ''; ?></td></tr>
                            <?php if ($tx->metodo === 'cartao') { ?><tr><th><?= _l('serveloja_cartao'); ?></th><td><?= e(trim(($tx->cartao_bandeira ?: '') . ' ' . _l('serveloja_final') . ' ' . $tx->cartao_final)); ?><?= $tx->parcelas ? ' · ' . (int) $tx->parcelas . 'x' : ''; ?><?= $tx->txid ? ' · ' . _l('serveloja_codigo_transacao') . ' ' . e($tx->txid) : ''; ?></td></tr><?php } ?>
                            <?php if ($tx->vencimento) { ?><tr><th><?= _l('serveloja_vencimento'); ?></th><td><?= e(_d($tx->vencimento)); ?></td></tr><?php } ?>
                            <?php if ($tx->expira_em) { ?><tr><th><?= _l('serveloja_expira_em'); ?></th><td><?= e(_dt($tx->expira_em)); ?></td></tr><?php } ?>
                            <?php if ($tx->linha_digitavel) { ?><tr><th><?= _l('serveloja_boleto_linha'); ?></th><td><code><?= e($tx->linha_digitavel); ?></code></td></tr><?php } ?>
                            <?php if ($tx->url_pagamento) { ?><tr><th><?= _l('serveloja_boleto_link'); ?></th><td><a href="<?= e($tx->url_pagamento); ?>" target="_blank" rel="noopener"><?= e($tx->url_pagamento); ?></a></td></tr><?php } ?>
                            <tr><th><?= _l('serveloja_pagador'); ?></th><td><?= e($tx->pagador_nome); ?><?= $tx->pagador_documento ? ' · ' . e(substr($tx->pagador_documento, 0, 3) . '…' . substr($tx->pagador_documento, -2)) : ''; ?><?= $tx->pagador_email ? ' · ' . e($tx->pagador_email) : ''; ?><?= !empty($tx->pagador_terceiro) ? ' <span class="label label-warning">' . _l('serveloja_terceiro_selo') . '</span>' : ''; ?></td></tr>
                            <tr><th><?= _l('serveloja_pagamento_fatura_registro'); ?></th><td><?= $tx->payment_record_id ? '<a href="' . admin_url('payments/payment/' . $tx->payment_record_id) . '">#' . $tx->payment_record_id . '</a>' : '—'; ?><?= $tx->pago_em ? ' · ' . e(_dt($tx->pago_em)) : ''; ?></td></tr>
                            <?php if ($tx->estornado_em) { ?><tr><th><?= _l('serveloja_estornado_em'); ?></th><td><?= e(_dt($tx->estornado_em)); ?><?= $tx->estornado_por ? ' · ' . e(get_staff_full_name($tx->estornado_por)) : ''; ?></td></tr><?php } ?>
                            <tr><th><?= _l('serveloja_criado_em'); ?></th><td><?= e(_dt($tx->created_at)); ?><?= $tx->staff_id ? ' · ' . e(get_staff_full_name($tx->staff_id)) : ''; ?></td></tr>
                            <?php if ($tx->consultado_em) { ?><tr><th><?= _l('serveloja_consultado_em'); ?></th><td><?= e(_dt($tx->consultado_em)); ?></td></tr><?php } ?>
                            <?php if ($tx->erro) { ?><tr><th><?= _l('serveloja_erro'); ?></th><td class="text-danger"><?= e($tx->erro); ?></td></tr><?php } ?>
                        </table>
                        <?php $this->load->view('serveloja/admin/_acoes', ['tx' => $tx, 'voltar' => 'detalhe']); ?>
                        <a href="<?= admin_url('serveloja/transacoes?invoice_id=' . $tx->invoice_id); ?>" class="btn btn-default btn-xs"><?= _l('serveloja_outras_da_fatura'); ?></a>
                    </div>
                </div>
            </div>
            <div class="col-md-5">
                <h4 class="tw-mt-0 tw-font-semibold"><?= _l('serveloja_eventos'); ?></h4>
                <div class="panel_s">
                    <div class="panel-body">
                        <?php if (!$eventos) { ?><p class="text-muted"><?= _l('serveloja_nenhum_evento'); ?></p><?php } ?>
                        <?php foreach ($eventos as $evento) { ?>
                        <div class="tw-mb-3">
                            <div><strong><?= e($evento->descricao); ?></strong></div>
                            <small class="text-muted"><?= e(_dt($evento->created_at)); ?> · <?= e($evento->origem); ?><?= $evento->staff_id ? ' · ' . e(get_staff_full_name($evento->staff_id)) : ''; ?><?= $evento->ip ? ' · ' . e($evento->ip) : ''; ?></small>
                            <?php if ($evento->dados) { ?>
                            <details><summary class="text-muted small"><?= _l('serveloja_ver_dados'); ?></summary><pre style="white-space:pre-wrap;max-height:260px;overflow:auto;font-size:11px"><?= e($evento->dados); ?></pre></details>
                            <?php } ?>
                        </div>
                        <?php } ?>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>
<?php init_tail(); ?>
</body>
</html>
