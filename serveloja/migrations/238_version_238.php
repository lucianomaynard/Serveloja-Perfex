<?php

defined('BASEPATH') or exit('No direct script access allowed');

/**
 * 2.3.8 — Primeira versão pública. Sem alteração nas tabelas do Perfex (install.php é idempotente).
 */
class Migration_Version_238 extends App_module_migration
{
    public function up()
    {
        require __DIR__ . '/../install.php';
    }

    public function down()
    {
    }
}
