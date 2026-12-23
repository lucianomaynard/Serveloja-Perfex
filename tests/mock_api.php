<?php
/**
 * API Serveloja de estabelecimentos simulada para testes (php -S 127.0.0.1:8098 tests/mock_api.php).
 * Pix, vendas e consulta do carnê seguem o Swagger de 12/2026; a emissão do carnê (/v1/carnes) segue o sandbox de 23/12/2026.
 * Estado em arquivo JSON (SERVELOJA_MOCK_ESTADO). Nunca registra dados de cartão.
 *
 * Controle: POST /__mock/pagar/{pix|boleto}/{id}[?valor=&situacao=], POST /__mock/situacao/{pix|venda}/{id}/{status},
 * POST /__mock/cenario/{nome} (vale para a próxima venda), POST /__mock/estado (reset), GET /__mock/log.
 * Cenários: pci (403), chave (401), limite (429), 408, 409, 500_registrada, processando, sem_status, valor, parcelas,
 * referencia, preparacao (201). Em 408, 409 e 500_registrada a venda existe e pode ser consultada.
 * Cartões: 4111111111111111 aprova; 4000000000000002 recusa (400); 5555555555554444 falha (500, incerto).
 */
$arquivo = getenv('SERVELOJA_MOCK_ESTADO') ?: sys_get_temp_dir() . '/serveloja_mock.json';
$chave   = getenv('SERVELOJA_MOCK_CHAVE') ?: 'chave-teste';
$vazio   = ['seq' => 1000, 'pix' => [], 'carne' => [], 'venda' => [], 'log' => [], 'chaves' => [], 'cenario' => ''];
$estado  = (is_file($arquivo) ? json_decode(file_get_contents($arquivo), true) : []) + $vazio;

$metodo  = $_SERVER['REQUEST_METHOD'];
$caminho = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
parse_str((string) parse_url($_SERVER['REQUEST_URI'], PHP_URL_QUERY), $query);
$corpo = json_decode(file_get_contents('php://input'), true);

function responder($status, $dados = null)
{
    global $estado, $arquivo;
    file_put_contents($arquivo, json_encode($estado));
    http_response_code($status);
    if ($dados !== null) {
        header('Content-Type: application/json');
        echo json_encode($dados);
    }
    exit;
}
function erros($status, array $mensagens)
{
    responder($status, ['errors' => $mensagens]);
}

if (strpos($caminho, '/__mock/') === 0) {
    if ($caminho === '/__mock/estado' && $metodo === 'POST') {
        $estado = $vazio;
        responder(200, ['ok' => true]);
    }
    if ($caminho === '/__mock/log') {
        responder(200, $estado);
    }
    if (preg_match('~^/__mock/cenario/(\w+)$~', $caminho, $m)) {
        $estado['cenario'] = $m[1];
        responder(200, ['ok' => true]);
    }
    if (preg_match('~^/__mock/situacao/(pix|venda)/(\d+)/(\w+)$~', $caminho, $m)) {
        if (!isset($estado[$m[1]][$m[2]])) {
            responder(404);
        }
        $estado[$m[1]][$m[2]]['status'] = $m[3];
        responder(200, ['ok' => true]);
    }
    if (preg_match('~^/__mock/pagar/(pix|boleto)/(\d+)$~', $caminho, $m)) {
        if ($m[1] === 'pix') {
            $item = &$estado['pix'][$m[2]];
            if (!$item) {
                responder(404);
            }
            $item['status']                   = 'Pago';
            $item['valorRecebido']            = $item['valor'];
            $item['dataPagamento']            = date('c');
            $item['dataConfirmacaoPagamento'] = date('c');
            $item['endToEndId']               = 'E' . $m[2];
        } else {
            $item = &$estado['carne'][$m[2]];
            if (!$item) {
                responder(404);
            }
            $item['parcelas'][0]['statusDescricao'] = $query['situacao'] ?? 'PAGO BANCO';
            $item['parcelas'][0]['dataPagamento']   = date('c');
            $item['parcelas'][0]['valorPagamento']  = (float) ($query['valor'] ?? $item['parcelas'][0]['valor']);
        }
        unset($item);
        responder(200, ['ok' => true]);
    }
    responder(404);
}

