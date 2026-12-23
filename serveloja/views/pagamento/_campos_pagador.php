<?php defined('BASEPATH') or exit('No direct script access allowed');
/**
 * Campos do pagador que faltam no cadastro.
 *
 * @var string[] $faltando campos
 * @var string[] $opcionais (opcional) campos pedidos sem obrigar
 * @var string   $prefixo  prefixo dos ids
 * @var bool     $nomear   true = inputs com name (formulário do cartão); false = data-campo (copiado no envio)
 */
$definicoes = [
    'nome'       => ['type' => 'text', 'col' => 12, 'attrs' => 'maxlength="100" autocomplete="name" minlength="3"'],
    'documento'  => ['type' => 'text', 'col' => 12, 'attrs' => 'inputmode="numeric" maxlength="18" autocomplete="off" data-sl-doc'],
    'email'      => ['type' => 'email', 'col' => 12, 'attrs' => 'maxlength="191" autocomplete="email"'],
    'telefone'   => ['type' => 'tel', 'col' => 12, 'attrs' => 'inputmode="tel" maxlength="16" autocomplete="tel"'],
    'cep'        => ['type' => 'text', 'col' => 5, 'attrs' => 'inputmode="numeric" maxlength="9" autocomplete="postal-code"'],
    'logradouro' => ['type' => 'text', 'col' => 12, 'attrs' => 'maxlength="100" autocomplete="address-line1"'],
    'numero'     => ['type' => 'text', 'col' => 4, 'attrs' => 'maxlength="10"'],
    'bairro'     => ['type' => 'text', 'col' => 8, 'attrs' => 'maxlength="60"'],
    'cidade'     => ['type' => 'text', 'col' => 8, 'attrs' => 'maxlength="60" autocomplete="address-level2"'],
    'uf'         => ['type' => 'text', 'col' => 4, 'attrs' => 'maxlength="2" pattern="[A-Za-z]{2}" placeholder="SE" autocomplete="address-level1"'],
];
?>
<div class="row sl-campos">
<?php $opcionais = $opcionais ?? [];
// Na ordem do formulário, com os opcionais no lugar deles
foreach (array_intersect(array_keys($definicoes), array_merge($faltando, $opcionais)) as $campo) {
    $def = $definicoes[$campo];
    $opcional = in_array($campo, $opcionais, true);
    $id  = 'sl-' . $prefixo . '-' . $campo; ?>
    <div class="col-xs-<?= $def['col'] === 12 ? 12 : ($def['col'] <= 5 ? 5 : 7); ?> col-sm-<?= $def['col']; ?>">
        <div class="form-group">
            <label class="control-label" for="<?= $id; ?>"><?= _l('serveloja_campo_' . $campo); ?></label>
            <input type="<?= $def['type']; ?>" class="form-control" id="<?= $id; ?>" <?= $nomear ? 'name="' . $campo . '"' : 'data-campo="' . $campo . '"'; ?> <?= $def['attrs']; ?><?= $opcional ? ' placeholder="' . e(_l('serveloja_campo_opcional')) . '"' : ' required'; ?>>
            <?php if ($campo === 'documento') { ?><small class="sl-doc-status" aria-live="polite" data-cpf="<?= e(_l('serveloja_doc_cpf_ok')); ?>" data-cnpj="<?= e(_l('serveloja_doc_cnpj_ok')); ?>" data-invalido="<?= e(_l('serveloja_doc_invalido')); ?>"></small><?php } ?>
        </div>
    </div>
<?php } ?>
</div>
