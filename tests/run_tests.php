<?php
/**
 * Testes sem Perfex: php tests/run_tests.php
 * Cliente HTTP contra a API simulada quando SERVELOJA_MOCK_URL estiver definido (ex.: http://127.0.0.1:8098).
 */
define('BASEPATH', __DIR__);
require __DIR__ . '/../serveloja/libraries/Serveloja_util.php';
require __DIR__ . '/../serveloja/libraries/Serveloja_api.php';

$falhas = 0;
$total  = 0;
function ok($cond, $nome)
{
    global $falhas, $total;
    $total++;
    if (!$cond) {
        $falhas++;
        echo "FALHOU: $nome\n";
    }
}
function igual($esperado, $obtido, $nome)
{
    ok($esperado === $obtido, $nome . ' (esperado ' . var_export($esperado, true) . ', obtido ' . var_export($obtido, true) . ')');
}

$U = 'Serveloja_util';

// Documentos
foreach (['11144477735', '529.982.247-25'] as $cpf) {
    ok($U::cpf_valido($cpf), "cpf valido $cpf");
}
foreach (['11111111111', '12345678900', '5299822472', ''] as $cpf) {
    ok(!$U::cpf_valido($cpf), "cpf invalido '$cpf'");
}
foreach (['11222333000181', '11.444.777/0001-61'] as $cnpj) {
    ok($U::cnpj_valido($cnpj), "cnpj valido $cnpj");
}
ok(!$U::cnpj_valido('11222333000182'), 'cnpj digito errado');
igual('52998224725', $U::documento('529.982.247-25'), 'documento normaliza cpf');
igual('', $U::documento('000.000.000-00'), 'documento invalido vazio');

// Telefone
igual('79991234567', $U::telefone('(79) 99123-4567'), 'celular com mascara');
igual('79991234567', $U::telefone('+55 79 99123-4567'), 'celular com +55');
igual('79991234567', $U::telefone('079991234567'), 'celular com zero');
igual('7932114567', $U::telefone('(79) 3211-4567'), 'fixo aceito');
igual('', $U::telefone('12345'), 'curto');
igual('', $U::telefone('79891234567'), '11 digitos sem 9 invalido');
igual(['ddd' => '79', 'numero' => '991234567'], $U::telefone_api('(79) 99123-4567'), 'telefone api');
igual(null, $U::telefone_api(''), 'telefone api vazio');

igual('x@y.com', $U::email(' x@y.com '), 'email');
igual('', $U::email('nao-email'), 'email invalido');
igual('49000000', $U::cep('49000-000'), 'cep');
igual('', $U::cep('4914'), 'cep curto');
igual('1990-05-20', $U::data_nascimento('20/05/1990'), 'nascimento br');
igual('1990-05-20', $U::data_nascimento('1990-05-20 00:00:00'), 'nascimento iso');
igual('', $U::data_nascimento('31/02/1990'), 'nascimento invalido');

