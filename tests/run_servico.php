<?php
/**
 * Testes do serviço e do modelo (cobrança, conciliação e baixa), com o CodeIgniter do Perfex sobre SQLite em memória e
 * a API simulada. Nada é lido ou gravado no Perfex indicado, além das classes de banco de system/database.
 *
 * SERVELOJA_PERFEX=/caminho/do/perfex SERVELOJA_MOCK_URL=http://127.0.0.1:8098 php tests/run_servico.php
 */
error_reporting(E_ALL & ~E_DEPRECATED);
$perfex = rtrim((string) getenv('SERVELOJA_PERFEX'), '/');
$mock   = rtrim((string) getenv('SERVELOJA_MOCK_URL'), '/');
if (!is_file($perfex . '/system/database/DB.php') || $mock === '') {
    exit("Defina SERVELOJA_PERFEX (raiz do Perfex) e SERVELOJA_MOCK_URL (API simulada).\n");
}
define('BASEPATH', $perfex . '/system/');
define('APPPATH', $perfex . '/application/');
define('ENVIRONMENT', 'testing');

/* ----------------------------- Perfex mínimo ----------------------------- */
function log_message($nivel, $msg) {}
function show_error($msg) { throw new RuntimeException(is_array($msg) ? implode(' ', $msg) : $msg); }
function e($v) { return htmlspecialchars((string) $v, ENT_QUOTES); }
function is_cli() { return false; }
function is_php($v) { return version_compare(PHP_VERSION, $v, '>='); }
function &get_instance() { return $GLOBALS['CI']; }
function db_prefix() { return 'tbl'; }
function _l($chave, $p = '') { return $chave; }
function _dt($d) { return $d; }
function app_format_money($v, $m) { return 'R$ ' . number_format($v, 2, ',', '.'); }
function format_invoice_number($id) { return 'FAT-' . $id; }
function get_option($o) { return 'Empresa'; }
function is_staff_logged_in() { return false; }
function get_staff_user_id() { return 1; }
function log_activity($m) { $GLOBALS['log'][] = $m; }
function get_invoice_total_left_to_pay($id, $total = null)
{
    $CI = &get_instance();

    return round(300 - (float) $CI->db->select_sum('amount')->where('invoiceid', $id)->get('tblinvoicepaymentrecords')->row()->amount, 2);
}
// Mesma regra do Perfex; o original compara com ' ', que só o MySQL trata como vazio
function get_sql_select_client_company($as = 'company') { return "CASE tblclients.company WHEN '' THEN (SELECT firstname || ' ' || lastname FROM tblcontacts WHERE userid = tblclients.userid and is_primary = 1) ELSE tblclients.company END as " . $as; }
class App_Model { public function __get($n) { return get_instance()->$n; } public function __construct() {} }
class Invoices_model { const STATUS_PAID = 2; public function get($id) { return (object) ['id' => $id, 'status' => get_invoice_total_left_to_pay($id) <= 0 ? 2 : 1]; } }
class Payments_teste
{
    public function get($id) { return get_instance()->db->where('id', $id)->get('tblinvoicepaymentrecords')->row(); }
    public function delete($id) { return get_instance()->db->where('id', $id)->delete('tblinvoicepaymentrecords'); }
}
class Gateway_teste
{
    public $opcoes = ['cartao_max_parcelas' => '3', 'cartao_repassar_juros' => '0', 'pix_validade_horas' => '24', 'boleto_notificar_email' => '1'];
    public function getSetting($n) { return $this->opcoes[$n] ?? ''; }
    public function decryptSetting($n) { return 'chave-teste'; }
    public function getId() { return 'serveloja'; }
    public function addPayment($d)
    {
        return get_instance()->db->insert('tblinvoicepaymentrecords', ['invoiceid' => $d['invoiceid'], 'amount' => $d['amount'],
            'paymentmode' => 'serveloja', 'transactionid' => $d['transactionid'], 'note' => $d['note'], 'date' => date('Y-m-d')]);
    }
}

require BASEPATH . 'database/DB.php';
require __DIR__ . '/../serveloja/libraries/Serveloja_util.php';
require __DIR__ . '/../serveloja/libraries/Serveloja_api.php';
require __DIR__ . '/../serveloja/models/Serveloja_transacoes_model.php';
require __DIR__ . '/../serveloja/libraries/Serveloja_service.php';
define('SERVELOJA_API_BASE', $mock);

