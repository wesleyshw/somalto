/*
 * Somalto — JavaScript mínimo e progressivo.
 * O site funciona sem ele. Sem dependências; compatível com CSP script-src 'self'.
 */
(function () {
  'use strict';

  var TEMPO_BLOQUEIO_MS = 5000;

  function cada(seletor, fn, raiz) {
    Array.prototype.forEach.call((raiz || document).querySelectorAll(seletor), fn);
  }

  /* (a) Confirmação + (c) bloqueio de duplo envio --------------------------- */
  // Registrado na fase de captura para a confirmação ocorrer antes de tudo.
  document.addEventListener('submit', function (ev) {
    var form = ev.target;
    if (!(form instanceof HTMLFormElement)) {
      return;
    }

    if (form.classList.contains('confirmar')) {
      var texto = form.getAttribute('data-confirmar') || 'Confirmar?';
      if (!window.confirm(texto)) {
        ev.preventDefault();
        ev.stopImmediatePropagation();
        return;
      }
    }

    if (ev.defaultPrevented) {
      return;
    }

    var metodo = (form.getAttribute('method') || 'get').toLowerCase();
    if (metodo !== 'post') {
      return;
    }

    if (form.getAttribute('data-enviando') === '1') {
      ev.preventDefault();
      return;
    }
    form.setAttribute('data-enviando', '1');

    // Botão que disparou o envio (submitter) — preserva name/value num hidden.
    var botao = ev.submitter || null;
    if (botao && botao.name && !botao.disabled) {
      var oculto = document.createElement('input');
      oculto.type = 'hidden';
      oculto.name = botao.name;
      oculto.value = botao.value;
      oculto.setAttribute('data-copia-botao', '1');
      form.appendChild(oculto);
    }

    var botoes = [];
    cada('button[type="submit"], button:not([type]), input[type="submit"]', function (b) {
      if (!b.disabled) {
        botoes.push(b);
      }
    }, form);
    // getAttribute: um campo chamado "id" dentro do formulário esconderia a propriedade form.id.
    var idForm = form.getAttribute('id');
    if (idForm) {
      var idSeguro = window.CSS && CSS.escape ? CSS.escape(idForm) : idForm.replace(/["\\]/g, '');
      cada('[form="' + idSeguro + '"][type="submit"]', function (b) {
        if (!b.disabled && botoes.indexOf(b) === -1) {
          botoes.push(b);
        }
      });
    }

    // Desabilita já: o name/value do botão clicado segue pelo hidden acima.
    botoes.forEach(function (b) {
      b.disabled = true;
      b.setAttribute('aria-busy', 'true');
    });

    window.setTimeout(function () {
      botoes.forEach(function (b) {
        b.disabled = false;
        b.removeAttribute('aria-busy');
      });
      form.removeAttribute('data-enviando');
      cada('input[data-copia-botao]', function (i) {
        i.parentNode.removeChild(i);
      }, form);
    }, TEMPO_BLOQUEIO_MS);
  }, true);

  // Ao voltar pelo histórico (bfcache), reativa os botões.
  window.addEventListener('pageshow', function (ev) {
    if (!ev.persisted) {
      return;
    }
    cada('form[data-enviando]', function (form) {
      form.removeAttribute('data-enviando');
      cada('input[data-copia-botao]', function (i) {
        i.parentNode.removeChild(i);
      }, form);
      cada('[aria-busy="true"]', function (b) {
        b.disabled = false;
        b.removeAttribute('aria-busy');
      }, form);
    });
  });

  /* (b) Botões de impressão ------------------------------------------------- */
  document.addEventListener('click', function (ev) {
    var alvo = ev.target instanceof Element ? ev.target.closest('[data-imprimir]') : null;
    if (alvo) {
      ev.preventDefault();
      window.print();
    }
  });

  /* (d) Campos decimais: só dígitos, vírgula e ponto ------------------------ */
  var NAO_DECIMAL = /[^0-9.,]/g;
  var TEM_NAO_DECIMAL = /[^0-9.,]/;

  document.addEventListener('beforeinput', function (ev) {
    var campo = ev.target;
    if (!(campo instanceof HTMLInputElement) || campo.getAttribute('inputmode') !== 'decimal') {
      return;
    }
    // Colagens são limpas no evento input; digitação inválida é bloqueada.
    if (typeof ev.data === 'string' && TEM_NAO_DECIMAL.test(ev.data) &&
        ev.inputType !== 'insertFromPaste' && ev.inputType !== 'insertFromDrop') {
      ev.preventDefault();
    }
  });

  document.addEventListener('input', function (ev) {
    var campo = ev.target;
    if (!(campo instanceof HTMLInputElement) || campo.getAttribute('inputmode') !== 'decimal') {
      return;
    }
    var limpo = campo.value.replace(NAO_DECIMAL, '');
    if (limpo !== campo.value) {
      var pos = campo.selectionStart;
      var removidos = campo.value.length - limpo.length;
      campo.value = limpo;
      if (typeof pos === 'number') {
        try {
          campo.setSelectionRange(Math.max(0, pos - removidos), Math.max(0, pos - removidos));
        } catch (e) { /* alguns tipos de input não suportam seleção */ }
      }
    }
  });

  /* (e) Dívida: nova categoria ---------------------------------------------- */
  function iniciarNovaCategoria() {
    var select = document.getElementById('categoria_id');
    var bloco = document.getElementById('campo-nova-categoria');
    if (!select || !bloco || !select.querySelector('option[value="__nova"]')) {
      return;
    }
    var atualizar = function () {
      var nova = select.value === '__nova';
      bloco.classList.toggle('oculto', !nova);
      cada('input, select, textarea', function (c) {
        c.disabled = !nova;
      }, bloco);
      if (nova) {
        var primeiro = bloco.querySelector('input, select, textarea');
        if (primeiro && document.activeElement === select) {
          primeiro.focus();
        }
      }
    };
    select.addEventListener('change', atualizar);
    atualizar();
  }

  /* (f) Recorrente força uma parcela ---------------------------------------- */
  function iniciarRecorrente() {
    var recorrente = document.getElementById('recorrente');
    var parcelas = document.getElementById('num_parcelas');
    if (!recorrente || !parcelas) {
      return;
    }
    var valorAnterior = parcelas.value;
    var oculto = null;
    var atualizar = function () {
      if (recorrente.checked) {
        if (!parcelas.readOnly) {
          valorAnterior = parcelas.value;
        }
        parcelas.value = '1';
        // readOnly (e não disabled) para o valor continuar sendo enviado.
        parcelas.readOnly = true;
        parcelas.setAttribute('aria-readonly', 'true');
        if (parcelas.tagName === 'SELECT') {
          // select não tem readOnly: desabilita e envia o valor por um hidden.
          parcelas.disabled = true;
          if (!oculto) {
            oculto = document.createElement('input');
            oculto.type = 'hidden';
            oculto.name = parcelas.name;
            parcelas.parentNode.insertBefore(oculto, parcelas.nextSibling);
          }
          oculto.value = '1';
        }
      } else {
        parcelas.readOnly = false;
        parcelas.removeAttribute('aria-readonly');
        parcelas.disabled = false;
        if (oculto) {
          oculto.parentNode.removeChild(oculto);
          oculto = null;
        }
        if (parcelas.value === '1' && valorAnterior) {
          parcelas.value = valorAnterior;
        }
      }
    };
    recorrente.addEventListener('change', atualizar);
    atualizar();
  }

  /* Importação de extrato: marcar/desmarcar todas as linhas e resumo ao vivo --- */
  function moedaBR(centavos) {
    var neg = centavos < 0;
    var t = (Math.abs(centavos) / 100).toLocaleString('pt-BR', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
    return (neg ? '-' : '') + 'R$\u00a0' + t;
  }

  function iniciarMarcarTodos() {
    var tabela = document.querySelector('table[data-importacao]');
    if (!tabela) {
      return;
    }
    var form = tabela.closest('form');
    var caixas = function () {
      return form.querySelectorAll('input[type="checkbox"][name="sel[]"]:not(:disabled)');
    };
    var cabecalho = form.querySelector('[data-marcar-todos]');
    var resumo = form.querySelector('.resumo-importacao');

    function atualizar() {
      var n = 0, entrada = 0, saida = 0, total = 0, marcadas = 0, marcaveis = 0;
      Array.prototype.forEach.call(caixas(), function (c) {
        if (c.getAttribute('data-situacao') !== 'compensada') {
          marcaveis++;
        }
        if (!c.checked) {
          return;
        }
        var v = parseInt(c.getAttribute('data-valor') || '0', 10);
        n++;
        total += v;
        if (v >= 0) { entrada += v; } else { saida -= v; }
        if (c.getAttribute('data-situacao') !== 'compensada') {
          marcadas++;
        }
      });
      if (cabecalho) {
        cabecalho.checked = marcaveis > 0 && marcadas === marcaveis;
        cabecalho.indeterminate = marcadas > 0 && marcadas < marcaveis;
      }
      if (!resumo) {
        return;
      }
      var depois = parseInt(resumo.getAttribute('data-saldo-atual') || '0', 10) + total;
      var campo = function (k) { return form.querySelector('[data-resumo="' + k + '"]'); };
      campo('n').textContent = String(n);
      campo('entrada').textContent = moedaBR(entrada);
      campo('saida').textContent = moedaBR(saida);
      campo('depois').textContent = moedaBR(depois);
      campo('depois').classList.toggle('negativo', depois < 0);
      campo('aviso-negativo').hidden = depois >= 0;
    }

    function marcar(valor) {
      Array.prototype.forEach.call(caixas(), function (c) {
        // "Marcar todos" não inclui os pares que se anulam (marque-os um a um, se quiser).
        if (!valor || c.getAttribute('data-situacao') !== 'compensada') {
          c.checked = valor;
        }
      });
      atualizar();
    }

    cada('.marcar-todos', function (caixa) {
      caixa.hidden = false;
      cada('button[data-marcar]', function (botao) {
        botao.addEventListener('click', function () {
          marcar(botao.getAttribute('data-marcar') === '1');
        });
      }, caixa);
    }, form);
    if (cabecalho) {
      cabecalho.closest('.marcar-cabecalho').hidden = false;
      cabecalho.addEventListener('change', function () {
        marcar(cabecalho.checked);
      });
    }
    form.addEventListener('change', function (ev) {
      if (ev.target.name === 'sel[]') {
        atualizar();
      }
    });
    atualizar();
  }

  /* Botão "mostrar senha" em todos os campos de senha ------------------------ */
  var OLHO = '<svg viewBox="0 0 24 24" aria-hidden="true" focusable="false"><path d="M2 12s3.6-7 10-7 10 7 10 7-3.6 7-10 7S2 12 2 12z"/><circle cx="12" cy="12" r="3"/></svg>';
  var OLHO_FECHADO = '<svg viewBox="0 0 24 24" aria-hidden="true" focusable="false"><path d="M3 3l18 18"/><path d="M10.6 5.1A10.6 10.6 0 0 1 12 5c6.4 0 10 7 10 7a17.6 17.6 0 0 1-3.2 4.1M6.6 6.6C3.9 8.4 2 12 2 12s3.6 7 10 7c1.8 0 3.4-.5 4.8-1.3"/><path d="M9.9 9.9a3 3 0 0 0 4.2 4.2"/></svg>';

  function iniciarMostrarSenha() {
    cada('input[type="password"]', function (campo) {
      if (campo.getAttribute('data-olho') === '1') {
        return;
      }
      campo.setAttribute('data-olho', '1');
      var envolto = document.createElement('span');
      envolto.className = 'senha-envolto';
      campo.parentNode.insertBefore(envolto, campo);
      envolto.appendChild(campo);

      var botao = document.createElement('button');
      botao.type = 'button';
      botao.className = 'senha-olho';
      if (campo.id) {
        botao.setAttribute('aria-controls', campo.id);
      }
      var atualizar = function () {
        var visivel = campo.type === 'text';
        botao.innerHTML = visivel ? OLHO_FECHADO : OLHO;
        botao.setAttribute('aria-label', visivel ? 'Esconder senha' : 'Mostrar senha');
        botao.setAttribute('title', visivel ? 'Esconder senha' : 'Mostrar senha');
        botao.setAttribute('aria-pressed', visivel ? 'true' : 'false');
      };
      botao.addEventListener('click', function () {
        campo.type = campo.type === 'password' ? 'text' : 'password';
        atualizar();
        campo.focus();
      });
      // Ao enviar, volta a esconder (o navegador e o gerenciador de senhas tratam o campo como senha).
      if (campo.form) {
        campo.form.addEventListener('submit', function () {
          campo.type = 'password';
          atualizar();
        });
      }
      atualizar();
      envolto.appendChild(botao);
    });
  }

  // Perguntas frequentes (duvidas.php): abre a pergunta do link (#id) e liga a busca, que só aparece com JavaScript.
  function iniciarDuvidas() {
    var caixa = document.querySelector('[data-faq-busca]');
    if (!caixa) {
      return;
    }
    var itens = Array.prototype.slice.call(document.querySelectorAll('details.duvida'));
    var grupos = Array.prototype.slice.call(document.querySelectorAll('.duvidas-grupo'));
    var vazio = caixa.querySelector('[data-faq-vazio]');
    var campo = caixa.querySelector('input');
    var normalizar = function (t) {
      return (t || '').toLowerCase().normalize('NFD').replace(/[\u0300-\u036f]/g, '');
    };
    function abrirDoEndereco() {
      var id = decodeURIComponent(window.location.hash.slice(1));
      var alvo = id ? document.getElementById(id) : null;
      if (alvo && alvo.tagName === 'DETAILS') {
        alvo.open = true;
        alvo.scrollIntoView();
      }
    }
    caixa.hidden = false;
    campo.addEventListener('input', function () {
      var termos = normalizar(campo.value).split(/\s+/).filter(Boolean);
      var algum = false;
      itens.forEach(function (d) {
        var texto = normalizar(d.textContent);
        var casa = termos.every(function (t) { return texto.indexOf(t) !== -1; });
        d.hidden = !casa;
        d.open = casa && termos.length > 0;
        algum = algum || casa;
      });
      grupos.forEach(function (g) {
        if (g.querySelector('details.duvida')) {
          g.hidden = !g.querySelector('details.duvida:not([hidden])');
        }
      });
      vazio.hidden = algum;
    });
    window.addEventListener('hashchange', abrirDoEndereco);
    abrirDoEndereco();
  }

  function iniciar() {
    iniciarMostrarSenha();
    iniciarNovaCategoria();
    iniciarRecorrente();
    iniciarMarcarTodos();
    iniciarDuvidas();
  }

  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', iniciar);
  } else {
    iniciar();
  }
}());