// Prévia do pagador (CPF, e-mail e telefone mascarados; CNPJ completo)
igual('cpf', $U::tipo_documento('529.982.247-25'), 'tipo cpf');
igual('cnpj', $U::tipo_documento('11444777000161'), 'tipo cnpj');
igual('', $U::tipo_documento('123'), 'tipo invalido');
igual('***.982.247-**', $U::documento_exibicao('529.982.247-25'), 'cpf mascarado');
igual('11.444.777/0001-61', $U::documento_exibicao('11444777000161'), 'cnpj formatado');
igual('', $U::documento_exibicao('000.000.000-00'), 'documento invalido sem exibicao');
igual('lu***@exemplo.com', $U::email_exibicao('luiza@exemplo.com'), 'email mascarado');
igual('a***@x.com', $U::email_exibicao('a@x.com'), 'email curto mascarado');
igual('', $U::email_exibicao('nao-email'), 'email invalido sem exibicao');
igual('(79) *****-4567', $U::telefone_exibicao('+55 79 99123-4567'), 'celular mascarado');
igual('(79) ****-4567', $U::telefone_exibicao('(79) 3211-4567'), 'fixo mascarado');
foreach (['SE' => 'SE', 'se' => 'SE', ' Sergipe ' => 'SE', 'São Paulo' => 'SP', 'PARÁ' => 'PA', 'paraná' => 'PR', 'XX' => '', '' => '', 'Aracaju' => '', '0' => ''] as $v => $uf) {
    igual($uf, $U::uf($v), "uf [$v]");
}
foreach ([
    'Rua Tal, 123 - Centro' => 'Rua Tal|123|Centro', 'Rua Tal, nº 45 – Bairro Jabotiana' => 'Rua Tal|45|Jabotiana', 'Av. Tal,45-A - Luzia' => 'Av. Tal|45-A|Luzia',
    'Rua Tal, s/n - Povoado Tal' => 'Rua Tal|S/N|Povoado Tal', 'Rua 15, 20 - Conjunto Tal' => 'Rua 15|20|Conjunto Tal', 'Rua das Flores – Centro 320' => 'Rua das Flores|320|Centro',
    'Rua Tal, 123 - 13 de Julho' => 'Rua Tal|123|13 de Julho', 'Rua Tal, 123' => 'Rua Tal|123|', 'Rua Tal - Centro' => 'Rua Tal||Centro',
    "Rua Tal, 123\nCentro" => 'Rua Tal|123|Centro', 'Rua Nova, 7 - Siqueira Campos' => 'Rua Nova|7|Siqueira Campos',
    'Rua Tal, 123 - Aracaju' => '', 'Rua Tal, 123 - SE' => '', 'Rua Tal, 123 - Sergipe' => '', 'Rua Tal, 123 - Apto 4' => '', 'Rua Tal, 123 - Cond. Tal' => '', 'Rua Tal, 123 - Casa 2' => '',
    'Rua Tal, 123, Conjunto Tal 2' => '', 'Rua Tal, 123 - Tal - Aracaju' => '', 'Rua Tal, 123 - Conj. Tal Centro' => '', 'Rua Tal - Conjunto Tal 20' => '', 'Rua Tal - Orlando Dantas 2' => '',
    'Rua Tal, 123 apt 4 - Centro' => '', 'Rua Tal 15 - Centro' => '', 'Rua Tal' => '', '123' => '', '' => '', 'Rua Tal, 123 - Centro, CEP 49000-000' => '',
] as $v => $esperado) {
    igual($esperado, implode('|', $U::separar_endereco($v, 'Aracaju')), "endereco [$v]");
}
igual('Rua Tal|123|Centro', implode('|', $U::separar_endereco('Rua Tal, 123<br />Centro')), 'endereco com quebra em HTML');
igual('Sao Cristovao', $U::sem_acentos('São Cristóvão'), 'sem acentos');
$pagador_teste = [
    'nome' => 'Maria Souza', 'documento' => '52998224725', 'email' => 'maria@exemplo.com', 'telefone' => '79991234567',
    'endereco' => ['cep' => '49000000', 'logradouro' => 'Rua A', 'numero' => '10', 'bairro' => 'Centro', 'complemento' => '', 'cidade' => 'Aracaju', 'uf' => 'SE'],
];
igual(['nome' => 'Maria Souza', 'cpf' => '***.982.247-**'], $U::resumo_pagador($pagador_teste, ['documento']), 'resumo pix');
igual(
    ['nome' => 'Maria Souza', 'cpf' => '***.982.247-**', 'email' => 'ma***@exemplo.com', 'telefone' => '(79) *****-4567', 'endereco' => 'Rua A, 10, Centro, Aracaju/SE · CEP 49000-000'],
    $U::resumo_pagador($pagador_teste, ['documento', 'email', 'telefone', 'cep', 'logradouro', 'numero', 'bairro']),
    'resumo boleto'
);
igual(['nome' => 'Maria Souza'], $U::resumo_pagador(['nome' => 'Maria Souza', 'documento' => ''], ['documento']), 'resumo sem documento');
igual([], $U::resumo_pagador(['nome' => ' ', 'documento' => ''], ['documento']), 'resumo vazio');

