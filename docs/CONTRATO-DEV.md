# Contrato de desenvolvimento — Somalto

Guia para quem escreve páginas e funções do Somalto (Sistema de Controle Financeiro).
Leia antes de mexer no código.

## Regras inegociáveis
1. **PHP procedural**: só funções; **nenhuma `class`** própria (exceções nativas como `DomainException` são permitidas). PHP 8.1+ (dev: `/opt/lampp/bin/php`, 8.2).
2. **Sem frameworks/CDN**: HTML + CSS próprios, JS local mínimo e opcional. Sem Bootstrap, jQuery, fontes externas.
3. **Nunca DELETE** (RNF02): só mudança de status. Há triggers que bloqueiam DELETE no banco.
4. **SQL só com as funções de `includes/db.php`** (`db_linhas`, `db_linha`, `db_valor`, `db_inserir`, `db_alterar`, `db_executar`, `db_transacao`) e **parâmetros `?`** — nunca concatenar entrada do usuário no SQL.
5. **Isolamento (RNF05)**: toda consulta filtra `usuario_id = uid()`. Prefira as funções de `includes/financeiro.php`, que já fazem isso.
6. **Escape**: toda saída de dado em HTML passa por `e()`. Valores: `moeda()`. Datas: `data_br()` / `data_hora_br()`.
7. **CSRF**: todo `<form method="post">` contém `<?= csrf_campo() ?>`. A verificação é automática no bootstrap.
8. **CSP estrita** (`default-src 'self'`): **proibido** `style="..."`, `<style>`, `<script>` inline, `onclick=` etc. Use classes do CSS e `assets/js/app.js`.
9. **Padrão PRG**: POST processa → `flash()` → `redirecionar()`. Em erro de validação, pode re-renderizar o formulário com os valores digitados (escapados) e a mensagem.
10. Textos da interface em **português do Brasil**, claros e curtos.

## Esqueleto de página interna
```php
<?php
require __DIR__ . '/../includes/bootstrap.php';
$usuario = exigir_usuario_pronto();      // login + onboarding concluído
$erro = null;
if (metodo_post()) {
    try {
        // ... chamar funções de includes/financeiro.php
        flash('sucesso', 'Feito.');
        redirecionar('pagina.php');
    } catch (DomainException $ex) {
        $erro = $ex->getMessage();
    }
}
$titulo = 'Título da página';
$ativo = 'dividas';                      // item do menu destacado
require __DIR__ . '/../templates/cabecalho.php';
?>
<div class="pagina-titulo"><h1>Título</h1> <div class="acoes">...</div></div>
<?php if ($erro): ?><div class="alerta alerta-erro" role="alert"><?= e($erro) ?></div><?php endif; ?>
...
<?php require __DIR__ . '/../templates/rodape.php'; ?>
```
Páginas públicas (login, cadastro, esqueci/redefinir senha, confirmar e-mail, privacidade) usam
`templates/cabecalho_publico.php` / `templates/rodape_publico.php` e **não** chamam `exigir_login()`.
Para página com usuário logado mas antes do onboarding (onboarding.php, perfil.php): `exigir_login()`.

Ids vindos da URL/forms: `id_param('id')` (0 se inválido). Texto: `post('campo', max)`, `get('campo', max)`.
Inexistente ou de outro usuário → `abortar(404, 'Registro não encontrado.')`.

