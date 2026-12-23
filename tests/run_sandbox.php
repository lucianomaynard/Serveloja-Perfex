<?php
/**
 * Homologação no sandbox da Serveloja: php tests/run_sandbox.php
 *
 * Lê a chave de .env.sandbox, na raiz do repositório (fora do git). Só fala com o sandbox, ou com a API simulada em 127.0.0.1
 * (SERVELOJA_MOCK_URL); nunca com a produção. Não mostra a chave, o cartão nem o conteúdo completo das respostas.
 */
error_reporting(E_ALL & ~E_DEPRECATED);
define('BASEPATH', __DIR__);
require __DIR__ . '/../serveloja/libraries/Serveloja_util.php';
require __DIR__ . '/../serveloja/libraries/Serveloja_api.php';

$arquivo = __DIR__ . '/../.env.sandbox';
$env     = is_file($arquivo) ? (array) parse_ini_file($arquivo, false, INI_SCANNER_RAW) : [];
$mock    = (string) getenv('SERVELOJA_MOCK_URL');
if ($mock !== '' && parse_url($mock, PHP_URL_HOST) !== '127.0.0.1') {
    exit("SERVELOJA_MOCK_URL só pode apontar para 127.0.0.1.\n");
}
$chave = $mock !== '' ? 'chave-teste' : trim((string) ($env['CHAVE_SECRETA'] ?? ''));
if ($chave === '') {
    exit("Preencha CHAVE_SECRETA em .env.sandbox, na raiz do repositório.\n");
}
$http = 0;
$api  = new Serveloja_api(['base' => $mock !== '' ? $mock : Serveloja_api::BASE_SANDBOX, 'chave' => $chave, 'registrar' => function ($r) use (&$http) {
    $http = $r['status'];
}]);

$falhas = 0;
function linha($situacao, $texto)
{
    global $falhas;
    $falhas += $situacao === 'FALHOU' ? 1 : 0;
    echo str_pad($situacao, 7) . ' ' . $texto . "\n";
}
function conferir($cond, $texto) { linha($cond ? 'OK' : 'FALHOU', $texto); return $cond; }
/** Executa e devolve [resposta, exceção]; a mensagem da API é mostrada, a resposta não. */
function chamar($nome, callable $f)
{
    global $http;
    $http = 0;
    try {
        $r = $f();
        linha('HTTP ' . $http, $nome);

        return [$r, null];
    } catch (Serveloja_api_exception $e) {
        linha('HTTP ' . $http, $nome . ' -> ' . preg_replace('/\d{5,}/', '#####', $e->getMessage()));

        return [null, $e];
    }
}
/** Só os nomes dos campos, para comparar com o Swagger. */
function campos($dados) { return is_array($dados) ? implode(', ', array_keys($dados)) : gettype($dados); }

echo "== Chave\n";
list($bandeiras, $e) = chamar('bandeiras', function () use ($api) { return $api->bandeiras(); });
if ($e && $e->nao_processada()) {
    exit("A chave não foi aceita pelo sandbox; nada mais foi testado.\n");
}
linha('INFO', 'bandeiras: ' . implode(', ', array_column((array) $bandeiras, 'nome')));
chamar('listar Pix', function () use ($api) { return $api->listar_pix(str_repeat('0', 32)); });
foreach (['VISA', 'AMEX', 'AMERICAN EXPRESS'] as $bandeira) {
    list($planos) = chamar('parcelas ' . $bandeira, function () use ($api, $bandeira) { return $api->simular_parcelas(100, $bandeira, '', '', 3); });
    linha('INFO', 'opções de parcelas: ' . count((array) $planos));
}

echo "\n== Pix de R\$ 1,00 (expira em 60 s)\n";
list($pix) = chamar('criar', function () use ($api) {
    return $api->criar_pix(['valor' => 1, 'tempoExpiracao' => 60, 'descricao' => 'Homologacao', 'cpfCnpjComprador' => '52998224725', 'nomeComprador' => 'Teste Homologacao']);
});
$criado = time();
if ($pix) {
    conferir(!empty($pix['id']) && !empty($pix['txid']) && !empty($pix['codigo']), 'resposta com id, txid e codigo');
    list($consulta) = chamar('consultar', function () use ($api, $pix) { return $api->consultar_pix($pix['id']); });
    conferir(Serveloja_util::status_pix($consulta['status'] ?? '') !== null, 'status conhecido: ' . ($consulta['status'] ?? '-'));
}

