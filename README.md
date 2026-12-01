# Somalto — Sistema de Controle Financeiro

*Suas contas somando para o alto.*

Implementação do projeto acadêmico **"Sistema de Controle Financeiro: Gestão de Dívidas e Fontes de Renda"**
(Engenharia de Software — Análise e Desenvolvimento de Sistemas, UniCathedral, 2026).

**Experimente:** <https://somalto.rf.gd> → *Experimentar sem cadastro* (conta com dados fictícios, anonimizada em 24 horas).

- **PHP procedural** (só funções, sem classes), **HTML + CSS próprios** (sem Bootstrap/frameworks/CDN), JS mínimo e opcional.
- **MySQL 8+ / MariaDB 10.4+** — as 5 tabelas do documento (`usuarios`, `fontes_renda`, `dividas`, `categorias`, `movimentacoes`) e 6 de evolução
  (`importacoes`, `metas`, `metas_movimentos`, `tokens_email`, `auditoria`, `limites`). Valores em centavos.
- **Sem dependências:** nem Composer nem CDN; o leitor de PDF de extrato e o cliente SMTP são do próprio projeto.
- **Nenhum registro é apagado** (RNF02): só mudança de status; triggers no banco bloqueiam `DELETE`.

## Começar (desenvolvimento, XAMPP)
```bash
cp config/config.local.dev.php.example config/config.local.php
/opt/lampp/bin/php database/instalar.php                 # cria o banco "somalto"
/opt/lampp/bin/php -S 127.0.0.1:8090 -t public           # http://127.0.0.1:8090
/opt/lampp/bin/php tests/executar.php                    # testes (banco somalto_teste descartável)
```
E-mails em desenvolvimento são gravados em `storage/emails/`. Detalhes: [docs/INSTALACAO-DEV.md](docs/INSTALACAO-DEV.md).

## Produção
- **VPS:** Nginx + PHP-FPM + MariaDB, HTTPS, usuário de banco sem `DELETE`, cron diário e backup: [docs/DEPLOY.md](docs/DEPLOY.md).
- **Hospedagem gratuita** (InfinityFree, sem terminal): instalação pelo navegador e tarefa diária no primeiro acesso:
  [docs/HOSPEDAGEM-GRATUITA.md](docs/HOSPEDAGEM-GRATUITA.md).

## Funcionalidades
Cadastro com configuração inicial obrigatória (saldo inicial ou fonte de renda), fontes de renda (com recebimento
previsto mensal), categorias, dívidas parceladas (multa e juros por atraso, pagamento parcial e antecipação),
contas recorrentes, pagamento com conferência de saldo e senha, estorno com lançamento compensatório, saldo,
extrato por período (impressão/PDF e CSV), simulador de quitação (bola de neve × avalanche), alertas de
vencimento no painel e por e-mail, importação do extrato do banco (OFX, CSV ou o PDF do extrato, com revisão antes de
gravar, conferência com os saldos impressos e categoria aprendida com o histórico), orçamento por categoria, metas de
economia, gráfico da evolução do saldo, busca nas movimentações, tema escuro, perguntas frequentes e tutorial,
conta de demonstração, administração com segundo fator (sem acesso a dados financeiros), recuperação de senha,
confirmação de e-mail, "meus acessos", exportação dos dados e encerramento de conta com anonimização (LGPD).

## Estrutura
| Pasta | Conteúdo |
|---|---|
| `public/` | páginas (única pasta exposta na web) e `assets/` |
| `includes/` | funções: banco, segurança, autenticação, regras financeiras, e-mail |
| `templates/` | cabeçalho, rodapé, logo |
| `database/` | esquema e instalador |
| `scripts/` | cron diário, backup/restauração, geração de ícones |
| `tests/` | testes automatizados (PHP CLI) |
| `docs/` | instalação, deploy, contrato de desenvolvimento, rastreabilidade |
| `.lgpd/` | documentação de privacidade (mapa de dados, bases legais, registro de operações) |

Rastreabilidade dos requisitos (RF/RNF → código): [docs/RASTREABILIDADE.md](docs/RASTREABILIDADE.md).

## Autor
Wesley Júnior — trabalho acadêmico, UniCathedral, 2026. Todos os direitos reservados.
