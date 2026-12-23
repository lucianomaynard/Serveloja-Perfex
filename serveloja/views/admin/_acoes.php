<?php defined('BASEPATH') or exit('No direct script access allowed');
/** @var object $tx  @var string $voltar 'lista'|'detalhe' */
$botao = function ($acao, $rotulo, $classe, $confirmar = '', array $campos = []) use ($tx, $voltar) {
    echo form_open(admin_url('serveloja/' . $acao . '/' . $tx->id), ['class' => 'sl-acao', 'style' => 'display:inline-block;margin:0 4px 4px 0']);
    echo form_hidden(array_merge(['voltar' => $voltar], $campos));
    echo '<button type="submit" class="btn btn-' . $classe . ' btn-xs"' . ($confirmar !== '' ? ' onclick="return confirm(' . e(json_encode($confirmar)) . ');"' : '') . '>' . e($rotulo) . '</button>';
    echo form_close();
};

if (Serveloja_util::consultavel($tx) || ($tx->metodo === 'pix' && $tx->serveloja_id && $tx->status === Serveloja_util::EXPIRADO)) {
    $botao('atualizar', _l('serveloja_acao_atualizar'), 'default');
}
if ($tx->status === Serveloja_util::PENDENTE && $tx->metodo === 'boleto' && $tx->serveloja_id && staff_can('edit', 'payments')) {
    $botao('cancelar', _l('serveloja_acao_cancelar_boleto'), 'warning', _l('serveloja_confirmar_cancelar'));
}
if ($tx->status === Serveloja_util::PAGO && in_array($tx->metodo, ['pix', 'cartao'], true) && $tx->serveloja_id && is_admin()) {
    $botao('estornar', _l('serveloja_acao_estornar'), 'danger', _l('serveloja_confirmar_estorno', app_format_money($tx->valor_pago ?: $tx->valor, 'BRL')));
}
if ($tx->status === Serveloja_util::INCERTO && is_admin() && $voltar === 'detalhe') { ?>
<div class="alert alert-danger tw-mt-2">
    <p><?= _l('serveloja_incerto_ajuda'); ?></p>
    <?= form_open(admin_url('serveloja/resolver_incerto/' . $tx->id), ['class' => 'form-inline tw-mt-2 tw-mb-2']); ?>
        <?= form_hidden(['voltar' => $voltar, 'aprovado' => '1']); ?>
        <input type="text" name="venda_id" class="form-control input-sm" inputmode="numeric" placeholder="<?= e(_l('serveloja_incerto_venda_id')); ?>" required>
        <button type="submit" class="btn btn-success btn-sm" onclick="return confirm(<?= e(json_encode(_l('serveloja_incerto_confirmar_aprovado'))); ?>);"><?= _l('serveloja_incerto_aprovado'); ?></button>
    <?= form_close(); ?>
    <?php $botao('resolver_incerto', _l('serveloja_incerto_nao_cobrado'), 'default', _l('serveloja_incerto_confirmar_nao_cobrado'), ['aprovado' => '0']); ?>
</div>
<?php }
