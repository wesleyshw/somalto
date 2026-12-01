/*
 * Somalto — tema claro/escuro escolhido pelo usuário.
 * Carregado no <head> sem defer para aplicar o tema antes de desenhar a página (sem "piscar").
 * A escolha fica só neste navegador (localStorage "somalto-tema"); sem escolha, vale o tema do sistema.
 */
(function () {
  'use strict';
  var CHAVE = 'somalto-tema';
  var raiz = document.documentElement;

  function ler() {
    try { return localStorage.getItem(CHAVE); } catch (e) { return null; }
  }
  function aplicar(tema) {
    if (tema === 'claro' || tema === 'escuro') {
      raiz.setAttribute('data-tema', tema);
    } else {
      raiz.removeAttribute('data-tema');
    }
  }
  function atual() {
    var t = raiz.getAttribute('data-tema');
    if (t) { return t; }
    return window.matchMedia && window.matchMedia('(prefers-color-scheme: dark)').matches ? 'escuro' : 'claro';
  }
  function rotular(botao) {
    var escuro = atual() === 'escuro';
    var texto = escuro ? 'Tema claro' : 'Tema escuro';
    botao.setAttribute('aria-pressed', escuro ? 'true' : 'false');
    botao.setAttribute('title', 'Mudar para o ' + texto.toLowerCase());
    var rotulo = botao.querySelector('.tema-rotulo');
    if (rotulo) { rotulo.textContent = texto; }
  }

  aplicar(ler());

  document.addEventListener('DOMContentLoaded', function () {
    var botoes = document.querySelectorAll('.tema-alternar');
    Array.prototype.forEach.call(botoes, function (botao) {
      botao.hidden = false;
      rotular(botao);
      botao.addEventListener('click', function () {
        var novo = atual() === 'escuro' ? 'claro' : 'escuro';
        aplicar(novo);
        try { localStorage.setItem(CHAVE, novo); } catch (e) { /* navegador sem armazenamento: vale só nesta página */ }
        Array.prototype.forEach.call(botoes, rotular);
      });
    });
  });
})();
