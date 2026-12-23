<?php defined('BASEPATH') or exit('No direct script access allowed');
/**
 * Prévia dos dados do cadastro que vão para a Serveloja junto com a cobrança.
 *
 * @var array  $resumo Serveloja_util::resumo_pagador()
 * @var string $metodo pix, boleto ou cartao
 * @var string $botao_terceiro (opcional, 2.3.3) rótulo do botão "Outra pessoa vai pagar"
 */
$empresa = get_option('invoice_company_name') ?: get_option('companyname');
?>
<div class="sl-pagador">
    <span class="sl-pagador-titulo"><i class="fa-regular fa-user"></i> <?= _l('serveloja_pagador_titulo'); ?></span>
    <dl>
        <?php foreach ($resumo as $chave => $valor) { ?>
        <dt><?= _l('serveloja_pagador_' . $chave); ?></dt>
        <dd><?= e($valor); ?></dd>
        <?php } ?>
    </dl>
    <p class="sl-pagador-nota"><?= e(_l('serveloja_pagador_nota_' . $metodo, $empresa)); ?></p>
    <?php if (!empty($botao_terceiro)) { ?>
    <button type="button" class="sl-terceiro-abrir"><i class="fa-solid fa-user-group"></i> <?= e($botao_terceiro); ?></button>
    <?php } ?>
</div>
