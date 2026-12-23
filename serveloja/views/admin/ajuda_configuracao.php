<?php defined('BASEPATH') or exit('No direct script access allowed');
// Renderizado dentro do formulário de Configurações: as ações não podem ser <form> aninhados.
$CI   = &get_instance();
$acao = function ($rota, $rotulo, $classe = 'default') {
    echo '<button type="button" class="btn btn-' . $classe . ' btn-sm serveloja-acao" style="margin:0 6px 6px 0" data-url="' . e(admin_url('serveloja/' . $rota)) . '">' . e($rotulo) . '</button>';
};
?>
<div class="alert alert-info" style="margin-top:10px">
    <p><?= _l('serveloja_ajuda_intro'); ?></p>
    <p class="mtop10"><small><?= _l('serveloja_ajuda_chave'); ?></small></p>
    <p class="mtop10"><small><?= _l('serveloja_ajuda_sem_webhook'); ?></small></p>
    <p class="mtop10"><small><?= _l('serveloja_ajuda_cartao'); ?></small></p>
</div>
<div class="mbot10">
    <?php $acao('testar_conexao', _l('serveloja_acao_testar')); ?>
    <a href="<?= admin_url('serveloja/transacoes'); ?>" class="btn btn-default btn-sm" style="margin:0 6px 6px 0"><?= _l('serveloja_transacoes'); ?></a>
</div>
<p class="text-muted small"><?= _l('serveloja_ajuda_salvar_antes'); ?></p>
<script>
document.addEventListener('click', function (e) {
    var botao = e.target.closest ? e.target.closest('.serveloja-acao') : null;
    if (!botao) {
        return;
    }
    var form = document.createElement('form');
    form.method = 'post';
    form.action = botao.dataset.url;
    var token = document.createElement('input');
    token.type = 'hidden';
    token.name = <?= json_encode($CI->security->get_csrf_token_name()); ?>;
    token.value = <?= json_encode($CI->security->get_csrf_hash()); ?>;
    form.appendChild(token);
    document.body.appendChild(form);
    form.submit();
});
</script>