echo "\n== Boleto (rota atual do módulo, /v1/carnes)\n";
list($carne) = chamar('emitir', function () use ($api) {
    return $api->criar_carne([
        'cliente' => ['nome' => 'Teste Homologacao', 'documento' => '52998224725', 'email' => 'teste@example.com', 'telefone' => ['ddd' => '79', 'numero' => '999999999'],
            'endereco' => ['cep' => '01001000', 'logradouro' => 'Praca da Se', 'bairro' => 'Se', 'numero' => '1', 'complemento' => '', 'cidade' => 'Sao Paulo', 'uf' => 'SP']],
        'carne' => ['parcelas' => [['valor' => 10, 'observacao' => 'Homologacao', 'vencimento' => date('Y-m-d', time() + 5 * 86400) . 'T00:00:00-03:00', 'desconto' => 0]],
            'jurosParcelamento' => 0, 'jurosAtrasoDiario' => 0, 'multaAtraso' => 0, 'retornarBase64' => false],
    ]);
});
conferir((bool) $carne, 'boleto emitido com os dados que o módulo envia');
if ($carne) {
    linha('INFO', 'campos da emissão: ' . campos($carne) . ' | boletos[0]: ' . campos($carne['boletos'][0] ?? null));
    conferir(Serveloja_util::primeiro(Serveloja_util::parcela_carne($carne), ['linhaDigitavel']) !== '', 'linha digitável lida pelo módulo');
    if (!empty($carne['id'])) {
        list($consulta) = chamar('consultar', function () use ($api, $carne) { return $api->consultar_carne($carne['id']); });
        $parcela = Serveloja_util::parcela_carne($consulta);
        conferir(Serveloja_util::link_boleto($consulta) !== '', 'link do boleto na consulta');
        linha('INFO', 'situação: ' . ($parcela['statusDescricao'] ?? '-') . ' | campos: ' . campos($parcela));
        chamar('cancelar', function () use ($api, $carne) { return $api->cancelar_carne($carne['id']); });
        list($consulta) = chamar('consultar depois de cancelar', function () use ($api, $carne) { return $api->consultar_carne($carne['id']); });
        linha('INFO', 'situação após cancelar: ' . (Serveloja_util::parcela_carne($consulta)['statusDescricao'] ?? '-'));
    }
}

echo "\n== Cartão\n";
list(, $e) = chamar('consultar referência que não existe', function () use ($api) { return $api->consultar_venda_por_referencia(Serveloja_util::uuid()); });