$db = DB(['dbdriver' => 'sqlite3', 'database' => ':memory:', 'dbprefix' => '', 'db_debug' => true, 'char_set' => 'utf8', 'dbcollat' => '', 'cache_on' => false, 'pconnect' => false], true);
$travas = ['negar' => ''];
$db->conn_id->createFunction('GET_LOCK', function ($nome) use (&$travas) { return $travas['negar'] !== '' && strpos($nome, $travas['negar']) === 0 ? 0 : 1; });
$db->conn_id->createFunction('RELEASE_LOCK', function () { return 1; });
$db->query('CREATE TABLE tblinvoicepaymentrecords (id INTEGER PRIMARY KEY, invoiceid INT, amount REAL, paymentmode TEXT, transactionid TEXT, note TEXT, date TEXT)');
$db->query('CREATE TABLE tblcontacts (id INTEGER PRIMARY KEY, userid INT, is_primary INT, firstname TEXT, lastname TEXT, email TEXT, phonenumber TEXT)');
$db->query("INSERT INTO tblcontacts VALUES (1, 1, 1, 'Maria', 'Silva', 'maria@exemplo.com', '79991234567')");
$db->query('CREATE TABLE tblserveloja_eventos (id INTEGER PRIMARY KEY, transacao_id INT, origem TEXT, descricao TEXT, dados TEXT, ip TEXT, staff_id INT, created_at TEXT)');
$db->query('CREATE TABLE tblserveloja_transacoes (id INTEGER PRIMARY KEY, invoice_id INT, metodo TEXT, serveloja_id TEXT, venda_id TEXT, txid TEXT, valor REAL,
    valor_pago REAL, status TEXT, status_api TEXT, codigo_pix TEXT, qrcode TEXT, linha_digitavel TEXT, url_pagamento TEXT, vencimento TEXT, expira_em TEXT,
    parcelas INT, cartao_bandeira TEXT, cartao_final TEXT, pagador_nome TEXT, pagador_documento TEXT, pagador_email TEXT, pagador_terceiro INT DEFAULT 0,
    payment_record_id INT, idempotencia TEXT UNIQUE, erro TEXT, staff_id INT, pago_em TEXT, estornado_em TEXT, estornado_por INT, consultado_em TEXT,
    created_at TEXT, updated_at TEXT)');

$CI                    = new stdClass();
$CI->db                = $db;
$CI->load              = new class { public function model($m) {} public function library($l) {} };
$CI->input             = new class { public function ip_address() { return '203.0.113.9'; } };
$CI->invoices_model    = new Invoices_model();
$CI->payments_model    = new Payments_teste();
$CI->serveloja_gateway = new Gateway_teste();
$CI->serveloja_transacoes_model = new Serveloja_transacoes_model();
$modelo  = $CI->serveloja_transacoes_model;
$servico = new Serveloja_service();

/* ----------------------------- Auxiliares ----------------------------- */
$falhas = $total = 0;
$log    = [];
function igual($esperado, $obtido, $nome)
{
    global $falhas, $total;
    $total++;
    if ($esperado !== $obtido) {
        $falhas++;
        echo "FALHOU: $nome (esperado " . var_export($esperado, true) . ', obtido ' . var_export($obtido, true) . ")\n";
    }
}
function mock($caminho, $post = true)
{
    return json_decode(file_get_contents($GLOBALS['mock'] . '/__mock/' . $caminho, false, stream_context_create(['http' => ['method' => $post ? 'POST' : 'GET', 'content' => '']])), true);
}
function limpar()
{
    foreach (['tblinvoicepaymentrecords', 'tblserveloja_eventos', 'tblserveloja_transacoes'] as $t) {
        $GLOBALS['db']->query('DELETE FROM ' . $t);
    }
    mock('estado');
    $GLOBALS['log'] = [];
}
function pagamentos() { return array_map('floatval', array_column($GLOBALS['db']->order_by('id')->get('tblinvoicepaymentrecords')->result_array(), 'amount')); }
function ultima() { return $GLOBALS['db']->order_by('id', 'desc')->limit(1)->get('tblserveloja_transacoes')->row(); }
function mudar($id, $campos) { $GLOBALS['db']->where('id', $id)->update('tblserveloja_transacoes', $campos); }
function ha($segundos) { return date('Y-m-d H:i:s', time() - $segundos); }
function vendas_feitas() { return count(mock('log', false)['venda']); }
function pagar($cenario = '', $numero = '4111111111111111', $parcelas = 1)
{
    if ($cenario !== '') {
        mock('cenario/' . $cenario);
    }
    try {
        $GLOBALS['servico']->pagar_cartao($GLOBALS['fatura'], 300, $GLOBALS['pagador'], ['numero' => $numero, 'titular' => 'MARIA SILVA', 'validade' => '12/2032', 'cvv' => '123', 'parcelas' => $parcelas]);

        return 'pago';
    } catch (Serveloja_api_exception $e) {
        return strtok($e->getMessage(), ' ');
    }
}
$fatura  = (object) ['id' => 7, 'total' => 300, 'currency_name' => 'BRL', 'duedate' => date('Y-m-d', time() + 86400 * 5), 'clientid' => 1];
$pagador = ['nome' => 'Maria Silva', 'documento' => '52998224725', 'email' => 'maria@exemplo.com', 'telefone' => '79991234567', 'nascimento' => '',
    'endereco' => ['cep' => '49000000', 'logradouro' => 'Rua A', 'numero' => '1', 'bairro' => 'Centro', 'complemento' => '', 'cidade' => 'Aracaju', 'uf' => 'SE'], 'faltando' => ['pix' => [], 'boleto' => [], 'cartao' => []]];

