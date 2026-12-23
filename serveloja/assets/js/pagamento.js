/* Serveloja — escolha do método, copiar códigos e acompanhamento do pagamento */
(function ($) {
    'use strict';

    // Método selecionado: destaca o cartão e mostra os campos que faltam para ele
    function metodoAtual() {
        return $('input[name="metodo"]:checked').val();
    }

    /*
     * Só os campos que estão na tela ficam ativos: o bloco do método escolhido e, dentro dele, o de quem
     * vai pagar (titular ou outra pessoa, 2.3.3). Campo escondido desativado não trava a validação nem vai
     * no envio. Na página do cartão não há métodos: o bloco é sempre o visível.
     */
    function sincronizar() {
        var metodo = metodoAtual();
        $('.sl-dados').each(function () {
            var $dados = $(this);
            var visivel = !$dados.is('[data-metodo]') || $dados.data('metodo') === metodo;
            var quem = $dados.attr('data-quem-ativo') || 'titular';
            this.hidden = !visivel;
            $dados.find('.sl-quem').each(function () {
                var ativo = $(this).data('quem') === quem;
                this.hidden = !ativo;
                $(this).find('input').prop('disabled', !(visivel && ativo));
            });
            $dados.find('input[name="terceiro"]').val(visivel && quem === 'terceiro' ? '1' : '');
        });
        var $visivel = $('.sl-dados[data-metodo]').filter(function () { return !this.hidden; });
        $('#sl-form > input[name="terceiro"]').val($visivel.attr('data-quem-ativo') === 'terceiro' ? '1' : '');
    }

    function atualizarMetodo() {
        var metodo = metodoAtual();
        $('.sl-metodo').each(function () {
            $(this).toggleClass('ativo', $(this).find('input').val() === metodo);
        });
        sincronizar();
    }
    $(document).on('change', 'input[name="metodo"]', atualizarMetodo);
    atualizarMetodo();

    // "Outra pessoa vai pagar" e "Voltar para …"
    $(document).on('click', '.sl-terceiro-abrir, .sl-terceiro-voltar', function () {
        var $dados = $(this).closest('.sl-dados');
        var terceiro = $(this).hasClass('sl-terceiro-abrir');
        $dados.attr('data-quem-ativo', terceiro ? 'terceiro' : 'titular');
        sincronizar();
        if (terceiro) {
            $dados.find('.sl-quem[data-quem="terceiro"] input:enabled').first().trigger('focus');
        }
    });

    // O nome digitado aparece na frase ("O Pix sairá em nome de …")
    $(document).on('input', '.sl-quem[data-quem="terceiro"] input[data-campo="nome"], .sl-quem[data-quem="terceiro"] input[name="nome"]', function () {
        var $nome = $(this).closest('.sl-pagador').find('.sl-terceiro-nome');
        if (!$nome.data('padrao')) {
            $nome.data('padrao', $nome.text());
        }
        $nome.text($.trim(this.value) || $nome.data('padrao'));
    });

    /* ----- CPF/CNPJ: máscara e conferência dos dígitos enquanto digita ----- */
    function soDigitos(v, limite) {
        return String(v || '').replace(/\D/g, '').slice(0, limite);
    }
    function cpfValido(c) {
        if (c.length !== 11 || /^(\d)\1{10}$/.test(c)) { return false; }
        for (var t = 9; t < 11; t++) {
            var soma = 0;
            for (var i = 0; i < t; i++) { soma += +c[i] * (t + 1 - i); }
            if (+c[t] !== ((10 * soma) % 11) % 10) { return false; }
        }
        return true;
    }
    function cnpjValido(c) {
        if (c.length !== 14 || /^(\d)\1{13}$/.test(c)) { return false; }
        var pesos = [[5, 4, 3, 2, 9, 8, 7, 6, 5, 4, 3, 2], [6, 5, 4, 3, 2, 9, 8, 7, 6, 5, 4, 3, 2]];
        for (var n = 0; n < 2; n++) {
            var soma = 0;
            for (var i = 0; i < pesos[n].length; i++) { soma += +c[i] * pesos[n][i]; }
            var resto = soma % 11;
            if (+c[12 + n] !== (resto < 2 ? 0 : 11 - resto)) { return false; }
        }
        return true;
    }
    function mascaraDocumento(d) {
        if (d.length <= 11) {
            return d.replace(/(\d{3})(\d)/, '$1.$2').replace(/(\d{3})\.(\d{3})(\d)/, '$1.$2.$3').replace(/(\d{3})\.(\d{3})\.(\d{3})(\d)/, '$1.$2.$3-$4');
        }
        return d.replace(/^(\d{2})(\d{3})(\d{3})(\d{4})(\d{0,2}).*/, '$1.$2.$3/$4-$5');
    }
    $(document).on('input blur', 'input[data-sl-doc]', function (e) {
        var d = soDigitos(this.value, 14);
        if (e.type === 'input') {
            this.value = mascaraDocumento(d);
        }
        var $status = $(this).siblings('.sl-doc-status');
        var ok = d.length === 11 ? cpfValido(d) : (d.length === 14 ? cnpjValido(d) : null);
        var completo = d.length === 11 || d.length === 14;
        this.setCustomValidity(d.length && (!completo || !ok) && (completo || e.type === 'blur') ? ($status.data('invalido') || 'CPF ou CNPJ inválido') : '');
        $status.removeClass('ok erro').text('');
        if (completo) {
            $status.addClass(ok ? 'ok' : 'erro').text(ok ? $status.data(d.length === 11 ? 'cpf' : 'cnpj') : $status.data('invalido'));
        } else if (d.length && e.type === 'blur') {
            $status.addClass('erro').text($status.data('invalido'));
        }
    });

    $('#sl-form').on('submit', function () {
        var metodo = metodoAtual();
        var $form = $(this);
        $form.find('> input[type="hidden"]').not('[name="terceiro"], [name^="csrf"], [name$="token"]').val('');
        $('.sl-dados[data-metodo="' + metodo + '"] input[data-campo]:enabled').each(function () {
            $form.find('> input[type="hidden"][name="' + $(this).data('campo') + '"]').val($(this).val());
        });
        var $botao = $form.find('.sl-botao');
        $botao.prop('disabled', true).text($botao.data('loading-text'));
    });

    /* ----- Cartão: máscaras, bandeira e parcelas (os dados do cartão só são enviados no submit do formulário) ----- */
    var $cartao = $('#sl-cartao');
    if ($cartao.length) {
        var $numero = $('#sl-cartao-numero');
        var $validade = $('#sl-cartao-validade');
        var $parcelas = $('#sl-cartao-parcelas');
        var ultimaConsulta = '';
        var timer = null;

        var digitos = function (valor, limite) {
            return String(valor || '').replace(/\D/g, '').slice(0, limite);
        };
        var bandeira = function (n) {
            if (/^3[47]/.test(n)) { return 'AMEX'; }
            if (/^(4011(78|79)|43(1274|8935)|45(1416|7393|763[12])|50(4175|6699|67[0-7]\d|9000)|627780|63(6297|6368)|650|6516|6550)/.test(n)) { return 'ELO'; }
            if (/^3(0[0-5]|[68])/.test(n)) { return 'DINERS'; }
            if (/^(5[1-5]|2(2[2-9]|[3-6]|7[01]|720))/.test(n)) { return 'MASTERCARD'; }
            if (/^4/.test(n)) { return 'VISA'; }
            return '';
        };
        var carregarParcelas = function () {
            var n = digitos($numero.val(), 19);
            if ($parcelas.prop('disabled') || n.length < 13) {
                return;
            }
            var chave = n.slice(0, 6) + n.slice(-4);
            if (chave === ultimaConsulta) {
                return;
            }
            ultimaConsulta = chave;
            var dados = { primeiros6: n.slice(0, 6), ultimos4: n.slice(-4) };
            var $token = $cartao.find('input[type="hidden"]').filter(function () { return /csrf|token/i.test(this.name); }).first();
            if ($token.length) {
                dados[$token.attr('name')] = $token.val();
            }
            $.post($cartao.data('parcelas-url'), dados).done(function (r) {
                if (!r || !r.opcoes) {
                    return;
                }
                var escolhida = $parcelas.val();
                $parcelas.empty();
                r.opcoes.forEach(function (o) {
                    $('<option></option>').val(o.numero).text(o.texto).appendTo($parcelas);
                });
                if ($parcelas.find('option[value="' + escolhida + '"]').length) {
                    $parcelas.val(escolhida);
                }
            });
        };

        $numero.on('input', function () {
            var n = digitos(this.value, 19);
            this.value = n.replace(/(\d{4})(?=\d)/g, '$1 ');
            $cartao.find('.sl-bandeira').text(bandeira(n));
            clearTimeout(timer);
            timer = setTimeout(carregarParcelas, 500);
        });
        $validade.on('input', function () {
            var d = digitos(this.value, 6);
            this.value = d.length > 2 ? d.slice(0, 2) + '/' + d.slice(2) : d;
        });
        $('#sl-cartao-cvv').on('input', function () {
            this.value = digitos(this.value, 4);
        });
        $cartao.on('submit', function () {
            var $botao = $(this).find('.sl-botao');
            if ($botao.prop('disabled')) {
                return false;
            }
            $botao.prop('disabled', true).text($botao.data('loading-text'));
        });
    }

    $(document).on('click', '.sl-copiar', function () {
        var $botao = $(this);
        var campo = $($botao.data('alvo'))[0];
        var texto = campo.value;
        var feito = function () {
            var original = $botao.html();
            $botao.text($botao.data('copiado'));
            setTimeout(function () { $botao.html(original); }, 2000);
        };
        if (navigator.clipboard && window.isSecureContext) {
            navigator.clipboard.writeText(texto).then(feito);
        } else {
            campo.select();
            document.execCommand('copy');
            feito();
        }
    });

    // Consulta o status até o pagamento ser confirmado (Pix: 5 s; boleto: 30 s), por no máximo 30 minutos
    var $cobranca = $('.sl-cobranca[data-aberta="1"]');
    if ($cobranca.length) {
        var intervalo = parseInt($cobranca.data('intervalo'), 10) || 5000;
        var limite = Date.now() + 30 * 60 * 1000;
        var consultar = function () {
            if (Date.now() > limite || document.hidden) {
                return Date.now() > limite ? null : setTimeout(consultar, intervalo);
            }
            $.getJSON($cobranca.data('status-url')).done(function (r) {
                if (r.pago) {
                    $('.sl-aguardando').prop('hidden', true);
                    $('.sl-confirmado').prop('hidden', false);
                    setTimeout(function () { window.location.href = r.redirect; }, 2500);
                    return;
                }
                if (r.encerrado) {
                    window.location.reload();
                    return;
                }
                setTimeout(consultar, intervalo);
            }).fail(function () {
                setTimeout(consultar, intervalo * 2);
            });
        };
        setTimeout(consultar, intervalo);
    }
})(jQuery);