$estado['log'][] = $metodo . ' ' . $caminho;
$recebida = $_SERVER['HTTP_X_SERVELOJA_API_KEY'] ?? '';
if ($recebida === '' || ($_SERVER['HTTP_AUTHORIZATION'] ?? '') !== $recebida) {
    responder(401, ['title' => 'Unauthorized', 'status' => 401]);
}
if ($recebida !== $chave) {
    responder(403, ['title' => 'Forbidden', 'status' => 403]);
}

$png = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNkYPhfDwAChwGA60e6kgAAAABJRU5ErkJggg==';

/* ---------- Pix ---------- */
if ($caminho === '/cobrancas/v1/pix-qr' && $metodo === 'POST') {
    $falta = [];
    foreach (['valor', 'tempoExpiracao', 'cpfCnpjComprador', 'nomeComprador'] as $campo) {
        if (empty($corpo[$campo])) {
            $falta[] = "O campo $campo é obrigatório.";
        }
    }
    if ($falta) {
        erros(400, $falta);
    }
    $id = ++$estado['seq'];
    $estado['pix'][$id] = [
        'id' => $id, 'valor' => $corpo['valor'], 'valorTarifa' => 0.99, 'tempoExpiracao' => $corpo['tempoExpiracao'],
        'txid' => 'TX' . $id . 'MOCK', 'comprador' => ['nome' => $corpo['nomeComprador'], 'documento' => $corpo['cpfCnpjComprador']],
        'codigo' => '00020126PIXMOCK' . $id, 'qrCodeBase64' => $png, 'status' => 'Pendente',
        'dataExpiracao' => date('c', time() + $corpo['tempoExpiracao']), 'dataCriacao' => date('c'),
    ];
    responder(200, $estado['pix'][$id]);
}
if ($caminho === '/cobrancas/v1/pix-qr' && $metodo === 'GET') {
    // Como no sandbox (23/12/2026), embora o Swagger marque o txid como opcional
    if (empty($query['txid'])) {
        responder(400, ['status' => 400, 'errors' => ['txid' => ['The txid field is required.']]]);
    }
    $lista = array_values(array_filter($estado['pix'], function ($p) use ($query) {
        return $p['txid'] === $query['txid'];
    }));
    responder(200, array_slice($lista, 0, (int) ($query['itensPorPagina'] ?? 10)));
}
if (preg_match('~^/cobrancas/v1/pix-qr/(\d+)(/devolucao)?$~', $caminho, $q)) {
    $item = &$estado['pix'][$q[1]];
    if (!$item) {
        responder(404);
    }
    if (!empty($q[2])) {
        if ($metodo !== 'PUT') {
            responder(405);
        }
        if ($item['status'] !== 'Pago') {
            erros(400, ['A cobrança não pode ser devolvida.']);
        }
        $item['status']       = 'ProcessandoDevolucao';
        $item['_devolver_em'] = time();
        responder(200, ['status' => 'ProcessandoDevolucao']);
    }
    if ($item['status'] === 'ProcessandoDevolucao' && time() >= ($item['_devolver_em'] ?? 0) + 1) {
        $item['status'] = 'Devolvido';
    }
    $saida = $item;
    unset($saida['_devolver_em']);
    responder(200, $saida);
}

