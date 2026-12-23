<?php defined('BASEPATH') or exit('No direct script access allowed');
$sl       = serveloja_institucional();
$empresa  = get_option('invoice_company_name') ?: get_option('companyname');
$telefone = trim((string) get_option('invoice_company_phonenumber'));
$link     = function ($url, $texto) {
    return '<a href="' . e($url) . '" target="_blank" rel="noopener noreferrer">' . e($texto) . '</a>';
};
$whatsapp = 'https://wa.me/55' . preg_replace('/\D/', '', $sl['whatsapp']);
$codigo   = format_invoice_number($invoice->id) . (isset($tx) ? ' · ' . strtoupper($tx->metodo) . '-' . (int) $tx->id : '');
?>
        <p class="text-center sl-voltar"><a href="<?= site_url('invoice/' . $invoice->id . '/' . $invoice->hash); ?>"><i class="fa-solid fa-arrow-left"></i> <?= _l('serveloja_voltar_fatura'); ?></a></p>
    </div>

    <div class="sl-rodape" role="contentinfo">
        <div class="sl-selos">
            <div class="sl-selo"><span class="sl-selo-icone"><i class="fa-solid fa-lock"></i></span><span><?= _l('serveloja_rodape_compra_segura'); ?></span></div>
            <div class="sl-selo"><span class="sl-selo-icone"><i class="fa-solid fa-shield-halved"></i></span><span><?= _l('serveloja_rodape_dados_protegidos'); ?></span></div>
        </div>

        <div class="sl-intermediador">
            <div class="sl-intermediador-texto">
                <a href="<?= e($sl['site']); ?>" target="_blank" rel="noopener noreferrer" class="sl-intermediador-logo">
                    <img src="<?= module_dir_url('serveloja', 'assets/img/serveloja.svg'); ?>" alt="<?= e($sl['nome']); ?>" width="94" height="27">
                </a>
                <p><?= _l('serveloja_rodape_intermediado'); ?> <?= $link($sl['site'], $sl['site_texto']); ?></p>
            </div>
            <div class="sl-certificacoes">
                <span class="sl-certificacao"><i class="fa-solid fa-shield-halved"></i> PCI DSS</span>
                <span class="sl-certificacao"><i class="fa-solid fa-lock"></i> <?= _l('serveloja_rodape_site_seguro'); ?></span>
            </div>
        </div>

        <span class="sl-divisor"></span>

        <div class="sl-legal">
            <p><?= e(_l('serveloja_rodape_dados_cadastro', $empresa)); ?></p>
            <p><?= sprintf(
                e(get_instance()->lang->line('serveloja_rodape_declaracao')),
                e($empresa),
                $link($sl['privacidade'], _l('serveloja_rodape_privacidade')),
                $link($sl['compliance'], _l('serveloja_rodape_compliance'))
            ); ?></p>
        </div>

        <div class="sl-suporte">
            <p>
                <?= e(_l('serveloja_rodape_duvidas_servico', $empresa)); ?>
                <?php if ($telefone !== '') { ?>
                <a href="tel:+55<?= e(preg_replace('/\D/', '', $telefone)); ?>"><?= e($telefone); ?></a>
                <?php } else { ?>
                <?= e(_l('serveloja_rodape_fale_empresa')); ?>
                <?php } ?>
            </p>
            <p>
                <?= _l('serveloja_rodape_nao_consegue'); ?>
                <?= $link($whatsapp, 'WhatsApp ' . $sl['whatsapp']); ?> ·
                <a href="mailto:<?= e($sl['email']); ?>"><?= e($sl['email']); ?></a>
            </p>
            <p class="sl-codigo-rotulo"><?= _l('serveloja_rodape_codigo'); ?></p>
            <span class="sl-codigo"><?= e($codigo); ?></span>
        </div>

        <p class="sl-copyright"><?= e($sl['razao_social']); ?> · CNPJ <?= e($sl['cnpj']); ?><br><?= e($sl['nome']); ?> © <?= date('Y'); ?> — <?= _l('serveloja_rodape_direitos'); ?></p>
    </div>
</div>
<?= payment_gateway_scripts(); ?>
<script src="<?= module_dir_url('serveloja', 'assets/js/pagamento.js') . '?v=' . SERVELOJA_VERSION; ?>"></script>
<?= payment_gateway_footer(); ?>