/* ----------------------------- Cartão ----------------------------- */
limpar();
igual('pago', pagar('', '4111111111111111', 3), 'autorizada: paga');
igual([300.0], pagamentos(), 'autorizada: uma baixa');
$tx = ultima();
igual(true, Serveloja_util::uuid_valido($tx->idempotencia), 'chave gravada e um uuid');
igual([$tx->idempotencia], mock('log', false)['chaves'], 'Idempotency-Key enviada = gravada');
$servico->conciliar($tx, 'cron');
igual([300.0], pagamentos(), 'conciliar venda paga nao duplica');
igual(false, strpos(json_encode($db->get('tblserveloja_eventos')->result_array()), '4111111111111111'), 'numero do cartao fora do historico');

foreach (['408', '409', '500_registrada'] as $c) {
    limpar();
    igual('pago', pagar($c), "$c com venda feita: recuperada pela referencia");
    igual([300.0], pagamentos(), "$c: uma baixa");
    igual(1, vendas_feitas(), "$c: uma cobranca");
}
limpar();
igual('pago', pagar('sem_status'), 'resposta sem status: confirmada pela consulta');

foreach (['processando', 'valor', 'parcelas', 'referencia', 'preparacao'] as $c) {
    limpar();
    igual('serveloja_cartao_incerto', pagar($c), "$c: nao confirma");
    igual([], pagamentos(), "$c: sem baixa");
    igual('incerto', ultima()->status, "$c: a conferir");
    igual('serveloja_cartao_incerto_bloqueio', pagar(), "$c: nova tentativa bloqueada");
}

limpar();
pagar('processando');
$tx = ultima();
igual([], $modelo->para_conciliar(), 'cartao recem-enviado espera 2 minutos');
mudar($tx->id, ['created_at' => ha(600), 'consultado_em' => ha(400)]);
$servico->conciliar_pendentes();
igual([], pagamentos(), 'cron: ainda processando, sem baixa');
mock('situacao/venda/' . $tx->serveloja_id . '/Autorizada');
mudar($tx->id, ['consultado_em' => ha(400)]);
$servico->conciliar_pendentes();
$servico->conciliar_pendentes();
igual([300.0], pagamentos(), 'cron: autorizada depois, uma baixa');

limpar();
igual('serveloja_cartao_incerto', pagar('', '5555555555554444'), 'erro 500 sem venda: incerto');
igual([], pagamentos(), 'erro 500 sem venda: sem baixa');
igual('recusado', $servico->resolver_incerto(ultima(), false)->status, 'admin: nao houve cobranca');

limpar();
pagar('processando');
mock('situacao/venda/' . ultima()->serveloja_id . '/Autorizada');
igual('pago', $servico->resolver_incerto(ultima(), false)->status, 'admin diz que nao cobrou, mas a venda esta autorizada: paga');

limpar();
igual('serveloja_cartao_recusado', pagar('', '4000000000000002'), 'recusa do emissor');
igual('recusado', ultima()->status, 'recusa: status');
igual('pago', pagar(), 'recusa libera nova tentativa');
$chaves = mock('log', false)['chaves'];
igual(2, count(array_unique($chaves)), 'nova tentativa usa outra chave');

