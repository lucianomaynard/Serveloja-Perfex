<?php

defined('BASEPATH') or exit('No direct script access allowed');

// _l() aplica sprintf: use %s para valores e %% para o símbolo de porcentagem. Evite aspas duplas.

$lang['serveloja_transacoes'] = 'Transações Serveloja';
$lang['serveloja_transacao']  = 'Transação Serveloja';
$lang['serveloja_configuracoes'] = 'Configurar gateway';

// Configurações do gateway
$lang['serveloja_config_api_key']            = 'Chave de integração do estabelecimento';
$lang['serveloja_config_sandbox']            = 'Ambiente de testes da Serveloja (sandbox)';
$lang['serveloja_config_metodo_pix']         = 'Aceitar Pix';
$lang['serveloja_config_pix_validade']       = 'Validade do Pix (horas, até 24)';
$lang['serveloja_config_metodo_boleto']      = 'Aceitar boleto';
$lang['serveloja_config_metodo_cartao']      = 'Aceitar cartão de crédito';
$lang['serveloja_config_cartao_parcelas']    = 'Máximo de parcelas no cartão (1 a 12)';
$lang['serveloja_config_cartao_juros']       = 'Repassar ao cliente as taxas do parcelamento';
$lang['serveloja_config_cartao_nome_fatura'] = 'Nome na fatura do cartão (7 a 13 letras e números)';

$lang['serveloja_ajuda_intro']        = 'Os clientes escolhem Pix, boleto ou cartão ao clicar em Pagar agora na fatura. O pagamento é conferido na Serveloja e registrado automaticamente na fatura.';
$lang['serveloja_ajuda_chave']        = 'No painel da Serveloja, abra Desenvolvedores, crie uma aplicação, solicite a produção e, depois de aprovada, copie a chave. Ela é gravada criptografada.';
$lang['serveloja_ajuda_sem_webhook']  = 'Sem webhook: a Serveloja aceita um webhook por evento no estabelecimento. O Pix é confirmado enquanto o cliente está na página de pagamento e pelo cron do Perfex (a cada 2 minutos); boletos a cada 30 minutos.';
$lang['serveloja_ajuda_cartao']       = 'Cartão: o cliente digita os dados numa página do CRM (HTTPS obrigatório); eles são enviados à Serveloja e não são gravados. Parcelas simuladas pela Serveloja.';
$lang['serveloja_ajuda_salvar_antes'] = 'Salve as configurações antes de testar a conexão.';
$lang['serveloja_acao_testar']        = 'Testar conexão';
$lang['serveloja_conexao_ok']              = 'Conexão com a Serveloja OK: Pix e cartão acessíveis com esta chave.';
$lang['serveloja_conexao_estabelecimento'] = 'Estabelecimento: %s.';
$lang['serveloja_conexao_parcial']         = 'Chave aceita, mas com acesso parcial:';
$lang['serveloja_conexao_falhou']          = 'Não foi possível conectar à Serveloja.';

// Métodos
$lang['serveloja_metodo']             = 'Método';
$lang['serveloja_metodo_pix']         = 'Pix';
$lang['serveloja_metodo_boleto']      = 'Boleto';
$lang['serveloja_metodo_cartao']      = 'Cartão de crédito';
$lang['serveloja_metodo_pix_desc']    = 'Aprovação imediata com QR Code ou copia e cola';
$lang['serveloja_metodo_boleto_desc'] = 'Pague no banco ou no aplicativo até o vencimento';
$lang['serveloja_metodo_cartao_desc'] = 'Aprovação na hora, com parcelamento';

// Status
$lang['serveloja_status']                    = 'Status';
$lang['serveloja_status_pendente']           = 'Pendente';
$lang['serveloja_status_pago']               = 'Pago';
$lang['serveloja_status_expirado']           = 'Expirado';
$lang['serveloja_status_cancelado']          = 'Cancelado';
$lang['serveloja_status_recusado']           = 'Recusado';
$lang['serveloja_status_estorno_solicitado'] = 'Estorno solicitado';
$lang['serveloja_status_estornado']          = 'Estornado';
$lang['serveloja_status_incerto']            = 'Conferir no portal';
$lang['serveloja_status_erro']               = 'Erro';

