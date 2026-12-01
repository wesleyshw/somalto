# Terceiros e papéis (Arts. 39 e 42)

| Fornecedor | Papel | Dados | Status | DPA |
|---|---|---|---|---|
| Hospedagem da VPS (a definir) | **Operador** | todos (banco, arquivos, backups locais) | Pendente — escolher provedor com região **Brasil** | Pendente: termos/DPA do provedor (G-02) |
| Provedor SMTP: **Google (Gmail)**, escolhido em 2026-11-30 ([google-gmail.md](google-gmail.md)) | Operador na entrega e controlador independente na conta (conta comum, sem DPA) | e-mail, nome, conteúdo dos e-mails | Ativo quando `SMTP_PROVEDOR=gmail` | Sem DPA (termos de consumidor): risco aceito para o porte; alternativa: Workspace ou SMTP transacional (G-02) |
| Cloudflare (opcional, DEPLOY §8.1) | **Operador** (proxy/CDN) | IP, cabeçalhos, conteúdo em trânsito | Opcional | Se usar: DPA da Cloudflare + transferência internacional (G-03) |
| Let's Encrypt | Não trata dados pessoais dos usuários | — | — | N/A |

Nenhum SDK, analytics, pixel ou script de terceiros roda no navegador dos usuários.
Checklist mínimo do DPA (lgpd-dpa): finalidade e instruções, confidencialidade, medidas de segurança, suboperadores, apoio a DSAR e incidentes (aviso imediato), devolução/eliminação ao fim, auditoria.