## Funções disponíveis (resumo — leia os arquivos para detalhes)
- `includes/helpers.php`: `e`, `dinheiro_para_centavos`, `centavos_para_db`, `db_para_centavos`, `moeda`, `centavos_para_campo`, `hoje`, `data_br`, `data_hora_br`, `validar_data`, `somar_meses`, `dias_entre`, `metodo_post`, `post`, `get`, `id_param`, `flash`, `redirecionar`, `url_interna_segura`, `abortar`, `ip_cliente`, `auditar`, `registrar_log`, `rotulo`.
- `includes/seguranca.php`: `csrf_campo`, `csrf_token`, `limite_bloqueado`, `limite_registrar`, `limite_zerar`, `encerrar_sessao`.
- `includes/auth.php`: `usuario_atual`, `uid`, `exigir_login`, `exigir_usuario_pronto`, `validar_nova_senha`, `cadastrar_usuario`, `abrir_sessao_usuario`, `fazer_login`, `fazer_logout`, `conferir_senha_atual` (RNF01; marca "senha recente" por 5 min), `senha_recente`, `exigir_senha_recente`, `trocar_senha` (incrementa versao_sessao: depois de chamar, reabra a sessão com `abrir_sessao_usuario(db_linha('SELECT * FROM usuarios WHERE id = ?', [$id]))`).
- `includes/financeiro.php`: categorias (`categorias_listar`, `categoria_obter`, `categoria_criar`, `categoria_renomear`, `categoria_alterar_status`), fontes (`fontes_listar`, `fonte_obter`, `fonte_salvar`, `fonte_previstos`, `fonte_inativar`, `fonte_reativar`, `TIPOS_FONTE`), recebimentos (`registrar_recebimento`, `confirmar_recebimento`, `cancelar_previsto`), `onboarding_concluir`, dívidas (`dividas_listar`, `divida_obter`, `divida_resumo`, `divida_valor_parcela`, `calcular_encargos`, `divida_salvar`, `divida_cancelar`, `divida_parar_recorrencia`, `divida_calcular_pagamento`, `pagar_divida`), `estornar_movimentacao`, `movimentacao_obter`, `movimentacoes_listar`, `extrato`, `saldo_atual`, `saldo_pelo_historico`, `resumo_mes`, `gastos_por_categoria`, `gerar_recorrencias`, `alertas_usuario`, `simular_quitacao`, `validar_valor`, `validar_pct`.
- `includes/email.php` (e-mail): `enviar_email(string $para, string $assunto, string $html, string $texto): bool`, `token_criar(int $usuario_id, string $tipo): string`, `token_validar(string $token, string $tipo): ?int` (não consome), `token_consumir(string $token, string $tipo): ?int`, `enviar_confirmacao_email(int $usuario_id): void`, `solicitar_redefinicao(string $email): void` (resposta sempre neutra; com limite), `email_layout(string $titulo, string $corpo_html): string`.

## Vocabulário de classes CSS (assets/css/estilo.css)
Layout: `pagina-titulo` (h1 + `.acoes` à direita), `grade` (cartões responsivos), `grade-2`, `grade-3`, `pilha` (espaçamento vertical), `cartao`, `cartao-titulo`, `vazio` (estado vazio centralizado).
Indicadores: `indicador` (bloco com `.indicador-rotulo` e `.indicador-valor`), `positivo` / `negativo` / `neutro` (cor de valor), `selo` + `selo-ativa|selo-inativa|selo-pendente|selo-liquidada|selo-cancelada|selo-efetivada|selo-prevista|selo-estornada|selo-atrasada`.
Tabelas: `tabela-wrap` (rolagem horizontal) > `table.tabela`; `num` (célula numérica à direita); `acoes-linha` (botões na linha). Em telas pequenas use também `data-rotulo="Coluna"` nos `<td>` (vira lista empilhada).
Formulários: `form.formulario`, `campo` (div com label + input + `.ajuda`), `campo-linha` (campos lado a lado), `campo-check`, `obrigatorio` (no label), `botoes` (barra de ações do form), `filtros` (form de filtro horizontal).
Botões: `botao` (padrão), `botao-primario`, `botao-perigo`, `botao-secundario`, `botao-pequeno`, `link` (botão com cara de link).
Alertas: `alerta` + `alerta-sucesso|alerta-erro|alerta-aviso|alerta-info`; lista de alertas: `lista-alertas`.
Outros: `confirmar` (no `<form>` → app.js pede confirmação usando `data-confirmar="texto"`), `detalhes` (lista dl de detalhes), `paginacao`, `abas` (links de filtro com `aria-current`), `somente-impressao`, `nao-imprimir`, `barra` + `barra-preenchida` (progresso; largura via classe `p0`…`p100` de 5 em 5).
