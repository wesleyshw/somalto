# Pendências (priorizadas)

| ID | Prioridade | Pendência | Tipo | Responsável |
|---|---|---|---|---|
| G-01 | P0 (antes de publicar) | Preencher `CONTROLADOR_NOME/CNPJ/ENDERECO` e `CONTATO_PRIVACIDADE` no `config.local.php` de produção; confirmar enquadramento ME/EPP (ATPP) | Organizacional | Controlador |
| G-02 | P0 | Escolher hospedagem (SMTP: Gmail escolhido em 2026-11-30, já nomeado na Política §4/§5 de forma automática; conta comum sem DPA, ver vendors/google-gmail.md); guardar termos/DPA da hospedagem e nomeá-la na Política §4 | Organizacional | Controlador |
| G-03 | P0 | Garantir processamento no Brasil (VPS e SMTP) ou documentar transferência internacional e atualizar a Política §5 | Organizacional | Controlador |
| G-04 | P1 | Revisão jurídica das 4 páginas (Privacidade, Termos, Cookies, Segurança) e deste ROPA | Jurídico | Controlador |
| G-05 | ✔ feito | Aviso na tela de importação sobre dados de terceiros nos extratos | Técnico | Dev |
| G-06 | P2 | Fila de propagação a operadores (Art. 18, § 6º) se surgir operador com base própria de dados | Técnico | Dev |
| G-07 | P2 | Registro de pedidos de titulares recebidos pelo canal (data, verificação, resposta) | Técnico/operacional | Dev |
| G-08 | P3 | Criptografia de colunas financeiras (boa prática, não exigência legal) | Técnico | Dev |
| G-09 | P3 | Auditoria com encadeamento de hash (boa prática) | Técnico | Dev |
| G-10 | P2 | Cifrar backups se forem copiados para fora do servidor | Técnico | Operação |
| G-11 | P3 | `/.well-known/security.txt` apontando para `seguranca.php#divulgacao` (precisa do domínio definitivo) | Técnico | Operação |
