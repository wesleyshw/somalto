# Registro das Operações de Tratamento (ROPA) — Art. 37 LGPD — modelo simplificado ATPP (Res. CD/ANPD nº 2/2022, Art. 9º)

**Status**: ⏸ minuta v1 — aguardando revisão do controlador/jurídico | **Data**: 2026-11-30
**Controlador**: `CONTROLADOR_NOME` / `CONTROLADOR_CNPJ` / `CONTROLADOR_ENDERECO` (configuração) — ME/EPP, Agente de Tratamento de Pequeno Porte
**Canal de privacidade**: `CONTATO_PRIVACIDADE` (Rota B — `encarregado.md`)

| ID | Operação | Finalidade | Base legal | Titulares | Dados | Compartilhamento | Transf. internacional | Retenção | Segurança |
|---|---|---|---|---|---|---|---|---|---|
| A001 | Conta e autenticação | Identificar e dar acesso | Art. 7º, V | Usuários 18+ | nome, e-mail, hash de senha, aceite | Hospedagem, SMTP (operadores) | Não | Conta ativa → anonimização | bcrypt, limites, sessão segura |
| A002 | Controle financeiro | Prestar o serviço | Art. 7º, V | Usuários 18+ | dados financeiros comuns, textos livres | Hospedagem | Não | Conta ativa → anonimização de textos | isolamento + FKs compostas, anti-DELETE |
| A003 | Importação de extrato | Evitar digitação | Art. 7º, V | Usuários 18+; terceiros citados em extratos | lançamentos, nome/hash do arquivo | Hospedagem | Não | Como A002 | arquivo descartado; limites de parse |
| A004 | E-mails do serviço | Confirmação, recuperação, lembretes (opt-in) | Art. 7º, V | Usuários 18+ | e-mail, nome, alertas | SMTP | Não (exigir provedor no BR) | Sem cópia em produção | STARTTLS verificado |
| A005 | Segurança e registros de acesso | Marco Civil + prevenção de fraude | Art. 7º, II e IX (LIA) | Usuários e visitantes | IP, user-agent, data/hora, ação | Hospedagem | Não | IP/UA até 12 meses; logs 6 meses | acesso restrito, anonimização automática |
| A006 | Backups | Continuidade | Art. 7º, IX | Todos | cópia do banco | Hospedagem | Não | ~5 semanas | permissões 700, reanonimização no restore |
| A007 | Direitos do titular | Arts. 18/19 | Art. 7º, II | Usuários | todos os da conta | — | Não | — | senha recente, limite de exportações |

Fontes: `data-map.md`, `legal-basis.md`, `retention.md`, `vendors/`, `transfers/`, `security/controles.md`.
