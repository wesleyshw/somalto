# Google (Gmail) — envio dos e-mails do serviço

- **Quando se aplica:** `MAIL_MODO=smtp` + `SMTP_PROVEDOR=gmail` (DEPLOY §10, opção A). Escolha do controlador em 2026-11-30.
- **Dados:** nome, e-mail do titular, conteúdo das mensagens (links de confirmação/redefinição, lembretes de vencimento com descrição e valor da despesa). Nenhum extrato, saldo ou senha.
- **Papel:** a conta Gmail comum segue os Termos de Serviço do Google para consumidores, **sem DPA negociável**. Na prática, o Google atua como operador para a entrega e como **controlador independente** do que guarda na caixa "Enviados" e dos dados de uso (Art. 42 — papel misto). Para ter um operador puro com DPA, use Google Workspace (com Cloud Data Processing Addendum) ou um SMTP transacional.
- **Transferência internacional:** sim (servidores do Google, principalmente nos EUA). Base: Art. 33, IX (necessária para executar o contrato, Art. 7º, V). Ver `.lgpd/transfers/README.md`.
- **Minimização aplicada:**
  - lembretes são opcionais (preferência no Perfil);
  - os e-mails não levam dados financeiros além do lembrete;
  - os tokens têm validade curta e uso único.
- **Riscos e controles:**
  - a senha de app dá acesso à conta inteira: fica só em `config.local.php` (640) e é revogável;
  - use uma conta dedicada ao Somalto, sem outros e-mails;
  - apague periodicamente a pasta "Enviados" (retenção).
- **Transparência:** a Política de Privacidade (§4 e §5) mostra o Google automaticamente quando essa opção está ativa.
- **Pendências:**
  - G-02: reavaliar se o volume crescer ou se for possível usar Workspace/SMTP transacional com DPA;
  - checkpoint de revisão humana da Política.
