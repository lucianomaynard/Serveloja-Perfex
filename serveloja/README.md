# Serveloja para Perfex CRM (2.3.8)

Gateway de pagamentos da Serveloja integrado às faturas do Perfex CRM (2.3.4 ou superior; testado no 3.4.0 e no 3.4.1),
usando a API de estabelecimentos da Serveloja.

| Meio | Como o cliente paga | Confirmação |
| --- | --- | --- |
| **Pix** | QR Code e copia e cola; a página atualiza sozinha | Consulta pela página (5 s) e pelo cron (2 min; por 24 h depois de expirar, a cada 10 min) |
| **Boleto** | Link do boleto e linha digitável; vencimento = vencimento da fatura, sem juros/multa | Consulta pelo cron (30 min) |
| **Cartão de crédito** | Formulário no CRM, com parcelas simuladas pela Serveloja | Na hora, só com a venda `Autorizada`; sem confirmação, consulta pelo cron (5 min, por 7 dias) |

O pagamento é registrado uma única vez na fatura (trava por transação). Estornos confirmados removem o pagamento da fatura.

**Sem webhook:** a Serveloja aceita um webhook por evento no estabelecimento. Se a mesma conta atende outro sistema
(ex.: uma loja virtual), cadastrar um webhook no CRM tiraria as notificações do outro sistema — por isso o módulo
nunca cadastra webhooks e confirma os pagamentos consultando a API.

## Instalação

1. Em **Definições → Módulos**, envie o arquivo `serveloja-X.Y.Z.zip` da página de versões.
2. Clique em **Ativar** (ou em **Atualizar banco de dados**, se já usava uma versão anterior).
3. Em **Definições → Configurações → Meios de Pagamento → Serveloja**:
   - **Chave de integração do estabelecimento** (painel da Serveloja → Desenvolvedores → Aplicações), gravada criptografada.
   - Pix, boleto e cartão vêm ligados; desligue o que não for usar. Para cartão, defina o máximo de parcelas, se as taxas do parcelamento são repassadas
     e o nome na fatura do cartão (7 a 13 letras e números).
   - Marque **Ativo**, salve e use **Testar conexão** (confere Pix e cartão e mostra o estabelecimento, quando disponível).
4. Garanta que o **cron do Perfex** rode a cada 5 minutos (Definições → Configurações → Cron Job).
5. Nas faturas, permita o modo de pagamento **Serveloja**. A fatura precisa estar em **BRL**.

O cartão só é oferecido em HTTPS.

## Uso

- **Cliente**: na fatura, **Pagar agora** leva direto à página de pagamento quando a Serveloja é o único meio online da
  fatura (com outros gateways, escolhe Serveloja antes) → Pix, boleto ou cartão. Dados que faltarem no cadastro
  (CPF/CNPJ; para boleto também e-mail, telefone e endereço; para cartão e-mail e telefone) são pedidos na página;
  o CPF/CNPJ informado é gravado no cliente se estiver vazio.
  Antes de continuar, o cliente vê os **dados do pagador** que vão com a cobrança (nome e CPF/CNPJ no Pix; e-mail,
  telefone e endereço também no boleto), com CPF, e-mail e telefone mascarados porque o link da fatura pode ser repassado.
  No boleto, número e bairro vêm dos campos personalizados do cliente ou, sem eles, do campo **Endereço** escrito como
  `Rua, número - bairro`. Em outro formato, a página pergunta o bairro (obrigatório na API) e o número (se houver).
  Cidade e UF vêm de **Cidade** e **Estado** do cliente (sigla ou nome do estado), e a API limita a rua a 45
  caracteres e o bairro a 15: o que passar é cortado só no boleto.
  A Serveloja não envia o boleto por e-mail: o cliente o recebe na própria página, com link e linha digitável.
  Pix e boleto em aberto da mesma fatura e valor são reaproveitados, só se o CPF/CNPJ for o mesmo.
  **Outra pessoa vai pagar** : o quadro do pagador troca para os dados de quem paga (nome e CPF no Pix;
  e-mail, telefone e endereço no boleto; CPF, e-mail e telefone do titular no cartão). Esses dados ficam só
  na cobrança, e a baixa anota quem pagou.
- **Admin**: **Vendas → Transações Serveloja** (também pelo menu "Mais" da fatura) — filtros, histórico de eventos,
  **Consultar**, **Cancelar boleto** (permissão de editar pagamentos) e **Estornar** Pix/cartão (somente administrador).
  Fatura quitada por Pix, cartão ou outro boleto: os boletos que sobraram são cancelados. Se a Serveloja falhar, o cron
  repete (30 min, 1 h, 2 h... até 24 h; 10 tentativas). Fatura baixada à mão não dispara o cancelamento.
  Boleto pago não tem estorno pela API; Pix pendente não é cancelado (expira na validade configurada).
- **Cartão "Conferir no portal"**: a Serveloja não confirmou a venda. O CRM a procura pela `Idempotency-Key` da
  tentativa (na hora, pelo cron e pelo botão **Consultar**) e registra o pagamento se estiver `Autorizada`. Enquanto
  isso, novas tentativas com cartão na fatura ficam bloqueadas, até a confirmação ou até o administrador conferir no
  portal e informar a venda aprovada ou que não houve cobrança.
- **Cartão indisponível**: erro de chave ou de permissão (ex.: `PCI_APPROVAL_REQUIRED`) não conta como recusa do cartão.
  O cliente é orientado a usar outro meio, e o motivo fica na transação e no log de atividades.

## Segurança

- Chave da API criptografada (recurso nativo do Perfex).
- Cartão: página só em HTTPS, `Cache-Control: no-store`, `X-Frame-Options: DENY`; número, validade e CVV vão direto
  para a Serveloja e não são gravados, nem nos eventos (só bandeira, 4 últimos dígitos e parcelas).
  Limite de 5 recusas por IP por hora e 10 cobranças por fatura por hora; uma venda por fatura de cada vez.
- Páginas do cliente protegidas pelo hash da fatura.
- Eventos de auditoria por transação (documentos mascarados, sem QR Codes, e-mail, telefone ou endereço), apagados após 180 dias.

## Testes

Os testes ficam na pasta `tests/` do repositório, fora do módulo, e não vão no `.zip`. Na raiz do repositório:

```
php tests/run_tests.php                                   # utilitários
php -S 127.0.0.1:8098 tests/mock_api.php &                # API simulada
SERVELOJA_MOCK_URL=http://127.0.0.1:8098 php tests/run_tests.php
SERVELOJA_PERFEX=/caminho/do/perfex SERVELOJA_MOCK_URL=http://127.0.0.1:8098 php tests/run_servico.php
```

`run_servico.php` testa cobrança, conciliação e baixa com as classes de banco do Perfex indicado, em SQLite na memória
(requer a extensão `sqlite3`). Não lê a configuração nem o banco desse Perfex.

`php tests/run_sandbox.php` testa a API do sandbox, com a chave em `.env.sandbox` (`CHAVE_SECRETA=...`), na raiz do
repositório e fora do git.

Para testar um CRM inteiro contra a API simulada, defina `define('SERVELOJA_API_BASE', 'http://127.0.0.1:8098');`
em `application/config/app-config.php`, **somente no ambiente de testes**.

`./empacotar.sh` gera o `.zip` de instalação.

## Limites conhecidos

- A API pode responder erro 500 ao cancelar um boleto. O CRM avisa, e o cron tenta de novo quando a fatura foi quitada
  por outra cobrança da Serveloja.
- O cartão depende de a aplicação estar aprovada para produção na Serveloja. Sem isso, o cliente é orientado a usar outro meio.