foreach (['pci', 'chave', 'limite'] as $c) {
    limpar();
    igual('serveloja_cartao_indisponivel', pagar($c), "$c: indisponivel, nao recusado");
    igual('erro', ultima()->status, "$c: status erro");
    igual(0, $modelo->recusas_cartao_por_ip('203.0.113.9', 3600), "$c: nao conta no limite por IP");
    igual(1, count($log), "$c: administrador avisado");
}

// Tentativa anterior à 2.3.4: chave sem hífens, nunca enviada
limpar();
$antiga = $modelo->criar(['invoice_id' => 7, 'metodo' => 'cartao', 'valor' => 300, 'valor_pago' => 300, 'parcelas' => 1, 'status' => 'incerto', 'idempotencia' => bin2hex(random_bytes(16)), 'created_at' => ha(3600)]);
igual([], $modelo->para_conciliar(), 'cartao antigo fora do cron');
igual('pago', $servico->resolver_incerto($antiga, true, '999')->status, 'cartao antigo: conferencia manual preservada');
igual([300.0], pagamentos(), 'cartao antigo: baixa');

/* ----------------------------- Trava ----------------------------- */
limpar();
$pix = $servico->criar_pix($fatura, 300, $pagador);
mock('pagar/pix/' . $pix->serveloja_id);
$travas['negar'] = 'serveloja_tx_';
igual('pendente', $servico->conciliar($pix)->status, 'sem a trava: nada muda');
igual([], pagamentos(), 'sem a trava: sem baixa');
$travas['negar'] = '';
igual('pago', $servico->conciliar($pix)->status, 'com a trava: paga');
$servico->conciliar($modelo->get($pix->id));
igual([300.0], pagamentos(), 'pix: uma baixa');

/* ----------------------------- Pix ----------------------------- */
limpar();
$pix = $servico->criar_pix($fatura, 300, $pagador);
igual('pendente', $servico->conciliar($pix)->status, 'pix pendente');
mock('situacao/pix/' . $pix->serveloja_id . '/Expirado');
$pix = $servico->conciliar($pix);
igual('expirado', $pix->status, 'pix expirado');
mudar($pix->id, ['expira_em' => ha(3600), 'consultado_em' => ha(700)]);
igual(1, count($modelo->para_conciliar()), 'pix expirado ha 1 h continua na fila');
mock('pagar/pix/' . $pix->serveloja_id);
$servico->conciliar_pendentes();
igual('pago', $modelo->get($pix->id)->status, 'pix expirado e depois pago');
igual([300.0], pagamentos(), 'pix expirado e depois pago: uma baixa');
mudar($pix->id, ['status' => 'expirado', 'expira_em' => ha(25 * 3600), 'consultado_em' => ha(700)]);
igual([], $modelo->para_conciliar(), 'pix expirado ha 25 h sai da fila');

limpar();
$pix = $servico->criar_pix($fatura, 300, $pagador);
mock('pagar/pix/' . $pix->serveloja_id);
$pix = $servico->conciliar($pix);
mudar($pix->id, ['created_at' => ha(40 * 86400)]);
$pix = $servico->estornar($modelo->get($pix->id));
igual('estorno_solicitado', $pix->status, 'devolucao pedida');
igual([300.0], pagamentos(), 'devolucao pedida: pagamento mantido ate confirmar');
mudar($pix->id, ['consultado_em' => ha(200)]);
sleep(2);
$servico->conciliar_pendentes();
igual('estornado', $modelo->get($pix->id)->status, 'devolucao de pix com 40 dias concluida pelo cron');
igual([], pagamentos(), 'devolucao confirmada: pagamento removido');
mudar($pix->id, ['status' => 'pendente', 'consultado_em' => null]);
igual([], $modelo->para_conciliar(), 'pix pendente com 40 dias fora da fila');

