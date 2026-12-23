<?php defined('BASEPATH') or exit('No direct script access allowed');
$aberto = $tx->status === Serveloja_util::PENDENTE;
?>
<div class="sl-cobranca" data-status-url="<?= site_url('serveloja/pagamento/status/' . $invoice->id . '/' . $invoice->hash . '/' . $tx->id); ?>" data-aberta="<?= $aberto ? '1' : '0'; ?>" data-intervalo="60000">
<?php if ($aberto) { ?>
    <h4 class="sl-titulo"><i class="fa-solid fa-barcode"></i> <?= _l('serveloja_boleto_titulo'); ?></h4>
    <?php $this->load->view('serveloja/pagamento/_pagador_cobranca', ['tx' => $tx]); ?>
    <p class="sl-validade"><?= _l('serveloja_vence_em'); ?> <strong><?= e(_d($tx->vencimento)); ?></strong></p>

    <?php if ($tx->url_pagamento) { ?>
    <a class="btn btn-primary btn-block mtop15" target="_blank" rel="noopener" href="<?= e($tx->url_pagamento); ?>">
        <i class="fa-regular fa-file-pdf"></i> <?= _l('serveloja_boleto_abrir'); ?>
    </a>
    <?php } ?>

    <?php if ($tx->linha_digitavel) { ?>
    <label class="sl-rotulo mtop15" for="sl-linha"><?= _l('serveloja_boleto_linha'); ?></label>
    <div class="input-group">
        <input type="text" class="form-control sl-mono" id="sl-linha" value="<?= e($tx->linha_digitavel); ?>" readonly>
        <span class="input-group-btn"><button class="btn btn-default sl-copiar" type="button" data-alvo="#sl-linha" data-copiado="<?= e(_l('serveloja_copiado')); ?>"><i class="fa-regular fa-copy"></i> <?= _l('serveloja_copiar'); ?></button></span>
    </div>
    <?php } ?>

    <?php if ($tx->codigo_pix) { ?>
    <label class="sl-rotulo mtop15" for="sl-copia"><?= _l('serveloja_boleto_ou_pix'); ?></label>
    <div class="input-group">
        <input type="text" class="form-control" id="sl-copia" value="<?= e($tx->codigo_pix); ?>" readonly>
        <span class="input-group-btn"><button class="btn btn-default sl-copiar" type="button" data-alvo="#sl-copia" data-copiado="<?= e(_l('serveloja_copiado')); ?>"><i class="fa-regular fa-copy"></i> <?= _l('serveloja_copiar'); ?></button></span>
    </div>
    <?php } ?>

    <?php if (!$tx->url_pagamento && !$tx->linha_digitavel) { ?>
    <div class="alert alert-info mtop15"><?= _l('serveloja_boleto_por_email'); ?></div>
    <?php } ?>
    <p class="sl-nota"><?= _l('serveloja_boleto_compensacao'); ?></p>
    <div class="sl-confirmado" hidden><i class="fa-solid fa-circle-check"></i> <?= _l('serveloja_pagamento_confirmado'); ?></div>
<?php } else { ?>
    <div class="alert alert-warning"><?= _l('serveloja_cobranca_encerrada'); ?></div>
    <a class="btn btn-primary btn-block" href="<?= site_url('serveloja/pagamento/index/' . $invoice->id . '/' . $invoice->hash . '?metodo=boleto'); ?>"><?= _l('serveloja_gerar_novo'); ?></a>
<?php } ?>
</div>