// Página de pagamento
$lang['serveloja_pagamento_fatura']       = 'Pagamento da fatura';
$lang['serveloja_valor_a_pagar']          = 'Valor a pagar';
$lang['serveloja_ambiente_seguro']        = 'Pagamento processado pela Serveloja';
$lang['serveloja_voltar_fatura']          = 'Voltar para a fatura';
$lang['serveloja_cobrancas_abertas']      = 'Você já tem cobranças em aberto para esta fatura:';
$lang['serveloja_continuar']              = 'Continuar';
$lang['serveloja_continuar_pagamento']    = 'Continuar para o pagamento';
$lang['serveloja_gerando']                = 'Gerando cobrança…';
$lang['serveloja_processando']            = 'Processando pagamento…';
$lang['serveloja_vence_em']               = 'Vence em';
$lang['serveloja_campo_documento']        = 'CPF ou CNPJ do pagador';
$lang['serveloja_campo_email']            = 'E-mail';
$lang['serveloja_campo_telefone']         = 'Celular ou telefone com DDD';
$lang['serveloja_campo_cep']              = 'CEP';
$lang['serveloja_campo_logradouro']       = 'Endereço (rua, avenida)';
$lang['serveloja_campo_numero']           = 'Número';
$lang['serveloja_campo_opcional']         = 'se houver';
$lang['serveloja_campo_bairro']           = 'Bairro';
$lang['serveloja_campo_cidade']           = 'Cidade';
$lang['serveloja_campo_uf']               = 'UF (sigla)';
$lang['serveloja_dados_ajuda_boleto']     = 'Para emitir o boleto, informe os dados abaixo:';
$lang['serveloja_dados_ajuda_pix']        = 'Informe o CPF ou CNPJ de quem vai pagar:';
$lang['serveloja_dados_ajuda_cartao']     = 'Dados do comprador:';
$lang['serveloja_pix_titulo']             = 'Pague com Pix';
$lang['serveloja_pix_passo1']             = 'Abra o aplicativo do seu banco e escolha pagar com Pix.';
$lang['serveloja_pix_passo2']             = 'Leia o QR Code ou cole o código copia e cola.';
$lang['serveloja_pix_passo3']             = 'Confirme o pagamento. Esta página é atualizada sozinha.';
$lang['serveloja_pix_copia_cola']         = 'Pix copia e cola';
$lang['serveloja_pix_valido_ate']         = 'Válido até';
$lang['serveloja_copiar']                 = 'Copiar';
$lang['serveloja_copiado']                = 'Copiado!';
$lang['serveloja_aguardando_pagamento']   = 'Aguardando a confirmação do pagamento…';
$lang['serveloja_pagamento_confirmado']   = 'Pagamento confirmado. Obrigado!';
$lang['serveloja_boleto_titulo']          = 'Boleto bancário';
$lang['serveloja_boleto_abrir']           = 'Abrir boleto';
$lang['serveloja_boleto_linha']           = 'Linha digitável';
$lang['serveloja_boleto_ou_pix']          = 'Pix copia e cola do boleto';
$lang['serveloja_boleto_por_email']       = 'Boleto emitido. O link ainda não chegou: atualize a página em alguns minutos ou fale com a empresa.';
$lang['serveloja_boleto_compensacao']     = 'Pagamentos de boleto podem levar até 3 dias úteis para serem confirmados na fatura.';
$lang['serveloja_cobranca_encerrada']     = 'Esta cobrança não está mais disponível para pagamento.';
$lang['serveloja_gerar_novo']             = 'Gerar nova cobrança';
$lang['serveloja_outro_metodo']           = 'Escolher outra forma de pagamento';