$tx    = (object) ['idempotencia' => Serveloja_util::uuid(), 'serveloja_id' => null, 'valor' => 10.0, 'valor_pago' => 10.0, 'parcelas' => 1];
$corpo = [
    'comprador'     => ['email' => 'teste@example.com', 'documento' => '52998224725', 'telefone' => ['ddd' => '79', 'numero' => '999999999']],
    'pagamento'     => ['valor' => 10.0, 'nomeFatura' => 'SERVELOJABR', 'parcelas' => 1],
    // Sem cartão de homologação no arquivo, usa um número de teste público
    'cartaoCredito' => ['numeroCartao' => Serveloja_util::digitos(($env['CARTAO_NUMERO'] ?? '') ?: '4111111111111111'), 'titular' => ($env['CARTAO_TITULAR'] ?? '') ?: 'TESTE HOMOLOGACAO',
        'dataExpiracao' => ($env['CARTAO_VALIDADE'] ?? '') ?: '12/2030', 'codigoSeguranca' => ($env['CARTAO_CVV'] ?? '') ?: '123'],
];
list($venda, $e) = chamar('venda de R$ 10,00 com Idempotency-Key', function () use ($api, $corpo, $tx) { return $api->criar_venda($corpo, $tx->idempotencia); });
if ($e && $e->nao_processada()) {
    linha('PULADO', (is_array($e->detalhes) && ($e->detalhes['code'] ?? '') === 'PCI_APPROVAL_REQUIRED')
        ? 'esta aplicação não tem a liberação PCI: a venda pelo formulário atual não funciona com ela' : 'a API não aceitou a venda; sem cobrança');
} elseif ($e && $e->recusa()) {
    // O sandbox passa a recusar depois de várias vendas seguidas
    list($porRef) = chamar('consultar a recusa pela referência', function () use ($api, $tx) { return $api->consultar_venda_por_referencia($tx->idempotencia); });
    linha('INFO', 'status da venda recusada: ' . ($porRef['status'] ?? '-'));
    conferir(Serveloja_util::divergencia_venda($tx, $porRef, true) !== '', 'venda recusada não seria confirmada pelo módulo');
    linha('PULADO', 'venda recusada pelo sandbox: faltou conferir aprovação, repetição e estorno; rode de novo mais tarde');
} else {
    if ($venda) {
        linha('INFO', 'campos: ' . campos($venda) . ' | status: ' . ($venda['status'] ?? '-'));
        conferir(strcasecmp((string) ($venda['referencia'] ?? ''), $tx->idempotencia) === 0, 'referencia da resposta = Idempotency-Key (' . (empty($venda['referencia']) ? 'ausente' : 'presente') . ')');
        $motivo = Serveloja_util::divergencia_venda($tx, $venda);
        conferir($motivo === '', 'a venda seria confirmada pelo módulo' . ($motivo !== '' ? ': ' . $motivo : ''));
    }
    list($porRef) = chamar('consultar pela referência', function () use ($api, $tx) { return $api->consultar_venda_por_referencia($tx->idempotencia); });
    $motivo = Serveloja_util::divergencia_venda($tx, $porRef, true);
    conferir($motivo === '', 'venda recuperada pela referência' . ($motivo !== '' ? ': ' . $motivo : ''));

    $id = Serveloja_util::digitos($venda['id'] ?? ($porRef['id'] ?? ''));
    if ($id !== '') {
        list($porId) = chamar('consultar pelo número', function () use ($api, $id) { return $api->consultar_venda($id); });
        conferir(Serveloja_util::divergencia_venda($tx, $porId) === '', 'venda confirmada pelo número');
        list($repetida) = chamar('repetir com a mesma chave e os mesmos dados', function () use ($api, $corpo, $tx) { return $api->criar_venda($corpo, $tx->idempotencia); });
        conferir(Serveloja_util::digitos($repetida['id'] ?? '') === $id, 'a repetição devolve a mesma venda');
        $outro = $corpo;
        $outro['pagamento']['valor'] = 11.0;
        list(, $e) = chamar('repetir com a mesma chave e outro valor', function () use ($api, $outro, $tx) { return $api->criar_venda($outro, $tx->idempotencia); });
        conferir($e && $e->http_status === 409, 'outro valor com a mesma chave responde 409');
        chamar('estornar', function () use ($api, $id) { return $api->devolver_venda($id, 'Estorno de homologacao.'); });
        sleep($mock !== '' ? 0 : 6);
        list($porId) = chamar('consultar depois do estorno', function () use ($api, $id) { return $api->consultar_venda($id); });
        linha('INFO', 'status após o estorno: ' . ($porId['status'] ?? '-'));
    }
}
unset($corpo, $outro);

if ($pix) {
    echo "\n== Pix depois de expirar\n";
    sleep($mock !== '' ? 0 : max(0, 65 - (time() - $criado)));
    list($consulta) = chamar('consultar', function () use ($api, $pix) { return $api->consultar_pix($pix['id']); });
    linha('INFO', 'status: ' . ($consulta['status'] ?? '-'));
}

echo "\n" . ($falhas ? "FALHAS: $falhas\n" : "Sem falhas nas conferências.\n");
exit($falhas ? 1 : 0);
