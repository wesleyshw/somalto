# Rastreabilidade — requisitos do projeto → implementação

| Requisito | Onde está | Como foi atendido |
|---|---|---|
| **RF01** Cadastrar usuário | `public/cadastro.php`, `cadastrar_usuario()` em `includes/auth.php` | Nome, e-mail, senha (bcrypt), aceite dos termos; cria categorias padrão |
| **RF02** Autenticar usuário | `public/login.php`, `public/logout.php`, `fazer_login()` | Sessão com novo ID no login, CSRF, limite de tentativas, logout por POST |
| **RF03** Cadastrar fonte de renda | `public/fonte_form.php`, `fonte_salvar()` | Tipos: salário, aluguel, autônomo, investimento, benefício, outro |
| **RF04** Editar fonte de renda | `public/fonte_form.php?id=` | Valor previsto e dia de recebimento; só fontes ativas |
| **RF05** Inativar fonte de renda | `public/fonte_inativar.php`, `fonte_inativar()` | Figura 4: verifica previstos, notifica, cancela-os e marca "inativa" (sem apagar) |
| **RF06** Manter categorias | `public/categorias.php`, `categoria_*()` | Criar, renomear, inativar/reativar; criação inline no cadastro de dívida (extend) |
| **RF07** Cadastrar dívida/despesa | `public/divida_form.php`, `divida_salvar()` | Valor, vencimento, credor, categoria, parcelas, multa/juros, recorrência mensal |
| **RF08** Editar dívida | `public/divida_form.php?id=` | Só pendente e sem pagamento |
| **RF09** Registrar recebimento | `public/recebimento_form.php`, `registrar_recebimento()` | Data futura vira "prevista" e só soma ao saldo quando confirmada |
| **RF10** Pagar dívida | `public/divida_pagar.php`, `pagar_divida()` | Figura 3: valida saldo, subtrai, registra movimento, "liquidada" na última parcela; inclui encargos (extend) |
| **RF11** Estornar operação | `public/movimentacoes.php?estornar=`, `estornar_movimentacao()` | Original marcada "estornada" + lançamento compensatório + recálculo do saldo |
| **RF12** Saldo atual | `public/painel.php`, cabeçalho | `usuarios.saldo` conferível por `saldo_pelo_historico()` |
| **RF13** Extrato | `public/extrato.php`, `extrato()` | Figura 2: senha → período → movimentos com saldo anterior/final; imprimir e CSV |
| **RNF01** Segurança | `conferir_senha_atual()`, `exigir_senha_recente()` | Senha exigida para pagamento, estorno, extrato e exportação (válida por 5 min) |
| **RNF02** Integridade | `database/instalar.php` (triggers), todo `includes/` | Nenhum `DELETE` no código; triggers bloqueiam `DELETE` no banco; status em vez de exclusão |
| **RNF03** Web responsiva 24h | `public/assets/css/estilo.css`, `docs/DEPLOY.md` | Layout 375/768/1280 px, tema claro/escuro, PWA; deploy com HTTPS |
| **RNF04** Usabilidade | Botão "+ Nova despesa" no topo, formulários curtos | Despesa registrada em 1 tela; Lighthouse acessibilidade 100 |
| **RNF05** Sessões isoladas | `uid()` em todas as consultas | Testes automáticos e auditoria confirmaram 404 para dados de outro usuário |
| Seção 1 — saldo inicial obrigatório | `public/onboarding.php`, `onboarding_concluir()` | Painel bloqueado até informar saldo inicial ou fonte de renda primária |
| Caso de uso — include/extend | `pagar_divida()` (include: aferir saldo), `calcular_encargos()` (extend: encargos), `divida_form.php` (extend: nova categoria), extrato com senha (include) | |

Evoluções além do documento (pedidas para produção): recuperação de senha e confirmação de e-mail, auditoria de
acessos, exportação de dados e encerramento de conta (LGPD), contas e receitas recorrentes, lembretes,
simulador de quitação, pagamento parcial/antecipação, backup e guia de deploy, e **importação do extrato do banco**
(OFX/CSV/PDF, `public/importar.php`, `includes/importacao.php` e `includes/importacao_pdf.php`, leitor de PDF em PHP puro que confere a leitura com os saldos diários do próprio extrato): revisão linha a linha, categorias sugeridas, linhas já
importadas reconhecidas, senha exigida (RNF01) e estornável como qualquer lançamento (RF11). A importação pode deixar o
saldo negativo (o extrato registra fatos já ocorridos, como o uso do cheque especial), assim como o saldo inicial negativo
("Estou no negativo"); o **pagamento de dívida** continua exigindo saldo suficiente (Figura 3).

Também: categorização aprendida na importação, orçamento mensal por categoria com alertas, gráfico da evolução do saldo,
busca nas movimentações, tema claro/escuro, botão de mostrar senha, conta de demonstração sem cadastro, página "Como usar"
e administração sem acesso a dados financeiros (`public/admin.php`).