// Cartão
$lang['serveloja_cartao']                   = 'Cartão';
$lang['serveloja_final']                    = 'final';
$lang['serveloja_codigo_transacao']         = 'transação';
$lang['serveloja_cartao_numero']            = 'Número do cartão';
$lang['serveloja_cartao_titular']           = 'Nome impresso no cartão';
$lang['serveloja_cartao_validade']          = 'Validade';
$lang['serveloja_cartao_cvv']               = 'CVV';
$lang['serveloja_cartao_parcelas']          = 'Parcelas';
$lang['serveloja_sem_juros']                = 'sem juros';
$lang['serveloja_pagar_valor']              = 'Pagar %s';
$lang['serveloja_cartao_seguranca']         = 'Os dados do cartão são enviados com criptografia à Serveloja e não ficam gravados neste site.';
$lang['serveloja_cartao_numero_invalido']   = 'Número do cartão inválido. Confira os dígitos.';
$lang['serveloja_cartao_validade_invalida'] = 'Validade do cartão inválida ou vencida (use MM/AAAA).';
$lang['serveloja_cartao_cvv_invalido']      = 'Código de segurança inválido.';
$lang['serveloja_cartao_titular_invalido']  = 'Informe o nome completo como impresso no cartão.';
$lang['serveloja_cartao_parcelas_invalidas'] = 'Quantidade de parcelas indisponível para este valor.';
$lang['serveloja_cartao_recusado']          = 'Pagamento não aprovado.';
$lang['serveloja_cartao_incerto']           = 'Não conseguimos confirmar o resultado do pagamento com a operadora. Não tente novamente: a empresa vai verificar e entrar em contato.';
$lang['serveloja_cartao_incerto_bloqueio']  = 'Há um pagamento com cartão desta fatura aguardando conferência. Para não cobrar em duplicidade, use outra forma de pagamento ou fale com a empresa.';
$lang['serveloja_cartao_indisponivel']      = 'O pagamento com cartão está indisponível no momento e nada foi cobrado. Use outra forma de pagamento ou fale com a empresa.';
$lang['serveloja_cartao_em_andamento']      = 'Já existe um pagamento com cartão desta fatura em processamento. Aguarde alguns instantes.';
$lang['serveloja_cartao_exige_https']       = 'Pagamento com cartão disponível somente em conexão segura (HTTPS).';

// Mensagens
$lang['serveloja_nao_configurado']            = 'O pagamento pela Serveloja ainda não está configurado. Fale com a empresa.';
$lang['serveloja_somente_brl']                = 'A Serveloja aceita apenas faturas em reais (BRL).';
$lang['serveloja_valor_invalido']             = 'Valor de pagamento inválido para esta fatura.';
$lang['serveloja_metodo_indisponivel']        = 'Meio de pagamento indisponível.';
$lang['serveloja_limite_tentativas']          = 'Muitas tentativas de pagamento na última hora. Tente novamente mais tarde.';
$lang['serveloja_dados_pagador_faltando']     = 'Informe um CPF/CNPJ válido, e-mail e telefone com DDD.';
$lang['serveloja_dados_boleto_faltando']      = 'Para o boleto, informe CPF/CNPJ válido, e-mail, telefone com DDD, CEP, endereço, bairro, cidade e a sigla do estado.';
$lang['serveloja_falha_gerar']                = 'Não foi possível gerar a cobrança agora. Tente novamente em instantes.';
$lang['serveloja_fatura_paga']                = 'Esta fatura já está paga.';