/* ----------------------------- Boleto ----------------------------- */
foreach (['' => [300.0, 'pago'], '?valor=120.5' => [120.5, 'pago'], '?situacao=' . rawurlencode('NÃO PAGO') => [null, 'pendente'], '?situacao=PAGO%20PARCIAL&valor=50' => [null, 'pendente']] as $q => $esperado) {
    limpar();
    $boleto = $servico->criar_boleto($fatura, 300, $pagador);
    igual('pendente', $servico->conciliar($boleto)->status, 'boleto a vencer');
    mock('pagar/boleto/' . $boleto->serveloja_id . $q);
    mudar($boleto->id, ['consultado_em' => ha(3600)]);
    $servico->conciliar_pendentes();
    igual($esperado[1], $modelo->get($boleto->id)->status, "boleto [$q]: status");
    igual($esperado[0] === null ? [] : [$esperado[0]], pagamentos(), "boleto [$q]: baixa");
}

// Cancelamento do boleto que sobra na fatura paga
$sobra = function ($cenario) use ($servico, $fatura, $pagador, $modelo) {
    limpar();
    $boleto = $servico->criar_boleto($fatura, 300, $pagador);
    $pix    = $servico->criar_pix($fatura, 300, $pagador);
    mock('pagar/pix/' . $pix->serveloja_id);
    if ($cenario !== '') {
        mock('cenario/' . $cenario);
    }
    $servico->conciliar($pix, 'cliente');

    return $modelo->get($boleto->id);
};
// Passa o tempo desde a última falha e roda o cron
$cron = function ($id, $falha, $cenario = '') use ($db, $servico, $modelo) {
    mudar($id, ['consultado_em' => ha(3600)]);
    $db->where('transacao_id', $id)->like('descricao', 'Não foi possível', 'after')->update('tblserveloja_eventos', ['created_at' => ha($falha)]);
    mock('cenario/' . ($cenario ?: 'nenhum'));
    $servico->conciliar_pendentes();

    return $modelo->get($id);
};
$falhas_de = function ($b) use ($modelo) { return $modelo->falhas_cancelamento($b->id)['total']; };
igual('cancelado', $sobra('')->status, 'fatura paga por pix: boleto cancelado');
$b = $sobra('cancelar500');
igual(['pendente', 'serveloja_boleto_sobrando', 1], [$b->status, $b->erro, $falhas_de($b)], 'cancelamento falhou: boleto aberto com aviso');
$b = $cron($b->id, 600);
igual(['pendente', 'serveloja_boleto_sobrando', 1], [$b->status, $b->erro, $falhas_de($b)], 'antes de 30 min nao repete e mantem o aviso');
$b = $cron($b->id, 1800, 'cancelar500');
igual(['pendente', 2], [$b->status, $falhas_de($b)], 'apos 30 min repete');
igual(2, $falhas_de($cron($b->id, 1900)), 'segunda espera e de 1 h');
$b = $cron($b->id, 3600);
igual(['cancelado', null, [300.0]], [$b->status, $b->erro, pagamentos()], 'repeticao cancela e nao mexe na baixa');
$b = $cron($sobra('cancelar500_feito')->id, 60);
igual(['cancelado', null], [$b->status, $b->erro], 'cancelou mas respondeu erro: a consulta resolve');
$b = $sobra('cancelar500');
for ($i = 0; $i < 9; $i++) {
    $modelo->evento($b->id, 'sistema', Serveloja_transacoes_model::FALHA_CANCELAMENTO . ': teste');
}
$b = $cron($b->id, 90000);
igual(['pendente', 'serveloja_boleto_sobrando_limite', 10], [$b->status, $b->erro, $falhas_de($b)], 'para depois de 10 tentativas');
$b = $sobra('cancelar500');
mock('pagar/boleto/' . $b->serveloja_id);
$b = $cron($b->id, 7200);
igual(['pago', [300.0, 300.0], true], [$b->status, pagamentos(), strpos((string) $b->erro, 'duplicidade') !== false], 'boleto pago nesse meio tempo: registra com alerta, nao cancela');

// Fatura baixada à mão e fatura em aberto: o cron não cancela
foreach ([true, false] as $manual) {
    limpar();
    $b = $servico->criar_boleto($fatura, 300, $pagador);
    if ($manual) {
        $db->insert('tblinvoicepaymentrecords', ['invoiceid' => $b->invoice_id, 'amount' => 300, 'paymentmode' => '1']);
    }
    mudar($b->id, ['consultado_em' => ha(3600)]);
    $servico->conciliar_pendentes();
    igual(['pendente', null], [$modelo->get($b->id)->status, $modelo->get($b->id)->erro], $manual ? 'baixa manual: boleto fica' : 'fatura em aberto: boleto fica');
}

