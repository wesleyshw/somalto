# Controles de segurança (Art. 46) — engenharia

| Controle | Situação | Onde |
|---|---|---|
| TLS 1.2/1.3 + HSTS | Implantação | docs/DEPLOY.md; `enviar_cabecalhos_seguranca()` |
| Senhas bcrypt, limites de login, re-autenticação para ações sensíveis | Feito | includes/auth.php |
| Sessão: `HttpOnly`, `SameSite=Lax`, `__Host-`, expiração 30 min/12 h, revogação por `versao_sessao` | Feito | includes/seguranca.php |
| CSP estrita, CSRF global, XFO, nosniff, COOP | Feito | includes/seguranca.php, bootstrap |
| Isolamento por usuário no código + **FKs compostas** `(id, usuario_id)` no banco | Feito | includes/*.php; database/schema.sql |
| Triggers anti-DELETE (RNF02) | Feito | database/instalar.php |
| Usuário de banco com privilégios mínimos por tabela | Implantação | docs/DEPLOY.md |
| Trilha de auditoria (`auditoria`, só INSERT/SELECT + UPDATE de colunas de anonimização) | Feito | includes/helpers.php |
| Criptografia de campos financeiros (AES-GCM por coluna) | **Não** — boa prática opcional, não exigência legal | G-08 |
| Trilha de auditoria com encadeamento de hash (tamper-evident) | **Não** — boa prática opcional | G-09 |
| Backups com acesso restrito; restauração com verificação de integridade e reanonimização | Feito | scripts/backup.sh, restaurar_backup.sh |
| Backups cifrados em repouso | **Não** — recomendado se copiados para fora do servidor | G-10 |
| Auditorias de segurança de código | run-1 a run-4 | relatórios guardados fora do repositório |