/* ---------- Carnê ---------- */
if ($caminho === '/cobrancas/v1/carnes' && $metodo === 'POST') {
    $cliente = $corpo['cliente'] ?? [];
    $falta   = [];
    if (!preg_match('/^(\d{11}|\d{14})$/', $cliente['documento'] ?? '')) {
        $falta[] = 'Documento do cliente inválido.';
    }
    if (empty($cliente['telefone']['ddd']) || empty($cliente['telefone']['numero'])) {
        $falta[] = 'Telefone do cliente é obrigatório.';
    }
    if (!preg_match('/^\d{8}$/', $cliente['endereco']['cep'] ?? '')) {
        $falta[] = 'CEP inválido.';
    }
    foreach (['logradouro' => 45, 'bairro' => 15, 'cidade' => 100, 'uf' => 2] as $campo => $limite) {
        $valor = $cliente['endereco'][$campo] ?? '';
        if ($valor === '' || mb_strlen($valor) > $limite) {
            $falta[] = "Cliente.Endereco.$campo inválido.";
        }
    }
    if (!empty($corpo['carne']['notificarEmail'])) {
        $falta[] = "O campo 'notificarEmail' não possui equivalente no SaaS de carnês e não pode ser processado com segurança.";
    }
    $parcela = $corpo['carne']['parcelas'][0] ?? [];
    if (empty($parcela['vencimento']) || substr($parcela['vencimento'], 0, 10) < date('Y-m-d')) {
        $falta[] = 'Vencimento inválido.';
    }
    if ($falta) {
        erros(400, $falta);
    }
    $id = ++$estado['seq'];
    $estado['carne'][$id] = [
        'url' => 'https://boletos.mock/carne/' . $id, 'endereco' => $cliente['endereco'],
        'parcelas' => [[
            'numero' => 1, 'valor' => $parcela['valor'], 'vencimento' => $parcela['vencimento'],
            'linhaDigitavel' => '23790.00000 00000.000000 00000.000000 1 ' . str_pad((string) $id, 14, '0', STR_PAD_LEFT),
            'statusDescricao' => 'A VENCER', 'dataPagamento' => '0001-01-01T00:00:00', 'valorPagamento' => 0,
        ]],
    ];
    responder(200, ['id' => $id, 'boletos' => [[
        'valor' => number_format($parcela['valor'], 2, '.', ''), 'numeroParcela' => '1',
        'linhaDigitavel' => $estado['carne'][$id]['parcelas'][0]['linhaDigitavel'],
    ]]]);
}
if (preg_match('~^/cobrancas/v1/carnes/(\d+)$~', $caminho, $q)) {
    if (!isset($estado['carne'][$q[1]])) {
        responder(500, ['instance' => $caminho, 'status' => 500]);
    }
    if ($metodo === 'DELETE') {
        // Falha intermitente vista no sandbox e em produção em 23/12/2026; "_feito" = cancelou, mas respondeu erro
        if (in_array($estado['cenario'], ['cancelar500', 'cancelar500_feito'], true)) {
            if ($estado['cenario'] === 'cancelar500_feito') {
                $estado['carne'][$q[1]]['parcelas'][0]['statusDescricao'] = 'CANCELADO';
            }
            $estado['cenario'] = '';
            responder(500, ['instance' => $caminho, 'title' => 'An error occurred while processing your request.', 'status' => 500]);
        }
        $estado['carne'][$q[1]]['parcelas'][0]['statusDescricao'] = 'CANCELADO';
        responder(204);
    }
    responder(200, $estado['carne'][$q[1]]);
}