// Valores
igual(2781.0, $U::valor('2781'), 'valor');
igual(10.01, $U::valor('10.005'), 'valor arredonda');
igual(33.33, $U::dinheiro('33.33'), 'dinheiro ponto');
igual(1739.0, $U::dinheiro('1,739.00'), 'dinheiro milhar en');
igual(1739.5, $U::dinheiro('1.739,50'), 'dinheiro milhar br');
igual(100.0, $U::dinheiro('100'), 'dinheiro inteiro');
igual(35.82, $U::dinheiro(35.82), 'dinheiro float');
igual(0.0, $U::dinheiro('abc'), 'dinheiro invalido');
igual('Fatura FATURA-0001 teste', $U::texto("Fatura <b>FATURA-0001</b>\n teste", 140), 'texto limpa');
igual('Ação', $U::texto('Ação longa', 4), 'texto utf8 corta');
igual('Rua Joao Sao', $U::sem_acentos('Rua João São'), 'sem acentos');

// Datas
igual('2026-09-20', $U::vencimento_boleto('2026-09-20', '2026-09-13'), 'vencimento futuro mantem');
igual('2026-09-13', $U::vencimento_boleto('2026-09-01', '2026-09-13'), 'vencimento passado vira hoje');
igual('2026-09-13', $U::vencimento_boleto(null, '2026-09-13'), 'sem vencimento vira hoje');
ok($U::data_hora('2026-09-13T20:00:00-03:00') !== null, 'data iso');
igual(null, $U::data_hora(''), 'data vazia');
igual(null, $U::data_hora('0001-01-01T00:00:00'), 'data 0001-01-01 do carne = sem data');

// Cartão
ok($U::luhn_valido('4111 1111 1111 1111'), 'luhn visa teste');
ok($U::luhn_valido('5555555555554444'), 'luhn master teste');
ok(!$U::luhn_valido('4111111111111112'), 'luhn digito errado');
ok(!$U::luhn_valido('0000000000000000'), 'luhn repetido');
igual('VISA', $U::bandeira('4111111111111111'), 'bandeira visa');
igual('MASTERCARD', $U::bandeira('5555555555554444'), 'bandeira master');
igual('MASTERCARD', $U::bandeira('2221000000000009'), 'bandeira master 2');
igual('AMEX', $U::bandeira('378282246310005'), 'bandeira amex');
igual('ELO', $U::bandeira('6362970000457013'), 'bandeira elo');
igual('ELO', $U::bandeira('4389350000000000'), 'bandeira elo com 4');
igual('', $U::bandeira('9999999999999999'), 'bandeira desconhecida');
igual('12/2030', $U::validade_cartao('12/30', '2026-09-14'), 'validade aa');
igual('09/2026', $U::validade_cartao('09/2026', '2026-09-14'), 'validade mes atual');
igual('', $U::validade_cartao('08/2026', '2026-09-14'), 'validade vencida');
igual('', $U::validade_cartao('13/2030', '2026-09-14'), 'validade mes invalido');
ok($U::titular_valido('MARIA DA SILVA'), 'titular');
ok(!$U::titular_valido('MARIA'), 'titular sem sobrenome');
ok(!$U::titular_valido('4111 1111'), 'titular com numeros');

// Status
igual('pago', $U::status_pix('Pago'), 'pix pago');
igual('estorno_solicitado', $U::status_pix('ProcessandoDevolucao'), 'pix devolvendo');
igual('estornado', $U::status_pix('Devolvido'), 'pix devolvido');
igual('cancelado', $U::status_pix('Removido'), 'pix removido');
igual(null, $U::status_pix('Inventado'), 'pix status desconhecido');
igual('pago', $U::status_boleto('PAGO BANCO'), 'boleto pago banco');
igual('pendente', $U::status_boleto('A VENCER'), 'boleto a vencer');
igual('pendente', $U::status_boleto('VENCIDO'), 'boleto vencido segue pendente');
igual('cancelado', $U::status_boleto('CANCELADO'), 'boleto cancelado');
igual('cancelado', $U::status_boleto('Baixado'), 'boleto baixado');
igual('estornado', $U::status_boleto('ESTORNADO'), 'boleto estornado');
igual(null, $U::status_boleto(''), 'boleto sem status');
foreach (['PAGO', 'Paga', 'LIQUIDADO', 'COMPENSADO'] as $s) {
    igual('pago', $U::status_boleto($s), "boleto $s");
}
foreach (['NÃO PAGO', 'nao pago', 'PAGO PARCIAL', 'PAGO PARCIALMENTE', 'A PAGAR', 'NÃO CANCELADO', 'PENDENTE', 'SITUACAO NOVA'] as $s) {
    igual('pendente', $U::status_boleto($s), "boleto $s nao baixa");
}

