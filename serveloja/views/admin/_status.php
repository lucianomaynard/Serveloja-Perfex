<?php defined('BASEPATH') or exit('No direct script access allowed');
$classes = [
    'pendente' => 'warning', 'pago' => 'success', 'expirado' => 'default', 'cancelado' => 'default', 'recusado' => 'danger',
    'estorno_solicitado' => 'info', 'estornado' => 'info', 'incerto' => 'danger', 'erro' => 'danger',
];
?>
<span class="label label-<?= $classes[$status] ?? 'default'; ?>"><?= e(_l('serveloja_status_' . $status)); ?></span>
