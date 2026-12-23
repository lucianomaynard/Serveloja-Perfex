# Serveloja para Perfex CRM

**Receba por Pix, boleto e cartão de crédito nas faturas do Perfex CRM, com baixa automática.**

O cliente abre a fatura, escolhe como pagar e pronto. O módulo confirma o pagamento na Serveloja e marca a fatura como paga, sem você conferir extrato. Módulo oficial da Serveloja, gratuito e de código aberto.

**[Criar conta grátis](https://web.serveloja.com.br/register?utm_source=github&utm_medium=readme&utm_campaign=perfex)** · **[Baixar o módulo](https://github.com/lucianomaynard/Serveloja-Perfex/releases/latest)** · **[Falar no WhatsApp](https://wa.me/5579996406766?text=Ol%C3%A1!%20Vi%20o%20m%C3%B3dulo%20da%20Serveloja%20para%20Perfex%20CRM%20no%20GitHub%20e%20quero%20saber%20mais.)**

| Escolha do meio de pagamento | Pix com QR Code |
| :---: | :---: |
| <img src="docs/imagens/pagamento-escolha.png" width="380" alt="Página da fatura com as opções Pix, boleto e cartão de crédito"> | <img src="docs/imagens/pagamento-pix.png" width="380" alt="Página do Pix com QR Code e código copia e cola"> |

## O que o módulo faz

- **Pix:** QR Code e copia e cola na página da fatura. Com a página aberta, a confirmação aparece em segundos.
- **Boleto:** vence junto com a fatura e tem link e linha digitável para copiar.
- **Cartão de crédito:** em até 12 vezes, com ou sem repasse das taxas ao cliente.
- **Baixa automática:** se o cliente fechar a página, a tarefa agendada (cron) do Perfex confirma depois.
- **Um pagamento, um registro:** a mesma cobrança nunca é lançada duas vezes na fatura.
- **Outra pessoa pode pagar:** o cliente informa quem vai pagar, sem mudar o cadastro dele.
- **Controle no painel:** lista de transações, histórico, consulta na hora, cancelamento de boleto e estorno de Pix e cartão.

![Lista de transações no painel do Perfex](docs/imagens/transacoes.png)

## Quanto custa

O módulo é gratuito. Você paga as tarifas da sua conta Serveloja e escolhe o plano que combina com o seu negócio:

| | Start | Plus | Premium |
| :--- | :--- | :--- | :--- |
| **Mensalidade** | R$ 0,00 | R$ 24,90 | R$ 49,90 |
| **Pix recebido** | R$ 0,80 | R$ 0,75 | R$ 0,70 |
| **Boleto pago** | R$ 3,50 | R$ 2,50 | R$ 2,25 |
| **Emissão do boleto** | R$ 0,55 a R$ 0,70 | R$ 0,55 a R$ 0,70 | Grátis |
| **Cartão de crédito online** | 3,99% + R$ 0,81 | 3,49% + R$ 0,60 | 2,99% + R$ 0,50 |

**No Pix, a tarifa é fixa.** Numa fatura de R$ 1.000,00 no plano Start, você paga R$ 0,80 e recebe R$ 999,20.

> **Vai usar no seu CRM? Peça uma condição especial.** Conte ao nosso comercial que a integração é com o Perfex CRM. As taxas são negociáveis, e a emissão do boleto pode sair até sem custo.
> **[Negociar pelo WhatsApp](https://wa.me/5579996406766?text=Ol%C3%A1!%20Vou%20usar%20a%20Serveloja%20no%20Perfex%20CRM%20e%20quero%20uma%20condi%C3%A7%C3%A3o%20especial.)**

- **Adesão:** grátis. Todos os planos têm uma taxa anual de R$ 50,00, cobrada em dezembro.
- **Pix:** cai na hora, ou em 1 dia útil quando intermediado pela Serveloja.
- **Boleto:** cai 1 dia útil após o pagamento.
- **Cartão de crédito:** cai 32 dias após o vencimento de cada parcela. Dá para receber antes com a antecipação, que tem custo próprio.

Valores de 23/12/2026. Vale sempre a [tabela completa no site](https://serveloja.com.br/pt_br/precos/).

## Como instalar

**Você precisa de:** Perfex CRM com HTTPS e cron ativo, faturas em reais (BRL) e uma conta Serveloja aprovada. O módulo foi testado nas versões 3.4.0 e 3.4.1 do Perfex.

**Ainda não tem o Perfex CRM?** Compre a licença na loja oficial, o [CodeCanyon](https://codecanyon.net/item/perfex-powerful-open-source-crm/14013737). Ela é vendida à parte: o módulo da Serveloja é gratuito.

### 1. Pegue sua chave na Serveloja

1. [Crie sua conta](https://web.serveloja.com.br/register?utm_source=github&utm_medium=readme&utm_campaign=perfex) e entre no painel.
2. No menu, clique em **Desenvolvedores**.
3. Em [Aplicações](https://web.serveloja.com.br/developers/aplicacoes), crie uma aplicação para o Perfex e solicite a produção.
4. Quando a produção aparecer como **Aprovada**, copie a chave.

<details>
<summary>Ver as telas do painel</summary>

<img src="docs/imagens/painel-desenvolvedores.png" width="230" alt="Menu do painel da Serveloja com o item Desenvolvedores em destaque">

![Lista de aplicações com a situação da produção de cada uma](docs/imagens/painel-aplicacoes.png)

</details>

### 2. Instale o módulo

1. Baixe o arquivo `serveloja-X.Y.Z.zip` na [versão mais recente](https://github.com/lucianomaynard/Serveloja-Perfex/releases/latest). Não use o "Source code (zip)": ele não instala no Perfex.
2. No Perfex, abra **Definições → Módulos**, envie o arquivo e clique em **Ativar**.

### 3. Configure

1. Abra **Definições → Configurações → Meios de Pagamento → Serveloja**.
2. Cole a chave, marque **Ativo** e salve. Pix, boleto e cartão já vêm ligados; desligue o que não for usar. Para parcelar no cartão, informe o máximo de parcelas.
3. Clique em **Testar conexão**.
4. Nas faturas, permita o modo de pagamento **Serveloja**. Para as novas já saírem assim, marque-o como selecionado por padrão.

Para experimentar sem dinheiro real, ligue o **ambiente de testes (sandbox)** e use uma chave de testes.

<details>
<summary>Ver a tela de configuração</summary>

<img src="docs/imagens/configuracao.png" width="560" alt="Configuração da Serveloja nos meios de pagamento do Perfex">

</details>

**Para atualizar:** faça backup, envie o novo arquivo e clique em **Atualizar banco de dados** na lista de módulos.

## Perguntas frequentes

**Preciso configurar webhook?**
Não. O módulo consulta a Serveloja e não altera os webhooks que você já usa em outros sistemas.

**A baixa funciona se o cliente fechar a página?**
Sim, desde que o cron do Perfex esteja ativo. O recomendado é rodar a cada 5 minutos.

**Como os dados do cartão são tratados?**
O cliente digita o cartão numa página do seu CRM, que exige HTTPS. O seu servidor envia os dados à Serveloja e não grava o número completo, a validade nem o CVV. Como os dados passam por ele, mantenha o Perfex e o servidor atualizados e confira as regras PCI DSS que valem para a sua empresa.

**O módulo altera o Perfex?**
Não altera os arquivos nem a estrutura das tabelas. Ele cria duas tabelas próprias. No cadastro do cliente, só preenche o CPF/CNPJ quando está vazio e o cliente o informa ao pagar.

**Minha chave fica protegida?**
Ela é gravada criptografada, com o recurso do próprio Perfex.

**Posso usar em projetos de clientes?**
Sim. A [licença MIT](LICENSE) permite uso comercial. A marca e o logotipo da Serveloja não fazem parte da licença.

## Ajuda

- **Conta, taxas e ativação:** [WhatsApp (79) 99640-6766](https://wa.me/5579996406766?text=Ol%C3%A1!%20Preciso%20de%20ajuda%20com%20o%20m%C3%B3dulo%20da%20Serveloja%20para%20Perfex%20CRM.), em dias úteis, das 8h às 17h.
- **Quer falar direto com o fundador?** [Luciano Maynard, (79) 99123-3799](https://wa.me/5579991233799?text=Ol%C3%A1%2C%20Luciano!%20Vi%20o%20m%C3%B3dulo%20da%20Serveloja%20para%20Perfex%20CRM%20no%20GitHub.).
- **Erro no módulo ou sugestão:** [abra uma issue](https://github.com/lucianomaynard/Serveloja-Perfex/issues/new/choose).
- **Falha de segurança:** siga o [SECURITY.md](SECURITY.md) e não abra uma issue.

As issues são públicas: nunca envie sua chave, CPF, dados de clientes ou links de faturas.

[Histórico de versões](serveloja/CHANGELOG.md) · [Documentação técnica](serveloja/README.md) · [API da Serveloja](https://web.serveloja.com.br/developers/documentacao) · [Site da Serveloja](https://serveloja.com.br/pt_br/)

---

Perfex CRM é marca do seu respectivo dono. Este módulo é desenvolvido pela Serveloja e não é um produto oficial do Perfex CRM.
