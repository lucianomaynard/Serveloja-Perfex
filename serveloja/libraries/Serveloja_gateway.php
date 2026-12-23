<?php

defined('BASEPATH') or exit('No direct script access allowed');

/**
 * Gateway "Serveloja" em Configurações → Gateways de pagamento.
 * "Pagar agora" na fatura leva à página do módulo, onde o cliente escolhe Pix, boleto ou cartão.
 */
class Serveloja_gateway extends App_gateway
{
    public function __construct()
    {
        parent::__construct();

        $this->setId('serveloja');
        $this->setName('Serveloja');

        $this->setSettings([
            [
                'name'      => 'api_key',
                'encrypted' => true,
                'label'     => 'serveloja_config_api_key',
                'type'      => 'input',
            ],
            [
                'name'          => 'sandbox',
                'label'         => 'serveloja_config_sandbox',
                'type'          => 'yes_no',
                'default_value' => 0,
            ],
            [
                'name'          => 'metodo_pix',
                'label'         => 'serveloja_config_metodo_pix',
                'type'          => 'yes_no',
                'default_value' => 1,
            ],
            [
                'name'          => 'pix_validade_horas',
                'label'         => 'serveloja_config_pix_validade',
                'type'          => 'input',
                'default_value' => 24,
            ],
            [
                'name'          => 'metodo_boleto',
                'label'         => 'serveloja_config_metodo_boleto',
                'type'          => 'yes_no',
                'default_value' => 1,
            ],
            [
                'name'          => 'metodo_cartao',
                'label'         => 'serveloja_config_metodo_cartao',
                'type'          => 'yes_no',
                'default_value' => 1,
            ],
            [
                'name'          => 'cartao_max_parcelas',
                'label'         => 'serveloja_config_cartao_parcelas',
                'type'          => 'input',
                'default_value' => 1,
            ],
            [
                'name'          => 'cartao_repassar_juros',
                'label'         => 'serveloja_config_cartao_juros',
                'type'          => 'yes_no',
                'default_value' => 0,
            ],
            [
                'name'          => 'cartao_nome_fatura',
                'label'         => 'serveloja_config_cartao_nome_fatura',
                'type'          => 'input',
                'default_value' => '',
            ],
            [
                'name'          => 'descricao',
                'label'         => 'settings_paymentmethod_description',
                'type'          => 'textarea',
                'default_value' => 'Fatura {invoice_number}',
            ],
            [
                'name'             => 'currencies',
                'label'            => 'settings_paymentmethod_currencies',
                'default_value'    => 'BRL',
                'field_attributes' => ['disabled' => true],
            ],
        ]);
    }

    /**
     * Chamado pelo Perfex quando o cliente clica em "Pagar agora" com este gateway.
     */
    public function process_payment($data)
    {
        $invoice = $data['invoice'];
        $voltar  = site_url('invoice/' . $invoice->id . '/' . $invoice->hash);

        $this->ci->load->library('serveloja/serveloja_service');
        if (!$this->ci->serveloja_service->configurado() || !$this->ci->serveloja_service->metodos_habilitados()) {
            set_alert('warning', _l('serveloja_nao_configurado'));
            redirect($voltar);
        }

        // Valor escolhido (pagamento parcial, quando permitido) fica na sessão; a página confere com o saldo da fatura
        $this->ci->session->set_userdata('serveloja_valor_' . $invoice->id, Serveloja_util::valor($data['amount']));

        redirect(site_url('serveloja/pagamento/index/' . $invoice->id . '/' . $invoice->hash));
    }
}
