<?php defined('BASEPATH') or exit('No direct script access allowed');
$aberta = $tx->status === Serveloja_util::PENDENTE && (!$tx->expira_em || strtotime($tx->expira_em) > time());
?>
<div class="sl-cobranca" data-status-url="<?= site_url('serveloja/pagamento/status/' . $invoice->id . '/' . $invoice->hash . '/' . $tx->id); ?>" data-aberta="<?= $aberta ? '1' : '0'; ?>">
<?php if ($aberta) { ?>
    <h4 class="sl-titulo"><i class="fa-brands fa-pix"></i> <?= _l('serveloja_pix_titulo'); ?></h4>
    <?php $this->load->view('serveloja/pagamento/_pagador_cobranca', ['tx' => $tx]); ?>
    <ol class="sl-passos">
        <li><?= _l('serveloja_pix_passo1'); ?></li>
        <li><?= _l('serveloja_pix_passo2'); ?></li>
        <li><?= _l('serveloja_pix_passo3'); ?></li>
    </ol>
    <?php if ($tx->qrcode) { ?>
    <div class="sl-qrcode"><img src="data:image/png;base64,<?= e(preg_replace('/^data:image\/\w+;base64,/', '', $tx->qrcode)); ?>" alt="QR Code Pix" width="220" height="220"></div>
    <?php } ?>
    <?php if ($tx->codigo_pix) { ?>
    <label class="sl-rotulo" for="sl-copia"><?= _l('serveloja_pix_copia_cola'); ?></label>
    <div class="input-group">
        <input type="text" class="form-control" id="sl-copia" value="<?= e($tx->codigo_pix); ?>" readonly>
        <span class="input-group-btn"><button class="btn btn-default sl-copiar" type="button" data-alvo="#sl-copia" data-copiado="<?= e(_l('serveloja_copiado')); ?>"><i class="fa-regular fa-copy"></i> <?= _l('serveloja_copiar'); ?></button></span>
    </div>
    <?php } ?>
    <?php if ($tx->expira_em) { ?>
    <p class="sl-validade"><?= _l('serveloja_pix_valido_ate'); ?> <strong><?= e(_dt($tx->expira_em)); ?></strong></p>
    <?php } ?>
    <div class="sl-aguardando"><span class="sl-pulso"></span> <?= _l('serveloja_aguardando_pagamento'); ?></div>
    <div class="sl-confirmado" hidden><i class="fa-solid fa-circle-check"></i> <?= _l('serveloja_pagamento_confirmado'); ?></div>
<?php } else { ?>
    <div class="alert alert-warning"><?= _l('serveloja_cobranca_encerrada'); ?></div>
    <a class="btn btn-primary btn-block" href="<?= site_url('serveloja/pagamento/index/' . $invoice->id . '/' . $invoice->hash . '?metodo=pix'); ?>"><?= _l('serveloja_gerar_novo'); ?></a>
<?php } ?>
</div>
