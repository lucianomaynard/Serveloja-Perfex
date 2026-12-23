<?php defined('BASEPATH') or exit('No direct script access allowed');
$selecionado = get_instance()->input->get('metodo');
$selecionado = in_array($selecionado, $metodos, true) ? $selecionado : $metodos[0];
$icones      = ['pix' => 'fa-brands fa-pix', 'boleto' => 'fa-solid fa-barcode', 'cartao' => 'fa-regular fa-credit-card'];
$rotulos     = ['pix' => _l('serveloja_metodo_pix'), 'boleto' => _l('serveloja_metodo_boleto'), 'cartao' => _l('serveloja_metodo_cartao')];
$descricoes  = ['pix' => _l('serveloja_metodo_pix_desc'), 'boleto' => _l('serveloja_metodo_boleto_desc'), 'cartao' => _l('serveloja_metodo_cartao_desc')];
?>
<?php if ($abertas) { ?>
<div class="sl-abertas">
    <strong><?= _l('serveloja_cobrancas_abertas'); ?></strong>
    <?php foreach ($abertas as $aberta) { ?>
    <a class="sl-aberta" href="<?= site_url('serveloja/pagamento/ver/' . $invoice->id . '/' . $invoice->hash . '/' . $aberta->id); ?>">
        <i class="<?= $icones[$aberta->metodo]; ?>"></i>
        <?= e($rotulos[$aberta->metodo]); ?> — <?= e(app_format_money($aberta->valor, $invoice->currency_name)); ?>
        <?php if ($aberta->metodo === 'boleto') { ?><small><?= _l('serveloja_vence_em'); ?> <?= e(_d($aberta->vencimento)); ?></small><?php } ?>
        <span class="pull-right"><?= _l('serveloja_continuar'); ?> &rsaquo;</span>
    </a>
    <?php } ?>
</div>
<?php } ?>

<?= form_open(site_url('serveloja/pagamento/gerar/' . $invoice->id . '/' . $invoice->hash), ['id' => 'sl-form']); ?>
<div class="sl-metodos">
    <?php foreach ($metodos as $metodo) { ?>
    <label class="sl-metodo<?= $metodo === $selecionado ? ' ativo' : ''; ?>">
        <input type="radio" name="metodo" value="<?= $metodo; ?>" <?= $metodo === $selecionado ? 'checked' : ''; ?>>
        <i class="<?= $icones[$metodo]; ?>"></i>
        <span><strong><?= e($rotulos[$metodo]); ?></strong><small><?= e($descricoes[$metodo]); ?></small></span>
    </label>
    <?php } ?>
</div>

<?php foreach ($metodos as $metodo) {
    $resumo   = Serveloja_util::resumo_pagador($pagador, Serveloja_service::CAMPOS_OBRIGATORIOS[$metodo]);
    // Cartão: o que falta (e "o cartão é de outra pessoa") fica na página do cartão
    $faltando = $metodo === 'cartao' ? [] : $pagador['faltando'][$metodo];
    $opcionais = $metodo === 'cartao' ? [] : ($pagador['opcionais'][$metodo] ?? []);
    $terceiro = $metodo !== 'cartao'; // 2.3.3 — "Outra pessoa vai pagar"
    if (!$resumo && !$faltando && !$terceiro) {
        continue;
    } ?>
<div class="sl-dados" data-metodo="<?= $metodo; ?>" data-quem-ativo="titular"<?= $metodo === $selecionado ? '' : ' hidden'; ?>>
    <div class="sl-quem" data-quem="titular">
        <?php if ($resumo) {
            $this->load->view('serveloja/pagamento/_resumo_pagador', ['resumo' => $resumo, 'metodo' => $metodo, 'botao_terceiro' => $terceiro ? _l('serveloja_terceiro_abrir') : '']);
        } ?>
        <?php if ($faltando || $opcionais) { ?>
        <p class="sl-dados-ajuda"><?= _l('serveloja_dados_ajuda_' . $metodo); ?></p>
        <?php $this->load->view('serveloja/pagamento/_campos_pagador', ['faltando' => $faltando, 'opcionais' => $opcionais, 'prefixo' => $metodo, 'nomear' => false]); ?>
        <?php } ?>
        <?php if ($terceiro && !$resumo) { ?>
        <button type="button" class="sl-terceiro-abrir sl-terceiro-abrir--solto"><i class="fa-solid fa-user-group"></i> <?= e(_l('serveloja_terceiro_abrir')); ?></button>
        <?php } ?>
    </div>
    <?php if ($terceiro) { ?>
    <div class="sl-quem" data-quem="terceiro" hidden>
        <?php $this->load->view('serveloja/pagamento/_terceiro_pagador', ['metodo' => $metodo, 'nome_titular' => (string) $pagador['nome'], 'nomear' => false]); ?>
    </div>
    <?php } ?>
</div>
<?php } ?>
<?php foreach (Pagamento::CAMPOS_PAGADOR as $campo) { ?>
<input type="hidden" name="<?= $campo; ?>" value="">
<?php } ?>
<input type="hidden" name="terceiro" value="">

<button type="submit" class="btn btn-primary btn-lg btn-block sl-botao" data-loading-text="<?= e(_l('serveloja_gerando')); ?>">
    <?= _l('serveloja_continuar_pagamento'); ?>
</button>
<?= form_close(); ?>