// Botão Cancelar boleto
$cancelar = function ($cenario, $b) use ($servico) {
    mock('cenario/' . $cenario);
    try {
        return $servico->cancelar($b)->status;
    } catch (Serveloja_api_exception $e) {
        return $e->getMessage();
    }
};
igual('cancelado', $cancelar('nenhum', $b), 'botao: cancela');
limpar();
$b = $servico->criar_boleto($fatura, 300, $pagador);
igual('serveloja_cancelar_falhou (HTTP 500 — Erro na Serveloja.)', $cancelar('cancelar500', $b), 'botao: fatura em aberto, pede para tentar de novo');
igual(['pendente', null], [$modelo->get($b->id)->status, $modelo->get($b->id)->erro], 'botao: boleto continua aberto');
igual('cancelado', $cancelar('cancelar500_feito', $b), 'botao: ja estava cancelado');
$b = $sobra('cancelar500');
igual('serveloja_cancelar_falhou_repete (HTTP 500 — Erro na Serveloja.)', $cancelar('cancelar500', $b), 'botao: fatura paga, avisa que o CRM repete');
igual('serveloja_boleto_sobrando', $modelo->get($b->id)->erro, 'botao: aviso mantido na lista');
foreach (['serveloja_cancelar_falhou', 'serveloja_cancelar_falhou_repete', 'serveloja_boleto_sobrando', 'serveloja_boleto_sobrando_limite'] as $chave) {
    igual(2, count(array_filter(['portuguese_br', 'english'], function ($i) use ($chave) { return strpos(file_get_contents(__DIR__ . "/../serveloja/language/$i/serveloja_lang.php"), "['$chave']") !== false; })), "texto $chave nos dois idiomas");
}

// Endereço: cadastro do cliente, formulário e limites da API
limpar();
$cadastro = function ($campos) use ($fatura) {
    $f         = clone $fatura;
    $f->client = (object) ($campos + ['vat' => '52998224725', 'company' => 'Maria', 'phonenumber' => '', 'zip' => '49000-000', 'address' => 'Avenida Tal, Loteamento Tal', 'city' => '', 'state' => '']);

    return $f;
};
$form = ['numero' => '10', 'bairro' => 'Zona de Expansão (Aruana)'];
igual(['cidade', 'uf'], $servico->pagador($cadastro([]), $form)['faltando']['boleto'], 'sem cidade e UF no cadastro: pedidas');
igual(['uf'], $servico->pagador($cadastro(['city' => 'Aracaju', 'state' => 'Nordeste']), $form)['faltando']['boleto'], 'estado nao reconhecido: pedido');
igual([], $servico->pagador($cadastro([]), [])['faltando']['pix'], 'pix nao pede endereco');
$p = $servico->pagador($cadastro(['city' => 'São Cristóvão', 'state' => 'Sergipe']), $form);
igual([], $p['faltando']['boleto'], 'cidade e estado do cadastro');
$boleto = $servico->criar_boleto($cadastro([]), 300, $p);
$end    = array_values(mock('log', false)['carne'])[0]['endereco'];
igual(['Sao Cristovao', 'SE'], [$end['cidade'], $end['uf']], 'cidade e UF enviadas');
igual([true, true], [strlen($end['logradouro']) <= 45, strlen($end['bairro']) <= 15], 'rua e bairro dentro do limite');
igual([true, true], [strpos((string) $boleto->url_pagamento, 'https://') === 0, $boleto->linha_digitavel !== null], 'link e linha digitavel gravados');
mudar($boleto->id, ['url_pagamento' => null]);
igual(true, (bool) $servico->conciliar($modelo->get($boleto->id))->url_pagamento, 'link que faltou entra na consulta');
$aju = ['city' => 'Aracaju', 'state' => 'SE'];
$p   = $servico->pagador($cadastro($aju + ['address' => 'Rua das Flores – Centro 320']), []);
igual([[], []], [$p['faltando']['boleto'], $p['opcionais']['boleto']], 'endereco completo: nada a pedir');
igual(['Rua das Flores', '320', 'Centro'], [$p['endereco']['logradouro'], $p['endereco']['numero'], $p['endereco']['bairro']], 'endereco separado');
$p = $servico->pagador($cadastro($aju + ['address' => 'Rua Tal, 10 - Centro']), ['bairro' => 'Luzia', 'numero' => '99']);
igual(['99', 'Luzia'], [$p['endereco']['numero'], $p['endereco']['bairro']], 'digitado vale mais que o cadastro');
$p = $servico->pagador($cadastro($aju + ['address' => 'Rua Tal, 10, bloco B, apto 101']), []);
igual([['bairro'], ['numero'], 'Rua Tal, 10, bloco B, apto 101'], [$p['faltando']['boleto'], $p['opcionais']['boleto'], $p['endereco']['logradouro']], 'formato duvidoso: pergunta e nao mexe no endereco');
igual(['bairro', 'cidade'], $servico->pagador($cadastro(['state' => 'SE', 'address' => 'Rua Tal, 10 - Itabaiana']), [])['faltando']['boleto'], 'sem cidade no cadastro: bairro e cidade perguntados');
limpar();
$p = $servico->pagador($cadastro($aju + ['address' => 'Rua Tal - Centro']), []);
igual('pendente', $servico->criar_boleto($cadastro([]), 300, $p)->status, 'boleto sem numero e emitido');
$t = $servico->pagador($cadastro(['city' => 'Aracaju', 'state' => 'SE']), ['nome' => 'Ana Lima', 'documento' => '52998224725'], true);
igual(true, in_array('cidade', $t['faltando']['boleto'], true) && in_array('uf', $t['faltando']['boleto'], true), 'outra pessoa: cidade e UF nao vem do cadastro');

