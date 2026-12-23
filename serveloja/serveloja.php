<?php

defined('BASEPATH') or exit('No direct script access allowed');

/*
Module Name: Serveloja
Description: Gateway de pagamentos Serveloja: Pix com QR Code, boleto (carnê) e cartão de crédito com parcelamento, com baixa automática nas faturas, conciliação pelo cron e estorno.
Author: Serveloja
Author URI: https://serveloja.com.br/
Version: 2.3.8
Requires at least: 2.3.4
*/

define('SERVELOJA_MODULE_NAME', 'serveloja');
define('SERVELOJA_VERSION', '2.3.8');

require_once __DIR__ . '/libraries/Serveloja_util.php';
require_once __DIR__ . '/libraries/Serveloja_api.php';

register_language_files(SERVELOJA_MODULE_NAME, [SERVELOJA_MODULE_NAME]);
register_payment_gateway('serveloja_gateway', SERVELOJA_MODULE_NAME);

register_activation_hook(SERVELOJA_MODULE_NAME, 'serveloja_ativacao');

function serveloja_ativacao()
{
    require_once __DIR__ . '/install.php';
}

// Conciliação das cobranças abertas (sem webhook: Pix e boletos são confirmados por consulta à API)
hooks()->add_action('after_cron_run', 'serveloja_cron');

function serveloja_cron()
{
    $CI = &get_instance();
    if (!$CI->db->table_exists(db_prefix() . 'serveloja_transacoes')) {
        return;
    }
    $CI->load->library('serveloja/serveloja_service');
    $CI->serveloja_service->conciliar_pendentes();
}

// Menu: Vendas → Transações Serveloja
hooks()->add_action('admin_init', 'serveloja_menu');

function serveloja_menu()
{
    if (staff_can('view', 'payments')) {
        get_instance()->app_menu->add_sidebar_children_item('sales', [
            'slug'     => 'serveloja-transacoes',
            'name'     => _l('serveloja_transacoes'),
            'href'     => admin_url('serveloja/transacoes'),
            'position' => 32,
        ]);
    }
}

// Configurações do gateway: explicação e atalhos (testar conexão / transações)
hooks()->add_action('before_render_payment_gateway_settings', 'serveloja_ajuda_configuracao');

function serveloja_ajuda_configuracao($gateway)
{
    if (($gateway['id'] ?? '') !== 'serveloja' || !is_admin()) {
        return;
    }
    get_instance()->load->view('serveloja/admin/ajuda_configuracao');
}

// Fatura no admin: transações Serveloja da fatura
hooks()->add_action('after_invoice_view_as_client_link', 'serveloja_link_fatura_admin');

function serveloja_link_fatura_admin($invoice)
{
    if (!is_object($invoice) || !staff_can('view', 'payments')) {
        return;
    }
    $CI = &get_instance();
    if (!$CI->db->table_exists(db_prefix() . 'serveloja_transacoes')) {
        return;
    }
    $total = $CI->db->where('invoice_id', (int) $invoice->id)->count_all_results(db_prefix() . 'serveloja_transacoes');
    if ($total > 0) {
        // Dentro do menu "Mais" da fatura
        echo '<a href="' . admin_url('serveloja/transacoes?invoice_id=' . (int) $invoice->id) . '">'
            . e(_l('serveloja_transacoes')) . ' (' . $total . ')</a>';
    }
}

/* ---------------------------------------------------------------------------
 * Fatura do cliente: "Pagar agora" leva direto à página de pagamento
 * ------------------------------------------------------------------------- */

/**
 * Página de pagamento da Serveloja para a fatura, quando ela é o único meio online permitido
 * ('' quando não se aplica: outros gateways online, valor editável pelo cliente, fatura paga ou cancelada).
 */
function serveloja_url_pagamento($invoice)
{
    if (!is_object($invoice) || empty($invoice->id) || empty($invoice->hash) || $invoice->total <= 0
        || in_array((int) $invoice->status, [Invoices_model::STATUS_PAID, Invoices_model::STATUS_CANCELLED], true)
        || get_option('paymentmethod_serveloja_active') != '1' || get_option('allow_payment_amount_to_be_modified') == 1
        || !is_payment_mode_allowed_for_invoice('serveloja', $invoice->id)) {
        return '';
    }

    $CI = &get_instance();
    $CI->load->model('payment_modes_model');
    foreach ($CI->payment_modes_model->get_payment_gateways() as $modo) {
        if ($modo['id'] !== 'serveloja' && is_payment_mode_allowed_for_invoice($modo['id'], $invoice->id)) {
            return '';
        }
    }

    return site_url('serveloja/pagamento/index/' . $invoice->id . '/' . $invoice->hash);
}