// Admin
$lang['serveloja_data']                      = 'Data';
$lang['serveloja_valor']                     = 'Valor';
$lang['serveloja_valor_pago']                = 'Pago:';
$lang['serveloja_id_serveloja']              = 'ID Serveloja';
$lang['serveloja_id_fatura']                 = 'ID da fatura';
$lang['serveloja_todos_metodos']             = 'Todos os métodos';
$lang['serveloja_todos_status']              = 'Todos os status';
$lang['serveloja_acoes']                     = 'Ações';
$lang['serveloja_limpar']                    = 'Limpar';
$lang['serveloja_nenhuma_transacao']         = 'Nenhuma transação encontrada.';
$lang['serveloja_total_transacoes']          = '%s transação(ões)';
$lang['serveloja_acao_atualizar']            = 'Consultar';
$lang['serveloja_acao_cancelar_boleto']      = 'Cancelar boleto';
$lang['serveloja_acao_estornar']             = 'Estornar';
$lang['serveloja_confirmar_cancelar']        = 'Cancelar este boleto na Serveloja? O cliente não poderá mais pagá-lo.';
$lang['serveloja_confirmar_estorno']         = 'Estornar %s ao cliente? O pagamento será removido da fatura quando a Serveloja confirmar.';
$lang['serveloja_status_atualizado']         = 'Status consultado';
$lang['serveloja_estorno_ok']                = 'Estorno enviado à Serveloja. Status atual:';
$lang['serveloja_cancelado_ok']              = 'Boleto cancelado.';
$lang['serveloja_estorno_somente_pago']      = 'Somente cobranças pagas podem ser estornadas.';
$lang['serveloja_estorno_boleto']            = 'Boleto pago não pode ser estornado pela API. Devolva o valor por Pix ou transferência.';
$lang['serveloja_cancelar_falhou']           = 'A Serveloja não cancelou o boleto agora, e ele continua em aberto. Tente de novo em alguns minutos.';
$lang['serveloja_cancelar_falhou_repete']    = 'A Serveloja não cancelou o boleto agora, e ele continua em aberto. Como a fatura já está paga, o CRM vai tentar de novo sozinho.';
$lang['serveloja_boleto_sobrando']           = 'Fatura já paga e boleto ainda em aberto: o cancelamento falhou na Serveloja e o CRM vai tentar de novo.';
$lang['serveloja_boleto_sobrando_limite']    = 'Fatura já paga e boleto ainda em aberto: o CRM parou de tentar cancelar. Use Cancelar boleto ou fale com a Serveloja.';
$lang['serveloja_cancelar_somente_boleto']   = 'Somente boletos pendentes podem ser cancelados (o Pix expira sozinho).';
$lang['serveloja_incerto_somente']           = 'Esta transação não está aguardando conferência.';
$lang['serveloja_incerto_ajuda']             = 'A Serveloja não confirmou o resultado deste pagamento com cartão. O CRM consulta a venda sozinho por 7 dias (pagamentos feitos a partir da versão 2.3.4) e registra se ela for autorizada. Para resolver antes, confira no portal Serveloja se a venda existe (mesmo valor, cartão e horário) antes de pedir um novo pagamento ao cliente.';
$lang['serveloja_incerto_venda_id']          = 'Nº da venda no portal';
$lang['serveloja_incerto_aprovado']          = 'Venda aprovada: registrar pagamento';
$lang['serveloja_incerto_nao_cobrado']       = 'Não houve cobrança';
$lang['serveloja_incerto_confirmar_aprovado'] = 'Registrar o pagamento na fatura com esta venda?';
$lang['serveloja_incerto_confirmar_nao_cobrado'] = 'Confirma que a venda NÃO existe no portal Serveloja? O cliente poderá tentar pagar de novo.';
$lang['serveloja_incerto_informe_venda']     = 'Informe o número da venda aprovada no portal Serveloja.';
$lang['serveloja_vencimento']                = 'Vencimento';
$lang['serveloja_expira_em']                 = 'Expira em';
$lang['serveloja_boleto_link']               = 'Boleto';
$lang['serveloja_pagador']                   = 'Pagador';
$lang['serveloja_pagamento_fatura_registro'] = 'Pagamento na fatura';
$lang['serveloja_estornado_em']              = 'Estornado em';
$lang['serveloja_criado_em']                 = 'Criado em';
$lang['serveloja_consultado_em']             = 'Última consulta';
$lang['serveloja_erro']                      = 'Erro';
$lang['serveloja_outras_da_fatura']          = 'Transações desta fatura';
$lang['serveloja_eventos']                   = 'Histórico';
$lang['serveloja_nenhum_evento']             = 'Sem eventos.';
$lang['serveloja_ver_dados']                 = 'ver dados';

