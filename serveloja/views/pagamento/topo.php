<?php defined('BASEPATH') or exit('No direct script access allowed'); ?>
<?= payment_gateway_head(e($title)); ?>
<link rel="stylesheet" href="<?= base_url('assets/plugins/font-awesome/css/all.min.css'); ?>">
<link rel="stylesheet" href="<?= module_dir_url('serveloja', 'assets/css/pagamento.css') . '?v=' . SERVELOJA_VERSION; ?>">
<body class="serveloja-pagamento">
<div class="container">
    <div class="sl-caixa">
        <div class="text-center sl-logo"><?= payment_gateway_logo(); ?></div>
        <?php foreach (['danger', 'warning', 'info', 'success'] as $tipo) {
            $alerta = get_instance()->session->flashdata('message-' . $tipo);
            if ($alerta) { ?>
        <div class="alert alert-<?= $tipo; ?>"><?= e($alerta); ?></div>
        <?php }
        } ?>
        <div class="sl-cabecalho">
            <div>
                <span class="sl-rotulo"><?= _l('serveloja_pagamento_fatura'); ?></span>
                <a href="<?= site_url('invoice/' . $invoice->id . '/' . $invoice->hash); ?>" class="sl-numero"><?= e(format_invoice_number($invoice->id)); ?></a>
            </div>
            <?php if (isset($valor)) { ?>
            <div class="text-right">
                <span class="sl-rotulo"><?= _l('serveloja_valor_a_pagar'); ?></span>
                <span class="sl-valor"><?= e(app_format_money($valor, $invoice->currency_name)); ?></span>
            </div>
            <?php } elseif (isset($tx)) { ?>
            <div class="text-right">
                <span class="sl-rotulo"><?= _l('serveloja_valor_a_pagar'); ?></span>
                <span class="sl-valor"><?= e(app_format_money($tx->valor, $invoice->currency_name)); ?></span>
            </div>
            <?php } ?>
        </div>
