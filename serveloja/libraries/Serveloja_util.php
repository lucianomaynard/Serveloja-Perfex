<?php

defined('BASEPATH') or exit('No direct script access allowed');

/**
 * Funções puras (sem Perfex/banco/API), testadas em tests/run_tests.php:
 * documentos, telefone, cartão, valores, datas e o mapeamento dos status da Serveloja para os status do módulo.
 */
class Serveloja_util
{
    // Status locais das transações
    const PENDENTE           = 'pendente';
    const PAGO               = 'pago';
    const EXPIRADO           = 'expirado';
    const CANCELADO          = 'cancelado';
    const RECUSADO           = 'recusado';
    const ESTORNO_SOLICITADO = 'estorno_solicitado';
    const ESTORNADO          = 'estornado';
    const ERRO               = 'erro';
    // Cartão: a API não respondeu (a venda pode ter sido feita); conferir no portal antes de cobrar de novo
    const INCERTO            = 'incerto';

    const METODOS = ['pix', 'boleto', 'cartao'];

    // Único status de venda que confirma o pagamento com cartão
    const VENDA_AUTORIZADA = 'Autorizada';

    // A API pode passar um Pix de Expirado para Pago quando o banco confirma depois do vencimento
    const PIX_HORAS_APOS_EXPIRAR = 24;

