/* Demairan Avise-me: o formulário "Avise-me quando voltar" no produto ou na variação esgotada. */
(function ($) {
  'use strict';

  var caixa = document.querySelector('.demairan-avise-me');
  if (!caixa) return;
  var api = caixa.dataset.api;
  var loja = caixa.dataset.loja;
  var produto = caixa.dataset.produto;
  var variante = null;
  var config = null;

  function el(tag, attrs, texto) {
    var e = document.createElement(tag);
    Object.keys(attrs || {}).forEach(function (k) { e.setAttribute(k, attrs[k]); });
    if (texto) e.textContent = texto;
    return e;
  }

  function mostrar(id) {
    variante = String(id);
    if (!config) return;
    caixa.hidden = false;
    var status = caixa.querySelector('.demairan-avise-me__status');
    if (status) status.textContent = '';
  }

  function esconder() {
    variante = null;
    caixa.hidden = true;
  }

  // O texto do botão (branco ou escuro) com o maior contraste sobre a cor do painel (#207): a mesma regra da vitrine.
  function luminancia(hex) {
    return [0, 2, 4]
      .map(function (i) {
        var c = parseInt(hex.slice(i, i + 2), 16) / 255;
        return c <= 0.03928 ? c / 12.92 : Math.pow((c + 0.055) / 1.055, 2.4);
      })
      .reduce(function (soma, c, i) { return soma + c * [0.2126, 0.7152, 0.0722][i]; }, 0);
  }

  function contraste(a, b) {
    var l1 = luminancia(a.slice(1));
    var l2 = luminancia(b.slice(1));
    return (Math.max(l1, l2) + 0.05) / (Math.min(l1, l2) + 0.05);
  }

  function corDoTexto(fundo) {
    if (!/^#[0-9a-f]{6}$/i.test(fundo || '')) return '#ffffff';
    return contraste(fundo, '#ffffff') >= contraste(fundo, '#101418') ? '#ffffff' : '#101418';
  }

  function desenhar() {
    var form = el('form', { class: 'demairan-avise-me__form', novalidate: '' });
    // Produto simples não tem tamanho nem cor: o texto padrão próprio vem da API (versões antigas da API não mandam).
    var texto = (caixa.dataset.tipo === 'simple' && config.textoFormularioSemVariacao) || config.textoFormulario;
    var label = el('label', { for: 'demairan-avise-me-contato', class: 'demairan-avise-me__titulo' }, texto);
    var input = el('input', {
      id: 'demairan-avise-me-contato',
      name: 'contato',
      type: config.pedirWhatsapp ? 'text' : 'email',
      required: '',
      autocomplete: config.pedirWhatsapp ? 'on' : 'email',
      placeholder: config.pedirWhatsapp ? 'Seu e-mail ou WhatsApp' : 'Seu e-mail',
    });
    var botao = el('button', { type: 'submit', class: 'demairan-avise-me__botao' }, config.textoBotao);
    botao.style.background = config.corBotao;
    botao.style.color = corDoTexto(config.corBotao);
    var status = el('p', { class: 'demairan-avise-me__status', role: 'status', 'aria-live': 'polite' });
    form.append(label, input, botao, status);
    caixa.replaceChildren(form);

    form.addEventListener('submit', function (evento) {
      evento.preventDefault();
      if (!variante) return;
      botao.disabled = true;
      status.textContent = 'Enviando…';
      fetch(api + '/vitrine/avise-me', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({ lojaId: loja, produtoId: produto, varianteId: variante, contato: input.value.trim() }),
      })
        .then(function (r) {
          if (r.status === 204) {
            form.reset();
            status.textContent = 'Pronto! Te avisamos assim que a reposição chegar.';
            return;
          }
          if (r.status === 409) {
            status.textContent = 'Este produto já está disponível. Atualize a página para comprar.';
            return;
          }
          return r.json().catch(function () { return null; }).then(function (p) {
            var erros = (p && p.errors) || {};
            status.textContent = (erros.contato && erros.contato[0]) || 'Não conseguimos registrar agora. Tente de novo.';
          });
        })
        .catch(function () { status.textContent = 'Sem conexão. Tente de novo em instantes.'; })
        .finally(function () { botao.disabled = false; });
    });
  }

  // A loja desinstalada, suspensa ou fora do ar responde 404: o botão não aparece.
  fetch(api + '/vitrine/config?lojaId=' + encodeURIComponent(loja))
    .then(function (r) { return r.ok ? r.json() : null; })
    .then(function (c) {
      if (!c) return;
      config = c;
      desenhar();
      if (caixa.dataset.tipo === 'simple' && caixa.dataset.esgotado === '1') mostrar(produto);
      else if (variante) mostrar(variante);
    })
    .catch(function () {});

  // Produto variável: o WooCommerce avisa a variação escolhida (padrão em todos os temas que usam o formulário dele).
  if (caixa.dataset.tipo === 'variable' && $) {
    $(document.body).on('found_variation', 'form.variations_form', function (_e, v) {
      if (v && !v.is_in_stock) mostrar(v.variation_id);
      else esconder();
    });
    $(document.body).on('reset_data hide_variation', 'form.variations_form', esconder);
  }
})(window.jQuery);