// 2.2.0 — fatura sem a Serveloja e rodapé da página de pagamento
$lang['serveloja_nao_permitido_fatura']    = 'Esta fatura não aceita pagamento online pela Serveloja. Fale com a empresa.';
$lang['serveloja_rodape_compra_segura']    = 'Compra segura';
$lang['serveloja_rodape_dados_protegidos'] = 'Dados protegidos';
$lang['serveloja_rodape_intermediado']     = 'Pagamento intermediado por';
$lang['serveloja_rodape_site_seguro']      = 'Site seguro';
$lang['serveloja_rodape_dados_cadastro']   = 'Alguns dados podem ter sido preenchidos com o seu cadastro em %s. Se algo estiver errado, fale com a empresa antes de pagar.';
$lang['serveloja_rodape_declaracao']       = 'Ao continuar com o pagamento, você declara que leu e concorda (i) que a Serveloja processa este pagamento em nome de %1$s e não é responsável pelo conteúdo nem faz controle prévio do produto ou serviço; (ii) com a %2$s e as demais políticas da Serveloja (%3$s); e (iii) que é maior de idade ou está autorizado e acompanhado por um responsável legal.';
$lang['serveloja_rodape_privacidade']      = 'Política de Privacidade';
$lang['serveloja_rodape_compliance']       = 'Compliance';
$lang['serveloja_rodape_duvidas_servico']  = 'Dúvidas sobre o produto ou serviço? Fale com %s:';
$lang['serveloja_rodape_fale_empresa']     = 'pelos contatos da fatura.';
$lang['serveloja_rodape_nao_consegue']     = 'Não consegue finalizar o pagamento? Atendimento Serveloja:';
$lang['serveloja_rodape_codigo']           = 'Se precisar de atendimento, informe o código:';
$lang['serveloja_rodape_direitos']         = 'Todos os direitos reservados';

// 2.3.2 — prévia dos dados do pagador
$lang['serveloja_pagador_titulo']      = 'Dados do pagador';
$lang['serveloja_pagador_nome']        = 'Nome';
$lang['serveloja_pagador_cpf']         = 'CPF';
$lang['serveloja_pagador_cnpj']        = 'CNPJ';
$lang['serveloja_pagador_email']       = 'E-mail';
$lang['serveloja_pagador_telefone']    = 'Telefone';
$lang['serveloja_pagador_endereco']    = 'Endereço';
$lang['serveloja_pagador_nota_pix']    = 'O Pix será gerado com estes dados do seu cadastro em %s. Se algo estiver errado, fale com a empresa antes de pagar.';
$lang['serveloja_pagador_nota_boleto'] = 'O boleto será emitido com estes dados do seu cadastro em %s. Se algo estiver errado, fale com a empresa antes de pagar.';
$lang['serveloja_pagador_nota_cartao'] = 'A compra no cartão será registrada com estes dados do seu cadastro em %s. Se algo estiver errado, fale com a empresa antes de pagar.';
$lang['serveloja_gerado_para_pix']     = 'Pix gerado para';
$lang['serveloja_gerado_para_boleto']  = 'Boleto emitido para';

// 2.3.3 — outra pessoa vai pagar
$lang['serveloja_campo_nome']                = 'Nome completo';
$lang['serveloja_terceiro_abrir']            = 'Outra pessoa vai pagar';
$lang['serveloja_terceiro_abrir_cartao']     = 'O cartão é de outra pessoa';
$lang['serveloja_terceiro_titulo']           = 'Quem vai pagar';
$lang['serveloja_terceiro_titulo_cartao']    = 'Titular do cartão';
$lang['serveloja_terceiro_quem']             = 'quem você informar';
$lang['serveloja_terceiro_nota_pix']         = 'O Pix sairá em nome de %s.';
$lang['serveloja_terceiro_nota_boleto']      = 'O boleto será emitido em nome de %s.';
$lang['serveloja_terceiro_nota_cartao']      = 'Informe o CPF, o e-mail e o telefone de quem é o titular do cartão. O nome é o impresso no cartão.';
$lang['serveloja_terceiro_cadastro']         = ' O cadastro de %s não muda.';
$lang['serveloja_terceiro_voltar']           = 'Voltar para %s';
$lang['serveloja_terceiro_voltar_cadastro']  = 'Voltar para os dados do cadastro';
$lang['serveloja_dados_terceiro_faltando']   = 'Preencha os dados de quem vai pagar: nome e CPF ou CNPJ válidos (no boleto, também e-mail, telefone e endereço; no cartão, CPF, e-mail e telefone do titular).';
$lang['serveloja_doc_cpf_ok']                = 'CPF válido';
$lang['serveloja_doc_cnpj_ok']               = 'CNPJ válido';
$lang['serveloja_doc_invalido']              = 'CPF ou CNPJ inválido';
$lang['serveloja_terceiro_selo']             = 'Pago por outra pessoa';
