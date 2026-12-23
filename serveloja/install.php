<?php

defined('BASEPATH') or exit('No direct script access allowed');

/*
 * Instalação/atualização idempotente (também chamada pelas migrações).
 * O módulo antigo (1.0.x) alterava a tabela de faturas; esta versão não altera tabelas do Perfex.
 */
$CI      = &get_instance();
$prefixo = db_prefix();
$charset = $CI->db->char_set;
$collate = $CI->db->dbcollat;

$CI->db->query('CREATE TABLE IF NOT EXISTS `' . $prefixo . 'serveloja_transacoes` (
    `id` int(11) NOT NULL AUTO_INCREMENT,
    `invoice_id` int(11) NOT NULL,
    `metodo` varchar(10) NOT NULL,
    `serveloja_id` varchar(40) NULL DEFAULT NULL,
    `venda_id` varchar(40) NULL DEFAULT NULL,
    `txid` varchar(64) NULL DEFAULT NULL,
    `valor` decimal(15,2) NOT NULL,
    `valor_pago` decimal(15,2) NULL DEFAULT NULL,
    `status` varchar(20) NOT NULL DEFAULT \'pendente\',
    `status_api` varchar(40) NULL DEFAULT NULL,
    `codigo_pix` text NULL,
    `qrcode` mediumtext NULL,
    `linha_digitavel` varchar(80) NULL DEFAULT NULL,
    `url_pagamento` varchar(500) NULL DEFAULT NULL,
    `vencimento` date NULL DEFAULT NULL,
    `expira_em` datetime NULL DEFAULT NULL,
    `parcelas` tinyint(3) NULL DEFAULT NULL,
    `cartao_bandeira` varchar(20) NULL DEFAULT NULL,
    `cartao_final` varchar(4) NULL DEFAULT NULL,
    `pagador_nome` varchar(191) NULL DEFAULT NULL,
    `pagador_documento` varchar(14) NULL DEFAULT NULL,
    `pagador_email` varchar(191) NULL DEFAULT NULL,
    `payment_record_id` int(11) NULL DEFAULT NULL,
    `idempotencia` varchar(64) NOT NULL,
    `erro` text NULL,
    `staff_id` int(11) NULL DEFAULT NULL,
    `pago_em` datetime NULL DEFAULT NULL,
    `estornado_em` datetime NULL DEFAULT NULL,
    `estornado_por` int(11) NULL DEFAULT NULL,
    `consultado_em` datetime NULL DEFAULT NULL,
    `created_at` datetime NOT NULL,
    `updated_at` datetime NOT NULL,
    PRIMARY KEY (`id`),
    UNIQUE KEY `idempotencia` (`idempotencia`),
    KEY `invoice_id` (`invoice_id`),
    KEY `status` (`status`),
    KEY `metodo_serveloja` (`metodo`, `serveloja_id`)
) ENGINE=InnoDB DEFAULT CHARSET=' . $charset . ' COLLATE=' . $collate . ';');

// 2.1.0: dados do cartão exibidos no admin (nunca o número completo)
foreach ([
    'parcelas'        => 'tinyint(3) NULL DEFAULT NULL AFTER `expira_em`',
    'cartao_bandeira' => 'varchar(20) NULL DEFAULT NULL AFTER `parcelas`',
    'cartao_final'    => 'varchar(4) NULL DEFAULT NULL AFTER `cartao_bandeira`',
    // 2.3.3: outra pessoa pagou ("Outra pessoa vai pagar"), não o cliente da fatura
    'pagador_terceiro' => 'tinyint(1) NOT NULL DEFAULT 0 AFTER `pagador_email`',
] as $coluna => $definicao) {
    if (!$CI->db->field_exists($coluna, $prefixo . 'serveloja_transacoes')) {
        $CI->db->query('ALTER TABLE `' . $prefixo . 'serveloja_transacoes` ADD `' . $coluna . '` ' . $definicao);
    }
}

$CI->db->query('CREATE TABLE IF NOT EXISTS `' . $prefixo . 'serveloja_eventos` (
    `id` int(11) NOT NULL AUTO_INCREMENT,
    `transacao_id` int(11) NULL DEFAULT NULL,
    `origem` varchar(20) NOT NULL,
    `descricao` varchar(255) NOT NULL,
    `dados` mediumtext NULL,
    `ip` varchar(45) NULL DEFAULT NULL,
    `staff_id` int(11) NULL DEFAULT NULL,
    `created_at` datetime NOT NULL,
    PRIMARY KEY (`id`),
    KEY `transacao_id` (`transacao_id`),
    KEY `created_at` (`created_at`),
    KEY `ip_created` (`ip`, `created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=' . $charset . ' COLLATE=' . $collate . ';');

if (!$CI->db->query("SHOW INDEX FROM `" . $prefixo . "serveloja_eventos` WHERE Key_name = 'ip_created'")->num_rows()) {
    $CI->db->query('ALTER TABLE `' . $prefixo . 'serveloja_eventos` ADD KEY `ip_created` (`ip`, `created_at`)');
}

// 2.1.0: API de estabelecimentos (sem ID de estabelecimento, URL da API, link de pagamento ou webhook)
foreach (['estabelecimento_id', 'api_base_url', 'cartao_url_checkout', 'cartao_3ds', 'cartao_validade_dias', 'boleto_incluir_pix', 'boleto_dias_apos_vencimento'] as $antiga) {
    delete_option('paymentmethod_serveloja_' . $antiga);
}
delete_option('serveloja_webhook_token');

// Opções novas quando o gateway já tinha sido inicializado pelo Perfex (ele só cria as opções na primeira vez)
foreach (['sandbox' => 0, 'cartao_repassar_juros' => 0, 'cartao_nome_fatura' => ''] as $opcao => $padrao) {
    add_option('paymentmethod_serveloja_' . $opcao, $padrao, 0);
}
