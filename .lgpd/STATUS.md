# LGPD Privacy Engineering Status

**Projeto**: Somalto (controle financeiro pessoal)
**Cenário**: A (Greenfield — código pronto, ainda não publicado)
**Enquadramento declarativo**: ATPP — ME/EPP (Res. CD/ANPD nº 2/2022), sem tratamento de alto risco
**Menores**: não — serviço 18+; ECA Digital não aplicável (`eca-digital.md`)
**Início / Última atualização**: 2026-11-30
**Encarregado / Canal**: ATPP baixo risco — canal dedicado `CONTATO_PRIVACIDADE`

## Escopo verificado vs. fora do repositório
- **Verificado no código**: schema e migrações, todas as páginas e funções, cookies (`iniciar_sessao`), JS (`app.js`, sem armazenamento/terceiros), cron, backup/restauração, e-mail.
- **Requer validação externa**: identidade do controlador, contratos/DPA de hospedagem e SMTP, região dos servidores, permissões e grants reais na VPS, processos humanos de atendimento.

## Pipeline A
- [x] F0 — Setup e enquadramento
- [x] F1 — Data mapping (`data-map.md`)
- [x] F2 — Bases legais + LIA (`legal-basis.md`, `lia/`)
- [x] F3 — Canal ATPP (`encarregado.md`)
- [x] F4 — Fornecedores, DPAs, transferências (`vendors/`, `transfers/`) — pendências G-02/G-03
- [x] F5 — ECA Digital: triagem, não aplicável (`eca-digital.md`)
- [x] F6 — Consentimento: não aplicável (nenhuma base em consentimento; sem cookies não necessários)
- [x] F7 — Criptografia: TLS/bcrypt feitos; colunas cifradas como boa prática opcional (G-08)
- [x] F8 — Auditoria: trilha existente; encadeamento de hash opcional (G-09)
- [x] F9 — Retenção e eliminação implementadas (`retention.md`, `includes/privacidade.php`, cron)
- [x] F10 — DSAR (`dsar/workflow.md`)
- [x] F11 — Runbook de incidentes + registro de 5 anos (`incidents/`)
- [ ] F12 — ROPA (`ROPA.md`) ⏸ CHECKPOINT — aguardando revisão
- [x] F13 — RIPD: triagem, não obrigatório (`RIPD/triagem.md`)
- [ ] F14 — Política v1 (`policies/privacy-policy-v1-draft.md` + páginas) ⏸ CHECKPOINT — aguardando revisão
- [ ] F15 — Relatório final

## Implementado no código nesta etapa
Aceite com versão + declaração 18+; anonimização completa no encerramento; retenção automática (IP/UA 12 meses, logs 6 meses); reanonimização após restore; FKs compostas; exportação em fluxo; páginas de Privacidade, Termos, Cookies e Segurança; avisos de configuração em produção.

## Próximo passo
Revisar `ROPA.md` e as quatro páginas (checkpoints F12/F14) e resolver G-01 a G-03 antes de publicar.