/** Métodos habilitados no gateway, na ordem da página de pagamento: [metodo => rótulo] */
function serveloja_metodos_disponiveis()
{
    $rotulos = ['pix' => 'Pix', 'boleto' => 'Boleto', 'cartao' => 'Cartão de crédito'];
    $metodos = [];
    foreach (Serveloja_util::METODOS as $metodo) {
        if (get_option('paymentmethod_serveloja_metodo_' . $metodo) === '1') {
            $metodos[$metodo] = $rotulos[$metodo] ?? $metodo;
        }
    }

    return $metodos;
}

/** Fatura aberta pelo link público (rota invoice/{id}/{hash}), ou null */
function serveloja_fatura_publica()
{
    $CI = &get_instance();
    if (strtolower((string) $CI->router->fetch_class()) !== 'invoice') {
        return null;
    }
    $CI->load->model('invoices_model');
    $invoice = $CI->invoices_model->get((int) $CI->uri->rsegment(3));

    return $invoice && hash_equals((string) $invoice->hash, (string) $CI->uri->rsegment(4)) ? $invoice : null;
}

hooks()->add_action('app_customers_footer', 'serveloja_fatura_pagar_direto', 5);

function serveloja_fatura_pagar_direto()
{
    $invoice = serveloja_fatura_publica();
    $url     = $invoice ? serveloja_url_pagamento($invoice) : '';
    if ($url === '') {
        return;
    } ?>
<script>
window.servelojaPagarUrl = <?= json_encode($url, JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_SLASHES); ?>;
$(function () {
    // Roda depois do script da fatura: o botão do topo deixa de rolar até o formulário e vai direto ao pagamento
    var url = window.servelojaPagarUrl;
    $('body').addClass('serveloja-pagar-direto');
    $('.invoice-html-pay-now-top').off('click').attr('href', url).removeClass('hide sticky-hidden');
    var $botao = $('#pay_now');
    if ($botao.length) {
        $botao.replaceWith($('<a id="pay_now" class="btn btn-success"></a>').attr('href', url).text($botao.val()));
    }
});
</script>
<?php
}

/* ---------------------------------------------------------------------------
 * Dados para outras telas (fatura paga, comprovante)
 * ------------------------------------------------------------------------- */

/**
 * Detalhes de um pagamento registrado pela Serveloja: método, cartão (bandeira, final, parcelas) e número da cobrança.
 *
 * @return array|null metodo (pix|boleto|cartao), rotulo, detalhe, referencia
 */
function serveloja_detalhes_pagamento($payment_id)
{
    $CI = &get_instance();
    if (!$CI->db->table_exists(db_prefix() . 'serveloja_transacoes')) {
        return null;
    }
    $tx = $CI->db->where('payment_record_id', (int) $payment_id)->order_by('id', 'desc')->get(db_prefix() . 'serveloja_transacoes')->row();
    if (!$tx) {
        return null;
    }

    $rotulos = ['pix' => 'Pix', 'boleto' => 'Boleto', 'cartao' => 'Cartão de crédito'];
    $detalhe = '';
    if ($tx->metodo === 'cartao') {
        $detalhe = trim(ucfirst(strtolower((string) $tx->cartao_bandeira)) . ($tx->cartao_final ? ' final ' . $tx->cartao_final : ''))
            . ((int) $tx->parcelas > 1 ? ' · ' . (int) $tx->parcelas . 'x' : ' · à vista');
    }

    return [
        'metodo'     => $tx->metodo,
        'rotulo'     => $rotulos[$tx->metodo] ?? $tx->metodo,
        'detalhe'    => trim($detalhe, ' ·'),
        'referencia' => $tx->serveloja_id ? 'Serveloja nº ' . $tx->serveloja_id : '',
        'pago_em'    => $tx->pago_em,
    ];
}

/**
 * Dados institucionais da Serveloja usados no rodapé da página de pagamento e no comprovante.
 */
function serveloja_institucional()
{
    return hooks()->apply_filters('serveloja_institucional', [
        'nome'          => 'Serveloja',
        'razao_social'  => 'Serveloja Tecnologia e Soluções LTDA',
        'cnpj'          => '10.773.370/0001-15',
        'site'          => 'https://serveloja.com.br/',
        'site_texto'    => 'serveloja.com.br',
        'privacidade'   => 'https://serveloja.com.br/pt_br/politica-de-privacidade/',
        'compliance'    => 'https://serveloja.com.br/pt_br/compliance/',
        'telefone'      => '(79) 3028-9104',
        'whatsapp'      => '(79) 99640-6766',
        'email'         => 'atendimento@serveloja.com.br',
    ]);
}
