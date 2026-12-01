# Matriz de retenção, bloqueio e eliminação (Arts. 15, 16 e 18)

| Dado / registro | Base | Prazo | Marco inicial | Como termina |
|---|---|---|---|---|
| Conta (nome, e-mail, hash de senha, aceite) | Art. 7º, V | Vigência da conta | Cadastro | Encerramento → `conta_anonimizar()` imediata |
| Lançamentos, dívidas, fontes, categorias, importações | Art. 7º, V | Vigência da conta | Criação | Encerramento → textos livres anonimizados; valores/datas/tipos mantidos sem identificação (RNF02, Art. 16, IV) |
| Registros de acesso (IP, user-agent, data/hora) | Art. 7º, II (Marco Civil, Art. 15) + IX | 6 meses (lei) + 6 meses (LIA) | Data de cada evento | `retencao_aplicar()` no cron diário: IP/UA → NULL aos 12 meses |
| Auditoria (ação, ids, valores) sem IP/UA | Art. 7º, IX (prestação de contas, Art. 6º, X) | Vigência da conta | Evento | Encerramento remove IP/UA e textos digitados (`motivo`) |
| Logs de arquivo `storage/logs/app-*.log` | Art. 7º, IX | 6 meses | Mês do arquivo | `retencao_aplicar()` apaga arquivos com mais de 6 meses |
| Tokens de e-mail (hash) | Art. 7º, V | 1 h (redefinição) / 48 h (confirmação) | Emissão | Uso único; expiram |
| Prévia de importação | Art. 7º, V | 30 min | Envio do arquivo | Sessão; arquivo original nunca é gravado |
| Backups | Art. 7º, IX + Art. 46 | ~5 semanas (7 diários + 4 semanais) | Data do backup | Rotação automática (`scripts/backup.sh`) |
| Registro de encerramentos `storage/encerramentos.txt` | Art. 7º, II (garantir a eliminação) | Enquanto houver backup anterior | Encerramento | Só id + data (sem PII); permite reanonimizar após restore |
| Registro de incidentes | Res. 15/2024, Art. 10 | Mínimo 5 anos | Registro | `.lgpd/incidents/log.md` |

**Backups (abordagem A — tombstone)**: `scripts/restaurar_backup.sh` chama `scripts/reaplicar_encerramentos.php`, que reanonimiza contas encerradas depois da data do backup, antes de liberar o site.
**Propagação a operadores (Art. 18, § 6º)**: hoje não há operador com cópia própria de dados de conta além da hospedagem (mesmo banco) e do SMTP (não guarda base). Se surgir operador com base própria, criar fila de propagação (G-06).
**Grants**: a anonimização exige `UPDATE (ip, user_agent, detalhes)` em `auditoria` para `somalto_app` (docs/DEPLOY.md).