    /**
     * UUID v4: a Idempotency-Key de cada tentativa.
     */
    public static function uuid()
    {
        $b    = random_bytes(16);
        $b[6] = chr((ord($b[6]) & 0x0f) | 0x40);
        $b[8] = chr((ord($b[8]) & 0x3f) | 0x80);

        return vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split(bin2hex($b), 4));
    }

    /**
     * false nas tentativas anteriores à 2.3.4, cuja chave (sem hífens) nunca foi enviada à Serveloja.
     */
    public static function uuid_valido($valor)
    {
        return (bool) preg_match('/^[0-9a-f]{8}(-[0-9a-f]{4}){3}-[0-9a-f]{12}$/i', (string) $valor);
    }

    public static function digitos($valor)
    {
        return preg_replace('/\D+/', '', (string) $valor);
    }

    public static function cpf_valido($cpf)
    {
        $cpf = self::digitos($cpf);
        if (strlen($cpf) !== 11 || preg_match('/^(\d)\1{10}$/', $cpf)) {
            return false;
        }
        for ($t = 9; $t < 11; $t++) {
            $soma = 0;
            for ($i = 0; $i < $t; $i++) {
                $soma += (int) $cpf[$i] * (($t + 1) - $i);
            }
            $digito = ((10 * $soma) % 11) % 10;
            if ((int) $cpf[$t] !== $digito) {
                return false;
            }
        }

        return true;
    }

    public static function cnpj_valido($cnpj)
    {
        $cnpj = self::digitos($cnpj);
        if (strlen($cnpj) !== 14 || preg_match('/^(\d)\1{13}$/', $cnpj)) {
            return false;
        }
        $pesos = [[5, 4, 3, 2, 9, 8, 7, 6, 5, 4, 3, 2], [6, 5, 4, 3, 2, 9, 8, 7, 6, 5, 4, 3, 2]];
        foreach ([12, 13] as $n => $posicao) {
            $soma = 0;
            for ($i = 0; $i < $posicao; $i++) {
                $soma += (int) $cnpj[$i] * $pesos[$n][$i];
            }
            $resto  = $soma % 11;
            $digito = $resto < 2 ? 0 : 11 - $resto;
            if ((int) $cnpj[$posicao] !== $digito) {
                return false;
            }
        }

        return true;
    }

    /**
     * CPF ou CNPJ válido, só dígitos; '' quando inválido.
     */
    public static function documento($valor)
    {
        $digitos = self::digitos($valor);

        return self::cpf_valido($digitos) || self::cnpj_valido($digitos) ? $digitos : '';
    }

    /**
     * Telefone com DDD (10 ou 11 dígitos), sem o código do país; '' quando inválido.
     */
    public static function telefone($valor)
    {
        $digitos = self::digitos($valor);
        if (in_array(strlen($digitos), [12, 13], true) && strpos($digitos, '55') === 0) {
            $digitos = substr($digitos, 2);
        }
        if (in_array(strlen($digitos), [11, 12], true) && strpos($digitos, '0') === 0) {
            $digitos = substr($digitos, 1);
        }

        return preg_match('/^[1-9]{2}(9\d{8}|[2-8]\d{7})$/', $digitos) ? $digitos : '';
    }

    /**
     * Formato da API: ['ddd' => '79', 'numero' => '991234567'].
     */
    public static function telefone_api($valor)
    {
        $telefone = self::telefone($valor);

        return $telefone === '' ? null : ['ddd' => substr($telefone, 0, 2), 'numero' => substr($telefone, 2)];
    }

    public static function email($valor)
    {
        $valor = trim((string) $valor);

        return filter_var($valor, FILTER_VALIDATE_EMAIL) ? $valor : '';
    }

    public static function cep($valor)
    {
        $digitos = self::digitos($valor);

        return strlen($digitos) === 8 ? $digitos : '';
    }

    const ESTADOS = [
        'AC' => 'ACRE', 'AL' => 'ALAGOAS', 'AP' => 'AMAPA', 'AM' => 'AMAZONAS', 'BA' => 'BAHIA', 'CE' => 'CEARA', 'DF' => 'DISTRITO FEDERAL',
        'ES' => 'ESPIRITO SANTO', 'GO' => 'GOIAS', 'MA' => 'MARANHAO', 'MT' => 'MATO GROSSO', 'MS' => 'MATO GROSSO DO SUL', 'MG' => 'MINAS GERAIS',
        'PA' => 'PARA', 'PB' => 'PARAIBA', 'PR' => 'PARANA', 'PE' => 'PERNAMBUCO', 'PI' => 'PIAUI', 'RJ' => 'RIO DE JANEIRO', 'RN' => 'RIO GRANDE DO NORTE',
        'RS' => 'RIO GRANDE DO SUL', 'RO' => 'RONDONIA', 'RR' => 'RORAIMA', 'SC' => 'SANTA CATARINA', 'SP' => 'SAO PAULO', 'SE' => 'SERGIPE', 'TO' => 'TOCANTINS',
    ];

    /**
     * Sigla do estado a partir da sigla ou do nome por extenso (o cadastro do Perfex é texto livre); '' quando não reconhecido.
     */
    public static function uf($valor)
    {
        $estado = strtoupper(self::sem_acentos($valor));

        return isset(self::ESTADOS[$estado]) ? $estado : (string) array_search($estado, self::ESTADOS, true);
    }

    /**
     * Separa o campo Endereço do Perfex em logradouro, número e bairro: "Rua Tal, 123 - Centro", "Rua Tal, s/n - Centro",
     * "Rua Tal, 123", "Rua Tal - Centro" e "Rua Tal - Centro 320". Qualquer outro formato devolve [] e o módulo pergunta
     * ao cliente: um boleto com o bairro errado é pior do que um campo a mais para preencher.
     *
     * @param string $cidade cidade do cadastro, para não confundir "Rua Tal, 123 - Aracaju" com bairro
     *
     * @return array logradouro, numero ('' quando não há) e bairro ('' quando não há), ou []
     */
    public static function separar_endereco($endereco, $cidade = '')
    {
        $texto = preg_replace('~<br\s*/?>|\R~iu', ' - ', trim((string) $endereco));
        $texto = self::texto(preg_replace('/[\x{2013}\x{2014}]/u', '-', (string) $texto), 191);
        $rua   = '(?<rua>[^,]*\p{L}[^,]*?)';

        if (preg_match('~^' . $rua . '\s*,\s*(?:n(?:[º°o]|úmero)?\.?\s*)?(?<numero>\d{1,6}(?:-?[a-z])?|s\s*/?\s*n[º°]?)(?:\s*-\s*(?<bairro>.+))?$~iu', $texto, $m)) {
            $numero = ctype_digit($m['numero'][0]) ? strtoupper($m['numero']) : 'S/N';
            $bairro = $m['bairro'] ?? '';
            if ($bairro === '') {
                return ['logradouro' => $m['rua'], 'numero' => $numero, 'bairro' => ''];
            }
        } elseif (preg_match('~^' . $rua . '\s+-\s+(?<bairro>[^\d,]+?)\s+(?<numero>\d{2,6})$~u', $texto, $m) && !preg_match('/^(conj|lot|pov)/iu', $m['bairro'])) {
            // Um dígito só costuma ser parte do nome ("Orlando Dantas 2")
            $numero = $m['numero'];
            $bairro = $m['bairro'];
        } elseif (preg_match('~^(?<rua>[^,\d]*\p{L}[^,\d]*?)\s+-\s+(?<bairro>.+)$~u', $texto, $m)) {
            $numero = '';
            $bairro = $m['bairro'];
        } else {
            return [];
        }

        $bairro = trim(preg_replace('/^bairro:?\s+/iu', '', $bairro));
        $simples = strtolower(self::sem_acentos($bairro));
        if (mb_strlen($bairro) < 3 || preg_match('~[,:/]|\s-|-\s~u', $bairro)
            || preg_match('/\d(?!\d*\s+d[aeo]s?\s)/', $simples) // "13 de Julho" é bairro; "Tal 2" pode não ser
            || preg_match('/\b(ap|apt|apto|apartamento|bl|bloco|casa|cs|sala|loja|torre|andar|cond|condominio|ed|edf|edif|edificio|res|residencial|lt|lote|qd|quadra|fundos|cep|km|proximo|perto)\b/', $simples)
            || preg_match('/\S\s+centro$/', $simples)
            || ($cidade !== '' && $simples === strtolower(self::sem_acentos($cidade))) || self::uf($bairro) !== '') {
            return [];
        }

        return ['logradouro' => $m['rua'], 'numero' => $numero, 'bairro' => $bairro];
    }

    /* ----- Dados do pagador para exibir na página de pagamento (o link da fatura pode ser repassado) ----- */

    /**
     * 'cpf', 'cnpj' ou '' (inválido).
     */
    public static function tipo_documento($valor)
    {
        $documento = self::documento($valor);

        return $documento === '' ? '' : (strlen($documento) === 11 ? 'cpf' : 'cnpj');
    }

    /**
     * CPF mascarado no padrão ***.456.789-**; CNPJ completo, que é público. '' quando inválido.
     */
    public static function documento_exibicao($valor)
    {
        $d = self::documento($valor);
        if (strlen($d) === 11) {
            return '***.' . substr($d, 3, 3) . '.' . substr($d, 6, 3) . '-**';
        }
        if (strlen($d) === 14) {
            return substr($d, 0, 2) . '.' . substr($d, 2, 3) . '.' . substr($d, 5, 3) . '/' . substr($d, 8, 4) . '-' . substr($d, 12, 2);
        }

        return '';
    }

    /**
     * lu***@exemplo.com; '' quando inválido.
     */
    public static function email_exibicao($valor)
    {
        $email = self::email($valor);
        if ($email === '') {
            return '';
        }
        $arroba = strrpos($email, '@');

        return substr($email, 0, min(2, $arroba)) . '***' . substr($email, $arroba);
    }

    /**
     * (79) *****-4567; '' quando inválido.
     */
    public static function telefone_exibicao($valor)
    {
        $telefone = self::telefone($valor);
        if ($telefone === '') {
            return '';
        }

        return '(' . substr($telefone, 0, 2) . ') ' . str_repeat('*', strlen($telefone) - 6) . '-' . substr($telefone, -4);
    }

    /**
     * Prévia do que vai para a Serveloja: o nome e os campos do método que já estão preenchidos.
     *
     * @param array    $pagador retorno de Serveloja_service::pagador()
     * @param string[] $campos  campos do método (Serveloja_service::CAMPOS_OBRIGATORIOS)
     *
     * @return array [chave => valor]; chaves: nome, cpf|cnpj, email, telefone, endereco
     */
    public static function resumo_pagador(array $pagador, array $campos)
    {
        $resumo = [];
        if (trim((string) ($pagador['nome'] ?? '')) !== '') {
            $resumo['nome'] = trim($pagador['nome']);
        }
        if (in_array('documento', $campos, true) && ($tipo = self::tipo_documento($pagador['documento'] ?? '')) !== '') {
            $resumo[$tipo] = self::documento_exibicao($pagador['documento']);
        }
        if (in_array('email', $campos, true) && ($email = self::email_exibicao($pagador['email'] ?? '')) !== '') {
            $resumo['email'] = $email;
        }
        if (in_array('telefone', $campos, true) && ($telefone = self::telefone_exibicao($pagador['telefone'] ?? '')) !== '') {
            $resumo['telefone'] = $telefone;
        }
        if (in_array('cep', $campos, true)) {
            $e        = $pagador['endereco'] ?? [];
            $endereco = implode(', ', array_filter(array_map('trim', [
                (string) ($e['logradouro'] ?? ''), (string) ($e['numero'] ?? ''), (string) ($e['complemento'] ?? ''), (string) ($e['bairro'] ?? ''),
                implode('/', array_filter([trim((string) ($e['cidade'] ?? '')), (string) ($e['uf'] ?? '')], 'strlen')),
            ]), 'strlen'));
            $cep = self::cep($e['cep'] ?? '');
            if ($cep !== '') {
                $endereco .= ($endereco !== '' ? ' · ' : '') . 'CEP ' . substr($cep, 0, 5) . '-' . substr($cep, 5);
            }
            if ($endereco !== '') {
                $resumo['endereco'] = $endereco;
            }
        }

        return $resumo;
    }

    /**
     * Data de nascimento (d/m/Y ou Y-m-d) -> Y-m-d; '' quando inválida.
     */
    public static function data_nascimento($valor)
    {
        $valor = trim((string) $valor);
        if (preg_match('~^(\d{2})/(\d{2})/(\d{4})$~', $valor, $m)) {
            $valor = $m[3] . '-' . $m[2] . '-' . $m[1];
        }
        if (!preg_match('/^(\d{4})-(\d{2})-(\d{2})/', $valor, $m) || !checkdate((int) $m[2], (int) $m[3], (int) $m[1])) {
            return '';
        }

        return $m[1] . '-' . $m[2] . '-' . $m[3];
    }

    /**
     * Valor monetário com 2 casas (float para o JSON da API).
     */
    public static function valor($valor)
    {
        return round((float) $valor, 2);
    }

    /**
     * Valor em texto vindo da API: "33.33", "1,739.00", "1.739,00", "1739" -> float; 0.0 quando inválido.
     */
    public static function dinheiro($valor)
    {
        if (is_int($valor) || is_float($valor)) {
            return round((float) $valor, 2);
        }
        $valor = trim((string) $valor);
        if (preg_match('/^\d+$/', $valor)) {
            return (float) $valor;
        }
        if (preg_match('/^\d+[.,]\d{1,2}$/', $valor)) {
            return round((float) str_replace(',', '.', $valor), 2);
        }
        if (preg_match('/^\d{1,3}(?:,\d{3})+(?:\.\d{1,2})?$/', $valor)) {
            return round((float) str_replace(',', '', $valor), 2);
        }
        if (preg_match('/^\d{1,3}(?:\.\d{3})+(?:,\d{1,2})?$/', $valor)) {
            return round((float) str_replace(',', '.', str_replace('.', '', $valor)), 2);
        }

        return 0.0;
    }

    /**
     * Texto limitado em caracteres (UTF-8), sem quebras de linha.
     */
    public static function texto($valor, $limite)
    {
        $valor = trim(preg_replace('/\s+/u', ' ', strip_tags((string) $valor)));

        return function_exists('mb_substr') ? mb_substr($valor, 0, $limite, 'UTF-8') : substr($valor, 0, $limite);
    }

    /**
     * Texto sem acentos (endereço do carnê, como no módulo anterior).
     */
    public static function sem_acentos($valor)
    {
        // Conversão própria antes do iconv, que troca acentos por "?" quando o servidor usa a localidade "C"
        $valor = strtr((string) $valor, [
            'á' => 'a', 'à' => 'a', 'â' => 'a', 'ã' => 'a', 'é' => 'e', 'ê' => 'e', 'í' => 'i', 'ó' => 'o', 'ô' => 'o', 'õ' => 'o', 'ú' => 'u', 'ü' => 'u', 'ç' => 'c',
            'Á' => 'A', 'À' => 'A', 'Â' => 'A', 'Ã' => 'A', 'É' => 'E', 'Ê' => 'E', 'Í' => 'I', 'Ó' => 'O', 'Ô' => 'O', 'Õ' => 'O', 'Ú' => 'U', 'Ü' => 'U', 'Ç' => 'C',
        ]);
        if (function_exists('iconv')) {
            $convertido = @iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $valor);
            if ($convertido !== false) {
                $valor = $convertido;
            }
        }

        return trim(preg_replace('/[^A-Za-z0-9 .,\/-]/', '', $valor));
    }

    /**
     * Vencimento do boleto: a data da fatura; se já passou (ou não existe), hoje.
     */
    public static function vencimento_boleto($vencimento_fatura, $hoje)
    {
        $vencimento_fatura = substr((string) $vencimento_fatura, 0, 10);
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $vencimento_fatura) || $vencimento_fatura < $hoje) {
            return $hoje;
        }

        return $vencimento_fatura;
    }

    /**
     * Data/hora ISO 8601 da API -> 'Y-m-d H:i:s' no fuso do servidor; null quando vazia/inválida.
     */
    public static function data_hora($iso)
    {
        if (!$iso || !is_string($iso)) {
            return null;
        }
        $ts = strtotime($iso);

        // O carnê devolve 0001-01-01 quando a data não existe
        return $ts > 0 ? date('Y-m-d H:i:s', $ts) : null;
    }

    /* ----------------------------- Cartão ----------------------------- */

    public static function luhn_valido($numero)
    {
        $numero = self::digitos($numero);
        if (strlen($numero) < 13 || strlen($numero) > 19 || preg_match('/^(\d)\1+$/', $numero)) {
            return false;
        }
        $soma = 0;
        $dobrar = false;
        for ($i = strlen($numero) - 1; $i >= 0; $i--) {
            $d = (int) $numero[$i];
            if ($dobrar) {
                $d *= 2;
                if ($d > 9) {
                    $d -= 9;
                }
            }
            $soma += $d;
            $dobrar = !$dobrar;
        }

        return $soma % 10 === 0;
    }

    /**
     * Bandeira pelo número (nomes da lista /vendas/v1/bandeiras); '' quando não reconhecida.
     */
    public static function bandeira($numero)
    {
        $n = self::digitos($numero);
        $regras = [
            'ELO'        => '/^(4011(78|79)|43(1274|8935)|45(1416|7393|763(1|2))|50(4175|6699|67[0-7][0-9]|9000)|627780|63(6297|6368)|650(03([^4])|04([0-9])|05(0|1)|4(0[5-9]|[1-3][0-9]|8[5-9]|9[0-9])|5([0-2][0-9]|3[0-8])|9([2-6][0-9]|7[0-8])|541|700|720|901)|651652|655000|655021)/',
            'AMEX'       => '/^3[47]/',
            'DINERS'     => '/^3(0[0-5]|[68])/',
            'JCB'        => '/^35(2[89]|[3-8])/',
            'DISCOVER'   => '/^6(011|5)/',
            'CABAL'      => '/^(60420[1-9]|6042[1-9][0-9]|6043[0-9]{2}|604400)/',
            'MASTERCARD' => '/^(5[1-5]|2(2[2-9]|[3-6]|7[01]|720))/',
            'VISA'       => '/^4/',
        ];
        foreach ($regras as $bandeira => $regra) {
            if (preg_match($regra, $n)) {
                return $bandeira;
            }
        }

        return '';
    }

    /**
     * Validade "MM/AA" ou "MM/AAAA" -> "MM/AAAA" (formato da API); '' quando inválida ou vencida.
     */
    public static function validade_cartao($valor, $hoje = null)
    {
        if (!preg_match('~^\s*(0[1-9]|1[0-2])\s*/\s*(\d{2}|\d{4})\s*$~', (string) $valor, $m)) {
            return '';
        }
        $ano = strlen($m[2]) === 2 ? '20' . $m[2] : $m[2];
        $mes_atual = substr($hoje ?: date('Y-m-d'), 0, 7);
        if ($ano . '-' . $m[1] < $mes_atual || (int) $ano > (int) substr($mes_atual, 0, 4) + 20) {
            return '';
        }

        return $m[1] . '/' . $ano;
    }

    public static function titular_valido($nome)
    {
        $nome = trim(preg_replace('/\s+/u', ' ', (string) $nome));

        return (bool) preg_match('/^[\p{L}\p{M}][\p{L}\p{M} .\'’-]{2,49}$/u', $nome) && strpos($nome, ' ') !== false;
    }

    /* ----------------------------- Status ----------------------------- */

    /**
     * Status do Pix na Serveloja -> status local.
     */
    public static function status_pix($status_api)
    {
        $mapa = [
            'Pendente' => self::PENDENTE, 'Pago' => self::PAGO, 'Expirado' => self::EXPIRADO, 'Removido' => self::CANCELADO,
            'ProcessandoDevolucao' => self::ESTORNO_SOLICITADO, 'Devolvido' => self::ESTORNADO, 'Rejeitado' => self::RECUSADO,
        ];

        return $mapa[(string) $status_api] ?? null;
    }

    /**
     * Situação da parcela do carnê ("statusDescricao": "A VENCER", "VENCIDO", "PAGO BANCO"...) -> status local.
     * Situação desconhecida continua pendente (e segue sendo consultada), assim como negação ("NÃO PAGO") e
     * pagamento parcial: a fatura só é baixada com a situação de paga por inteiro.
     */
    public static function status_boleto($descricao)
    {
        $d = strtoupper(self::sem_acentos($descricao));
        if ($d === '') {
            return null;
        }
        // A negação é conferida no texto original: conforme o servidor, sem_acentos() pode perder o "Ã"
        if (preg_match('/\bn(ã|a)o\b/iu', (string) $descricao) || preg_match('/\b(NAO|NO|PARCIAL|PARCIALMENTE)\b/', $d)) {
            return self::PENDENTE;
        }
        if (preg_match('/\b(ESTORNAD|DEVOLVID)[OA]\b/', $d)) {
            return self::ESTORNADO;
        }
        if (preg_match('/\b(PAG|LIQUIDAD|COMPENSAD)[OA]\b/', $d)) {
            return self::PAGO;
        }
        if (preg_match('/\b(CANCELAD|BAIXAD|EXCLUID)[OA]\b/', $d)) {
            return self::CANCELADO;
        }

        return self::PENDENTE;
    }

    /**
     * Status em que a cobrança ainda pode mudar e deve ser consultada de novo.
     */
    public static function status_aberto($status)
    {
        return in_array($status, [self::PENDENTE, self::ESTORNO_SOLICITADO], true);
    }

    /**
     * A cobrança ainda pode mudar na Serveloja: as abertas, o Pix expirado há pouco e o cartão incerto
     * que tem como ser localizado (número da venda ou Idempotency-Key enviada).
     */
    public static function consultavel($tx)
    {
        if ($tx->metodo === 'cartao') {
            return $tx->status === self::INCERTO && ($tx->serveloja_id || self::uuid_valido($tx->idempotencia));
        }
        if (!$tx->serveloja_id) {
            return false;
        }

        return self::status_aberto($tx->status)
            || ($tx->metodo === 'pix' && $tx->status === self::EXPIRADO && $tx->expira_em
                && strtotime($tx->expira_em) > time() - self::PIX_HORAS_APOS_EXPIRAR * 3600);
    }

    /**
     * Confere a venda devolvida pela Serveloja com a tentativa gravada (id, referência, status, valor e parcelas).
     *
     * @param bool $exigir_referencia true quando a venda foi buscada pela referência
     *
     * @return string '' quando confirma o pagamento; senão, o motivo
     */
    public static function divergencia_venda($tx, $venda, $exigir_referencia = false)
    {
        $venda = is_array($venda) ? $venda : [];
        $id    = self::digitos(is_scalar($venda['id'] ?? null) ? $venda['id'] : '');
        if ($id === '') {
            return 'resposta sem o número da venda';
        }
        if ($tx->serveloja_id && $id !== (string) $tx->serveloja_id) {
            return 'número da venda diferente';
        }

        $referencia = strtolower((string) ($venda['referencia'] ?? ''));
        if (($exigir_referencia || ($referencia !== '' && self::uuid_valido($tx->idempotencia)))
            && $referencia !== strtolower((string) $tx->idempotencia)) {
            return 'referência da venda diferente';
        }

        $status = trim((string) ($venda['status'] ?? ''));
        if (strcasecmp($status, self::VENDA_AUTORIZADA) !== 0) {
            return 'status ' . ($status !== '' ? '"' . self::texto($status, 40) . '"' : 'não informado');
        }

        $esperado = (float) ($tx->valor_pago ?: $tx->valor);
        if (abs(self::dinheiro($venda['pagamento']['valor'] ?? '') - $esperado) > 0.009) {
            return 'valor diferente do enviado';
        }
        if ((int) ($venda['pagamento']['parcelas'] ?? 0) !== (int) $tx->parcelas) {
            return 'número de parcelas diferente do enviado';
        }

        return '';
    }

    /**
     * Primeira parcela do carnê na resposta (o CRM emite carnê de uma parcela): "boletos" na emissão, "parcelas" na consulta.
     */
    public static function parcela_carne($resposta)
    {
        $parcelas = is_array($resposta) ? ($resposta['parcelas'] ?? ($resposta['carne']['parcelas'] ?? ($resposta['boletos'] ?? []))) : [];

        return is_array($parcelas) && isset($parcelas[0]) && is_array($parcelas[0]) ? $parcelas[0] : [];
    }

    /**
     * Link HTTPS do boleto na resposta; '' quando não vem (a emissão não o traz, a consulta sim).
     */
    public static function link_boleto($resposta)
    {
        $url = self::primeiro((array) $resposta, ['url', 'urlCarne', 'link']) ?: self::primeiro(self::parcela_carne($resposta), ['url', 'urlBoleto', 'link']);

        return preg_match('~^https://~i', $url) ? $url : '';
    }

    /**
     * Primeiro valor não vazio entre as chaves (a resposta do carnê não tem contrato publicado).
     */
    public static function primeiro(array $dados, array $chaves)
    {
        foreach ($chaves as $chave) {
            if (isset($dados[$chave]) && is_scalar($dados[$chave]) && trim((string) $dados[$chave]) !== '') {
                return trim((string) $dados[$chave]);
            }
        }

        return '';
    }
}
