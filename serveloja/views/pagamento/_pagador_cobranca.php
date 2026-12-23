<?php defined('BASEPATH') or exit('No direct script access allowed');
/**
 * Para quem o Pix ou o boleto foi gerado (dados gravados na transação).
 *
 * @var object $tx
 */
$tipo   = Serveloja_util::tipo_documento($tx->pagador_documento);
$partes = array_filter([
    trim((string) $tx->pagador_nome),
    $tipo !== '' ? _l('serveloja_pagador_' . $tipo) . ' ' . Serveloja_util::documento_exibicao($tx->pagador_documento) : '',
], 'strlen');
if (!$partes) {
    return;
}
?>
<p class="sl-pagador-linha"><i class="fa-regular fa-user"></i> <?= _l('serveloja_gerado_para_' . $tx->metodo); ?> <strong><?= e(implode(' · ', $partes)); ?></strong></p>