/* ---------- Cartão ---------- */
if ($caminho === '/vendas/v1/bandeiras') {
    responder(200, [['id' => 1, 'nome' => 'VISA'], ['id' => 3, 'nome' => 'MASTERCARD'], ['id' => 16, 'nome' => 'ELO']]);
}
if ($caminho === '/vendas/v1/vendas/parcelas') {
    $valor  = (float) ($query['valor'] ?? 0);
    $maximo = (int) ($query['parcelas'] ?? 1);
    $juros  = ($query['repassarTaxas'] ?? 'false') === 'true';
    $linhas = [];
    for ($n = 1; $n <= $maximo; $n++) {
        $total    = $juros && $n > 1 ? $valor * (1 + 0.02 * $n) : $valor;
        $linhas[] = ['numeroParcela' => $n, 'valorParcelamento' => number_format($total / $n, 2, '.', $total / $n >= 1000 ? ',' : '')];
    }
    responder(200, $linhas);
}
function problema($status, $detalhe, $codigo = null)
{
    responder($status, array_filter(['status' => $status, 'title' => 'Erro', 'detail' => $detalhe, 'code' => $codigo]));
}
if ($caminho === '/vendas/v1/vendas' && $metodo === 'POST') {
    $cenario           = $estado['cenario'];
    $estado['cenario'] = '';
    $referencia        = $_SERVER['HTTP_IDEMPOTENCY_KEY'] ?? '';
    $estado['chaves'][] = $referencia;

    if ($cenario === 'pci') {
        problema(403, 'Use o SDK para tokenizar o cartão ou solicite a liberação de dados abertos em Desenvolvedores > Chaves de API.', 'PCI_APPROVAL_REQUIRED');
    }
    if ($cenario === 'chave') {
        problema(401, 'Chave inválida.');
    }
    if ($cenario === 'limite') {
        problema(429, 'Aguarde.');
    }
    if ($referencia !== '' && !preg_match('/^[0-9a-f]{8}(-[0-9a-f]{4}){3}-[0-9a-f]{12}$/i', $referencia)) {
        erros(400, ['Idempotency-Key deve ser um UUID.']);
    }
    if ($cenario === 'preparacao') {
        responder(201, ['referencia' => $referencia, 'expiraEm' => date('c', time() + 600), 'valor' => $corpo['pagamento']['valor'], 'parcelas' => $corpo['pagamento']['parcelas']]);
    }
    foreach ($estado['venda'] as $v) {
        if ($referencia !== '' && $v['referencia'] === $referencia) {
            if ($v['pagamento'] != $corpo['pagamento']) {
                problema(409, 'Chave já utilizada com dados diferentes.');
            }
            responder(200, $v);
        }
    }

    $numero = $corpo['cartaoCredito']['numeroCartao'] ?? '';
    if (!preg_match('~^\d{2}/\d{4}$~', $corpo['cartaoCredito']['dataExpiracao'] ?? '') || empty($corpo['comprador']['telefone']['ddd'])) {
        erros(400, ['Dados da venda inválidos.']);
    }
    if ($numero === '4000000000000002') {
        erros(400, ['Transação não autorizada pelo emissor.']);
    }
    if ($numero === '5555555555554444') {
        responder(500, ['title' => 'An error occurred while processing your request.', 'status' => 500]);
    }

    $id    = ++$estado['seq'];
    $venda = [
        'id' => $id, 'status' => $cenario === 'processando' ? 'Processando' : 'Autorizada', 'referencia' => $referencia ?: null,
        'codigoTransacao' => 'CT' . $id, 'codigoAutorizacao' => 'AUT' . $id,
        'comprador' => $corpo['comprador'], 'pagamento' => $corpo['pagamento'],
        'cartaoCredito' => ['bandeira' => 'VISA', 'numeroCartao' => substr($numero, 0, 6) . '******' . substr($numero, -4), 'titular' => 'TITULAR'],
    ];
    if ($cenario === 'valor') {
        $venda['pagamento']['valor'] = round($venda['pagamento']['valor'] - 1, 2);
    } elseif ($cenario === 'parcelas') {
        $venda['pagamento']['parcelas']++;
    } elseif ($cenario === 'referencia') {
        $venda['referencia'] = '00000000-0000-4000-8000-000000000000';
    }
    $estado['venda'][$id] = $venda;

    if ($cenario === '408') {
        problema(408, 'Tempo esgotado.');
    }
    if ($cenario === '409') {
        problema(409, 'Tentativa em registro; preserve a chave e consulte o pagamento.');
    }
    if ($cenario === '500_registrada') {
        problema(500, 'Erro interno.');
    }
    if ($cenario === 'sem_status') {
        unset($venda['status']);
    }
    responder(200, $venda);
}
if ($caminho === '/vendas/v1/vendas' && $metodo === 'GET') {
    foreach ($estado['venda'] as $v) {
        if (($query['referencia'] ?? '') !== '' && $v['referencia'] === $query['referencia']) {
            responder(200, $v);
        }
    }
    empty($query['referencia']) ? responder(200, array_values($estado['venda'])) : problema(404, 'Venda não encontrada.');
}
if (preg_match('~^/vendas/v1/vendas/(\d+)$~', $caminho, $q) && $metodo === 'GET') {
    isset($estado['venda'][$q[1]]) ? responder(200, $estado['venda'][$q[1]]) : problema(404, 'Venda não encontrada.');
}
if (preg_match('~^/vendas/v1/vendas/(\d+)/devolucao$~', $caminho, $q) && $metodo === 'PUT') {
    if (!isset($estado['venda'][$q[1]])) {
        responder(404);
    }
    if (strlen($corpo['descricao'] ?? '') < 10 || ($corpo['motivo'] ?? '') === '') {
        erros(400, ['Descrição da devolução inválida.']);
    }
    $estado['venda'][$q[1]]['status'] = 'Estornada';
    responder(202);
}

/* ---------- Webhooks (somente leitura) ---------- */
if ($caminho === '/cobrancas/v1/webhooks' && $metodo === 'GET') {
    responder(200, [['id' => 1, 'url' => 'https://site.mock/webhook', 'tipoEvento' => 'PAGAMENTO_PIX', 'estabelecimento' => ['matricula' => '10001', 'nome' => 'LOJA EXEMPLO']]]);
}

responder(404, ['title' => 'Not Found', 'instance' => $caminho]);