// Idempotency-Key e recusa por código HTTP
ok($U::uuid_valido($U::uuid()) && $U::uuid() !== $U::uuid() && $U::uuid()[14] === '4', 'uuid v4');
ok(!$U::uuid_valido(bin2hex(random_bytes(16))) && !$U::uuid_valido(''), 'chave antiga nao e uuid');
foreach ([400 => 'recusa', 422 => 'recusa', 401 => 'nao_processada', 403 => 'nao_processada', 404 => 'nao_processada', 429 => 'nao_processada',
    408 => 'incerto', 409 => 'incerto', 500 => 'incerto', 503 => 'incerto', 0 => 'incerto'] as $http => $esperado) {
    $e = new Serveloja_api_exception('x', $http);
    igual($esperado, $e->recusa() ? 'recusa' : ($e->nao_processada() ? 'nao_processada' : 'incerto'), "HTTP $http");
}
ok($U::status_aberto('pendente') && $U::status_aberto('estorno_solicitado') && !$U::status_aberto('pago') && !$U::status_aberto('incerto'), 'status aberto');
igual(['linhaDigitavel' => '1'], $U::parcela_carne(['id' => 5, 'boletos' => [['linhaDigitavel' => '1']]]), 'boleto da emissao');
igual('https://x/1', $U::link_boleto(['url' => 'https://x/1']), 'link do boleto');
igual('', $U::link_boleto(['url' => 'javascript:1']) . $U::link_boleto(null), 'link invalido');
igual(['numero' => 1], $U::parcela_carne(['id' => 5, 'parcelas' => [['numero' => 1]]]), 'parcela do carne');
igual([], $U::parcela_carne(null), 'parcela sem resposta');
igual('b', $U::primeiro(['a' => '', 'b' => 'b', 'c' => 'c'], ['a', 'b', 'c']), 'primeiro nao vazio');