// Todo campo pedido tem definição no formulário e texto
$lang = [];
require __DIR__ . '/../serveloja/language/portuguese_br/serveloja_lang.php';
foreach (array_unique(array_merge(...array_values(Serveloja_service::CAMPOS_TERCEIRO), ...array_values(Serveloja_service::CAMPOS_OBRIGATORIOS))) as $campo) {
    $html = (function ($faltando, $prefixo, $nomear, $opcionais = []) {
        ob_start();
        require __DIR__ . '/../serveloja/views/pagamento/_campos_pagador.php';

        return ob_get_clean();
    })([$campo], 't', false);
    igual(true, isset($lang['serveloja_campo_' . $campo]) && strpos($html, 'data-campo="' . $campo . '"') !== false && strpos($html, 'Warning') === false, "campo $campo no formulario");
}

$html = (function ($faltando, $opcionais, $prefixo, $nomear) {
    ob_start();
    require __DIR__ . '/../serveloja/views/pagamento/_campos_pagador.php';

    return ob_get_clean();
})(['bairro'], ['numero'], 't', false);
igual([1, true, true], [substr_count($html, ' required>'), strpos($html, 'numero') < strpos($html, 'bairro'), isset($lang['serveloja_campo_opcional'])], 'numero opcional, antes do bairro');

/* ----------------------------- Histórico ----------------------------- */
$r = json_encode($servico->resumo(['documento' => '52998224725', 'email' => 'maria@exemplo.com', 'errors' => ['x']]));
igual(false, strpos($r, '52998224725') !== false || strpos($r, 'maria@') !== false, 'resumo sem dados pessoais');

/* ----------------------------- Lista do painel ----------------------------- */
limpar();
$db->query('CREATE TABLE tblclients (userid INT, company TEXT)');
$db->query('CREATE TABLE tblinvoices (id INT, clientid INT)');
$db->query("INSERT INTO tblclients VALUES (1, ''), (2, 'Empresa Tal'), (3, '')");
$db->query('INSERT INTO tblinvoices VALUES (10, 1), (20, 2), (30, 3)');
foreach ([10, 20, 30, 40] as $fatura_id) {
    $modelo->criar(['invoice_id' => $fatura_id, 'metodo' => $fatura_id === 20 ? 'pix' : 'boleto', 'valor' => 5]);
}
igual([null, null, 'Empresa Tal', 'Maria Silva'], array_column($modelo->listar([]), 'company'), 'lista: empresa, contato principal ou nada');
igual([null, '3', '2', '1'], array_map(function ($l) { return $l->clientid === null ? null : (string) $l->clientid; }, $modelo->listar([])), 'lista: cliente de cada transacao');
igual(['Maria Silva'], array_column($modelo->listar(['invoice_id' => 10, 'metodo' => 'boleto', 'status' => 'pendente']), 'company'), 'lista com filtros');
igual([1, 4], [count($modelo->listar([], 1, 1)), $modelo->contar([])], 'lista paginada');

echo ($falhas ? "FALHAS: $falhas de $total\n" : "OK: $total verificações\n");
exit($falhas ? 1 : 0);
