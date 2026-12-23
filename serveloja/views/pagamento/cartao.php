<?php defined('BASEPATH') or exit('No direct script access allowed'); ?>
<?php if ($incerto) { ?>
<div class="alert alert-warning"><?= _l('serveloja_cartao_incerto_bloqueio'); ?></div>
<a class="btn btn-default btn-block" href="<?= site_url('serveloja/pagamento/index/' . $invoice->id . '/' . $invoice->hash); ?>"><?= _l('serveloja_outro_metodo'); ?></a>
<?php return; } ?>

<h4 class="sl-titulo"><i class="fa-regular fa-credit-card"></i> <?= _l('serveloja_metodo_cartao'); ?></h4>

<?= form_open(site_url('serveloja/pagamento/cartao/' . $invoice->id . '/' . $invoice->hash), [
    'id'           => 'sl-cartao',
    'autocomplete' => 'on',
    'data-parcelas-url' => site_url('serveloja/pagamento/parcelas/' . $invoice->id . '/' . $invoice->hash),
]); ?>
<div class="form-group">
    <label class="control-label" for="sl-cartao-numero"><?= _l('serveloja_cartao_numero'); ?></label>
    <div class="sl-com-icone">
        <input type="text" class="form-control sl-mono" id="sl-cartao-numero" name="cartao_numero" inputmode="numeric" autocomplete="cc-number" maxlength="23" placeholder="0000 0000 0000 0000" required>
        <span class="sl-bandeira" aria-live="polite"></span>
    </div>
</div>
<div class="form-group">
    <label class="control-label" for="sl-cartao-titular"><?= _l('serveloja_cartao_titular'); ?></label>
    <input type="text" class="form-control" id="sl-cartao-titular" name="cartao_titular" autocomplete="cc-name" maxlength="50" required>
</div>
<div class="row">
    <div class="col-xs-6">
        <div class="form-group">
            <label class="control-label" for="sl-cartao-validade"><?= _l('serveloja_cartao_validade'); ?></label>
            <input type="text" class="form-control sl-mono" id="sl-cartao-validade" name="cartao_validade" inputmode="numeric" autocomplete="cc-exp" maxlength="7" placeholder="MM/AAAA" required>
        </div>
    </div>
    <div class="col-xs-6">
        <div class="form-group">
            <label class="control-label" for="sl-cartao-cvv"><?= _l('serveloja_cartao_cvv'); ?></label>
            <input type="password" class="form-control sl-mono" id="sl-cartao-cvv" name="cartao_cvv" inputmode="numeric" autocomplete="cc-csc" maxlength="4" required>
        </div>
    </div>
</div>
<div class="form-group">
    <label class="control-label" for="sl-cartao-parcelas"><?= _l('serveloja_cartao_parcelas'); ?></label>
    <select class="form-control" id="sl-cartao-parcelas" name="cartao_parcelas"<?= $parcelas <= 1 ? ' disabled' : ''; ?>>
        <option value="1">1x de <?= e(app_format_money($valor, 'BRL')); ?></option>
    </select>
    <?php if ($parcelas <= 1) { ?><input type="hidden" name="cartao_parcelas" value="1"><?php } ?>
</div>

<?php $resumo = Serveloja_util::resumo_pagador($pagador, Serveloja_service::CAMPOS_OBRIGATORIOS['cartao']); ?>
<div class="sl-dados" data-quem-ativo="titular">
    <div class="sl-quem" data-quem="titular">
        <?php if ($resumo) {
            $this->load->view('serveloja/pagamento/_resumo_pagador', ['resumo' => $resumo, 'metodo' => 'cartao', 'botao_terceiro' => _l('serveloja_terceiro_abrir_cartao')]);
        } ?>
        <?php if ($pagador['faltando']['cartao']) { ?>
        <p class="sl-dados-ajuda"><?= _l('serveloja_dados_ajuda_cartao'); ?></p>
        <?php $this->load->view('serveloja/pagamento/_campos_pagador', ['faltando' => $pagador['faltando']['cartao'], 'prefixo' => 'cartao', 'nomear' => true]); ?>
        <?php } ?>
        <?php if (!$resumo) { ?>
        <button type="button" class="sl-terceiro-abrir sl-terceiro-abrir--solto"><i class="fa-solid fa-user-group"></i> <?= e(_l('serveloja_terceiro_abrir_cartao')); ?></button>
        <?php } ?>
    </div>
    <?php // 2.3.3 — o cartão é de outra pessoa: CPF, e-mail e telefone do titular (o nome é o do cartão) ?>
    <div class="sl-quem" data-quem="terceiro" hidden>
        <?php $this->load->view('serveloja/pagamento/_terceiro_pagador', ['metodo' => 'cartao', 'nome_titular' => (string) $pagador['nome'], 'nomear' => true]); ?>
    </div>
    <input type="hidden" name="terceiro" value="">
</div>

<button type="submit" class="btn btn-primary btn-lg btn-block sl-botao" data-loading-text="<?= e(_l('serveloja_processando')); ?>">
    <i class="fa-solid fa-lock"></i> <?= _l('serveloja_pagar_valor', app_format_money($valor, 'BRL')); ?>
</button>
<?= form_close(); ?>
<p class="sl-nota text-center"><?= _l('serveloja_cartao_seguranca'); ?></p>
<p class="text-center"><a href="<?= site_url('serveloja/pagamento/index/' . $invoice->id . '/' . $invoice->hash); ?>"><?= _l('serveloja_outro_metodo'); ?></a></p>
