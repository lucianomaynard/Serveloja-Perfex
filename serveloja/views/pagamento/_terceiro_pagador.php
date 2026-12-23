<?php defined('BASEPATH') or exit('No direct script access allowed');
/**
 * 2.3.3 — "Outra pessoa vai pagar": os dados de quem paga, só para esta cobrança. O cadastro do
 * cliente não muda (Serveloja_service::pagador() com $terceiro).
 *
 * @var string $metodo       pix, boleto ou cartao
 * @var string $nome_titular nome do cliente da fatura (para o "Voltar para …")
 * @var bool   $nomear       true = inputs com name (cartão); false = data-campo (copiado no envio)
 */
$quem = '<span class="sl-terceiro-nome">' . e(_l('serveloja_terceiro_quem')) . '</span>';
?>
<div class="sl-pagador sl-pagador--terceiro">
    <span class="sl-pagador-titulo"><i class="fa-regular fa-user"></i> <?= _l($metodo === 'cartao' ? 'serveloja_terceiro_titulo_cartao' : 'serveloja_terceiro_titulo'); ?></span>
    <?php $this->load->view('serveloja/pagamento/_campos_pagador', ['faltando' => Serveloja_service::CAMPOS_TERCEIRO[$metodo], 'prefixo' => $metodo . '-t', 'nomear' => $nomear]); ?>
    <p class="sl-pagador-nota">
        <?php if ($metodo === 'cartao') { ?>
            <?= e(_l('serveloja_terceiro_nota_cartao')); ?>
        <?php } else { ?>
            <?= sprintf(e(get_instance()->lang->line('serveloja_terceiro_nota_' . $metodo)), $quem); ?>
        <?php } ?>
        <?php if ($nome_titular !== '') { ?><?= e(_l('serveloja_terceiro_cadastro', $nome_titular)); ?><?php } ?>
    </p>
    <button type="button" class="sl-terceiro-voltar"><i class="fa-solid fa-arrow-left"></i> <?= e($nome_titular !== '' ? _l('serveloja_terceiro_voltar', $nome_titular) : _l('serveloja_terceiro_voltar_cadastro')); ?></button>
</div>
