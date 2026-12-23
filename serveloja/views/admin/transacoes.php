<?php defined('BASEPATH') or exit('No direct script access allowed'); ?>
<?php init_head(); ?>
<div id="wrapper">
    <div class="content">
        <div class="tw-flex tw-justify-between tw-items-center tw-mb-3">
            <h4 class="tw-my-0 tw-font-semibold"><?= e($title); ?></h4>
            <?php if (is_admin()) { ?>
            <a href="<?= admin_url('settings?group=payment_gateways&tab=online_payments_serveloja_tab'); ?>" class="btn btn-default"><i class="fa-solid fa-gear"></i> <?= _l('serveloja_configuracoes'); ?></a>
            <?php } ?>
        </div>

        <?php if (!$configurado) { ?>
        <div class="alert alert-warning"><?= _l('serveloja_nao_configurado'); ?></div>
        <?php } ?>

        <div class="panel_s">
            <div class="panel-body">
                <form method="get" action="<?= admin_url('serveloja/transacoes'); ?>" class="row">
                    <div class="col-md-3">
                        <select name="metodo" class="form-control">
                            <option value=""><?= _l('serveloja_todos_metodos'); ?></option>
                            <?php foreach (Serveloja_util::METODOS as $metodo) { ?>
                            <option value="<?= $metodo; ?>" <?= $filtros['metodo'] === $metodo ? 'selected' : ''; ?>><?= e(_l('serveloja_metodo_' . $metodo)); ?></option>
                            <?php } ?>
                        </select>
                    </div>
                    <div class="col-md-3">
                        <select name="status" class="form-control">
                            <option value=""><?= _l('serveloja_todos_status'); ?></option>
                            <?php foreach ($status as $item) { ?>
                            <option value="<?= $item; ?>" <?= $filtros['status'] === $item ? 'selected' : ''; ?>><?= e(_l('serveloja_status_' . $item)); ?></option>
                            <?php } ?>
                        </select>
                    </div>
                    <div class="col-md-2">
                        <input type="number" min="1" name="invoice_id" class="form-control" placeholder="<?= e(_l('serveloja_id_fatura')); ?>" value="<?= $filtros['invoice_id'] ?: ''; ?>">
                    </div>
                    <div class="col-md-4">
                        <button class="btn btn-primary" type="submit"><?= _l('filter'); ?></button>
                        <a class="btn btn-default" href="<?= admin_url('serveloja/transacoes'); ?>"><?= _l('serveloja_limpar'); ?></a>
                    </div>
                </form>
                <hr class="hr-panel-separator">

                <div class="table-responsive">
                    <table class="table table-striped">
                        <thead>
                            <tr>
                                <th>#</th>
                                <th><?= _l('serveloja_data'); ?></th>
                                <th><?= _l('invoice'); ?></th>
                                <th><?= _l('client'); ?></th>
                                <th><?= _l('serveloja_metodo'); ?></th>
                                <th class="text-right"><?= _l('serveloja_valor'); ?></th>
                                <th><?= _l('serveloja_status'); ?></th>
                                <th><?= _l('serveloja_id_serveloja'); ?></th>
                                <th><?= _l('serveloja_acoes'); ?></th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (!$transacoes) { ?>
                            <tr><td colspan="9" class="text-center text-muted"><?= _l('serveloja_nenhuma_transacao'); ?></td></tr>
                            <?php } ?>
                            <?php foreach ($transacoes as $tx) { ?>
                            <tr>
                                <td><a href="<?= admin_url('serveloja/transacao/' . $tx->id); ?>"><?= $tx->id; ?></a></td>
                                <td><?= e(_dt($tx->created_at)); ?></td>
                                <td><a href="<?= admin_url('invoices/list_invoices/' . $tx->invoice_id); ?>"><?= e(format_invoice_number($tx->invoice_id)); ?></a></td>
                                <td><?= $tx->clientid ? '<a href="' . admin_url('clients/client/' . $tx->clientid) . '">' . e(trim((string) $tx->company) ?: '#' . $tx->clientid) . '</a>' : ''; ?></td>
                                <td><?= e(_l('serveloja_metodo_' . $tx->metodo)); ?></td>
                                <td class="text-right"><?= e(app_format_money($tx->valor_pago ?: $tx->valor, 'BRL')); ?></td>
                                <td>
                                    <?php $this->load->view('serveloja/admin/_status', ['status' => $tx->status]); ?>
                                    <?php if ($tx->erro) { ?><i class="fa-solid fa-circle-exclamation text-danger" data-toggle="tooltip" title="<?= e($tx->erro); ?>"></i><?php } ?>
                                </td>
                                <td><?= e($tx->serveloja_id ?: '—'); ?></td>
                                <td><?php $this->load->view('serveloja/admin/_acoes', ['tx' => $tx, 'voltar' => 'lista']); ?></td>
                            </tr>
                            <?php } ?>
                        </tbody>
                    </table>
                </div>

                <?php if ($paginas > 1) { ?>
                <ul class="pagination">
                    <?php for ($p = 1; $p <= $paginas; $p++) { ?>
                    <li class="<?= $p === $pagina ? 'active' : ''; ?>"><a href="<?= admin_url('serveloja/transacoes?' . http_build_query(array_filter($filtros) + ['pagina' => $p])); ?>"><?= $p; ?></a></li>
                    <?php } ?>
                </ul>
                <?php } ?>
                <p class="text-muted"><?= _l('serveloja_total_transacoes', $total); ?></p>
            </div>
        </div>
    </div>
</div>
<?php init_tail(); ?>
</body>
</html>