// Cliente HTTP contra a API simulada
$mock = getenv('SERVELOJA_MOCK_URL');
if ($mock) {
    $chamadas = [];
    $api      = new Serveloja_api(['base' => $mock, 'chave' => 'chave-teste', 'registrar' => function ($r) use (&$chamadas) {
        $chamadas[] = $r;
    }]);
    ok($api->configurada(), 'api configurada');
    ok(!(new Serveloja_api([]))->configurada(), 'sem chave nao configurada');

    $pix = $api->criar_pix(['valor' => 12.5, 'tempoExpiracao' => 600, 'descricao' => 'Teste', 'cpfCnpjComprador' => '11144477735', 'nomeComprador' => 'Ana Lima']);
    ok(isset($pix['id']) && $pix['status'] === 'Pendente' && $pix['codigo'] !== '', 'criar pix');
    igual('Pendente', $api->consultar_pix($pix['id'])['status'], 'consultar pix');
    igual($pix['id'], $api->buscar_pix_por_txid($pix['txid'])['id'], 'buscar pix por txid');
    igual('/cobrancas/v1/pix-qr', $chamadas[2]['caminho'], 'registro sem query string');
    ok(!isset(end($chamadas)['chave']), 'registro sem chave');

    try {
        $api->criar_pix(['valor' => 1]);
        ok(false, 'pix sem comprador deveria falhar');
    } catch (Serveloja_api_exception $e) {
        ok($e->http_status === 400 && $e->recusa() && strpos($e->getMessage(), 'cpfCnpjComprador') !== false, 'erro {errors:[]}: ' . $e->getMessage());
    }

    try {
        (new Serveloja_api(['base' => $mock, 'chave' => 'errada']))->bandeiras();
        ok(false, 'chave errada deveria falhar');
    } catch (Serveloja_api_exception $e) {
        igual(403, $e->http_status, 'chave sem acesso = 403');
    }

    $carne = $api->criar_carne(['cliente' => ['nome' => 'Ana Lima', 'documento' => '11144477735', 'email' => 'a@b.com', 'telefone' => ['ddd' => '79', 'numero' => '991234567'], 'endereco' => ['cep' => '49000000', 'logradouro' => 'Rua A', 'bairro' => 'Centro', 'numero' => '1', 'cidade' => 'Aracaju', 'uf' => 'SE']],
        'carne' => ['parcelas' => [['valor' => 50, 'observacao' => 'Fatura', 'vencimento' => date('Y-m-d') . 'T00:00:00-03:00', 'desconto' => 0]], 'jurosParcelamento' => 0, 'jurosAtrasoDiario' => 0, 'multaAtraso' => 0, 'retornarBase64' => false]]);
    ok(!empty($carne['id']) && $U::parcela_carne($carne)['linhaDigitavel'] !== '', 'criar carne');
    ok($U::link_boleto($api->consultar_carne($carne['id'])) !== '', 'link na consulta do carne');
    igual('A VENCER', $U::parcela_carne($api->consultar_carne($carne['id']))['statusDescricao'], 'consultar carne');
    igual(null, $api->cancelar_carne($carne['id']), 'cancelar carne (204)');
    igual('cancelado', $U::status_boleto($U::parcela_carne($api->consultar_carne($carne['id']))['statusDescricao']), 'carne cancelado');

    $planos = $api->simular_parcelas(3000, 'VISA', '411111', '1111', 3, false);
    igual([1, 2, 3], array_keys($planos), 'parcelas simuladas');
    igual(1000.0, $planos[3]['parcela'], 'parcela com separador de milhar');
    $juros = $api->simular_parcelas(100, 'VISA', '411111', '1111', 3, true);
    ok($juros[3]['total'] > 100, 'parcelas com repasse de taxas');

    $venda_base = ['comprador' => ['email' => 'a@b.com', 'documento' => '11144477735', 'telefone' => ['ddd' => '79', 'numero' => '991234567']],
        'pagamento' => ['valor' => 10, 'nomeFatura' => 'SERVELOJABR', 'parcelas' => 1],
        'cartaoCredito' => ['numeroCartao' => '4111111111111111', 'titular' => 'MARIA SILVA', 'dataExpiracao' => '12/2030', 'codigoSeguranca' => '123']];
    $venda = $api->criar_venda($venda_base);
    ok(!empty($venda['id']) && (float) $venda['pagamento']['valor'] === 10.0, 'venda aprovada');
    $api->devolver_venda($venda['id'], 'curta');
    ok(true, 'devolucao com descricao curta completada');

    $venda_base['cartaoCredito']['numeroCartao'] = '4000000000000002';
    try {
        $api->criar_venda($venda_base);
        ok(false, 'venda recusada deveria falhar');
    } catch (Serveloja_api_exception $e) {
        ok($e->recusa() && strpos($e->getMessage(), 'não autorizada') !== false, 'venda recusada (4xx)');
    }
    $venda_base['cartaoCredito']['numeroCartao'] = '5555555555554444';
    try {
        $api->criar_venda($venda_base);
        ok(false, 'venda incerta deveria falhar');
    } catch (Serveloja_api_exception $e) {
        ok(!$e->recusa() && $e->http_status === 500, 'venda com erro 500 = incerta');
    }

    $log = json_decode(file_get_contents(rtrim($mock, '/') . '/__mock/log'), true);
    ok(strpos(json_encode($log), '4111111111111111') === false, 'mock nao guarda numero do cartao');

    try {
        (new Serveloja_api(['base' => 'http://127.0.0.1:1', 'chave' => 'x', 'timeout' => 3]))->consultar_pix(1);
        ok(false, 'sem rede deveria falhar');
    } catch (Serveloja_api_exception $e) {
        igual(0, $e->http_status, 'falha de rede = status 0');
    }
}

echo ($falhas ? "FALHAS: $falhas de $total\n" : "OK: $total verificações\n");
exit($falhas ? 1 : 0);
