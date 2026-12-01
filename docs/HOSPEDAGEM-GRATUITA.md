# Somalto em hospedagem gratuita (InfinityFree)

Usado em `https://somalto.rf.gd` para a apresentação do trabalho. Para uso real com dados de pessoas,
prefira a VPS descrita em `DEPLOY.md`: a hospedagem gratuita não tem backup garantido nem trava de banco
contra exclusão, e fica fora do Brasil.

## O que muda em relação à VPS

| Limitação | Como o Somalto lida |
|---|---|
| Só a pasta `htdocs` funciona (sem acesso fora dela) | Projeto inteiro dentro de `htdocs`. O `.htaccess` da raiz (`docs/hospedagem/htaccess-raiz`) serve só `public/`, bloqueia as pastas internas (403) e força HTTPS. Cada pasta interna tem também o próprio `.htaccess` negando acesso |
| Sem terminal nem acesso remoto ao banco | Instalação do banco pelo navegador: `public/_instalar.php` com `INSTALAR_TOKEN` (POST). Depois de instalar, o arquivo é apagado do servidor e o token esvaziado |
| Sem privilégio `TRIGGER` | O instalador segue sem os triggers anti-DELETE e avisa. O código continua sem nenhum DELETE |
| Sem cron | `CRON_WEB=1`: a tarefa diária (recorrências, lembretes, retenção) roda no primeiro acesso de cada dia, depois da resposta, com trava de arquivo |
| `/tmp` pode estar fora do `open_basedir` | Exportação usa `storage/tmp` |
| Desafio JavaScript anti-robô (cookie `__test`) | Só navegadores passam; o manifest usa `crossorigin="use-credentials"` para levar o cookie |
| Servidores fora do Brasil, sem backup próprio | `HOSPEDAGEM_NO_BRASIL=0`, `HOSPEDAGEM_NOME`, `INFRA_COMPARTILHADA=1`: as políticas mostram isso automaticamente |
| SMTP só pela porta 587 | Gmail (`SMTP_PROVEDOR=gmail`) usa 587 + STARTTLS |

## Configuração (`config/config.local.php` no servidor, nunca no Git)

```php
'APP_URL' => 'https://somalto.rf.gd', 'APP_AMBIENTE' => 'producao',
'DB_HOST' => 'sqlXXX.infinityfree.com', 'DB_NOME' => 'if0_..._somalto', 'DB_USUARIO' => 'if0_...', 'DB_SENHA' => '...',
'MAIL_MODO' => 'smtp', 'SMTP_PROVEDOR' => 'gmail', 'SMTP_USUARIO' => '...@gmail.com', 'SMTP_SENHA' => 'senha de app',
'CRON_WEB' => '1', 'INFRA_COMPARTILHADA' => '1', 'HOSPEDAGEM_NOME' => 'InfinityFree', 'HOSPEDAGEM_NO_BRASIL' => '0',
'INSTALAR_TOKEN' => '',   // só durante a instalação
```

## Atualizar o site

Envie por FTPS (`ftpupload.net`, porta 21, TLS explícito) os arquivos alterados para `htdocs/` com a mesma
estrutura de pastas. Não envie `tests/`, `docs/`, `.lgpd/`, extratos nem o `config.local.php` de desenvolvimento.
Se o esquema do banco mudar, repita a instalação pela web (é idempotente): suba `public/_instalar.php`,
preencha `INSTALAR_TOKEN`, faça o POST, apague o arquivo e esvazie o token.

## Logs

`htdocs/storage/logs/app-AAAA-MM.log` (aplicação, e-mail, tarefa diária) e `php-erros.log`, baixados por FTP.

## Administração

`ADMIN_EMAILS` no `config.local.php` do servidor define quem é admin (e-mails separados por vírgula). A conta precisa
existir no Somalto, estar ativa e com o e-mail confirmado. O cadastro do site recusa e-mails de admin: a conta é criada
fora do site, por `scripts/criar_admin.php --email=… --nome="…"` (VPS) ou, no InfinityFree, pelo `public/_criar_admin.php`
temporário (mesmo esquema do instalador: `INSTALAR_TOKEN` + POST com `token`, `email`, `nome`; depois apagar o arquivo e
esvaziar o token). A conta nasce com e-mail confirmado e senha aleatória; o link de "redefinir senha" vai para o dono criar a dele. Depois de entrar no Somalto, abra **Administração** no menu
lateral: a entrada pede a senha e um código de 6 dígitos enviado por e-mail (vale 10 min; o acesso dura 30 min).
A administração não mostra dados financeiros. Para quem não é admin, `admin.php` responde 404.

## Como trocar as senhas

Existem quatro senhas diferentes. Troque uma de cada vez e siga os passos até o fim antes de passar para a próxima.

### 1. Área de clientes do InfinityFree (o login em dash.infinityfree.com)

Serve só para entrar no painel do InfinityFree; não afeta o site.

1. Entre em <https://dash.infinityfree.com>.
2. Clique no seu nome/ícone (canto superior direito) → **Profile** / **Account Settings** → **Change Password**.
3. Digite a senha atual e a nova. Pronto.

### 2. Conta de hospedagem (`if0_…`): FTP, banco de dados e painel

**Atenção:** esta senha é a mesma do FTP **e** do banco de dados (MySQL). Ao trocá-la, o site sai do ar com "erro de
configuração" até você atualizar o `config.local.php` (passo 4). Faça tudo em sequência.

1. Em <https://dash.infinityfree.com> → **Accounts** → clique na conta `if0_…` (somalto.rf.gd).
2. Procure **Settings** / **Change Password** da conta de hospedagem (às vezes em "Account Details", no botão de lápis ao
   lado da senha). Não troque pela página dentro do "Control Panel": o painel não repassa a senha para a área de clientes.
3. Defina a nova senha (forte, só letras e números evita problemas com caracteres especiais). Confira em
   **MySQL Databases** se a senha do banco mostrada é a nova.
4. Atualize o site com o FileZilla (o gerenciador de arquivos on-line do painel às vezes não salva):
   - Servidor `ftpupload.net`, porta `21`, usuário `if0_…`, **a senha nova**; em *Arquivo → Gerenciador de sites*, escolha
     criptografia **"Requer FTP explícito sobre TLS"**.
   - Baixe `htdocs/config/config.local.php`, troque o valor de `'DB_SENHA' => '...'` pela senha nova, salve e envie de volta.
5. Abra o site e entre na sua conta: se aparecer "Erro de configuração do servidor", a senha no arquivo não confere.

### 3. Gmail usado para enviar e-mails (somalto.dev@gmail.com)

**Atenção:** quando você troca a senha da conta Google, o Google **cancela todas as senhas de app**, e o Somalto para de
enviar e-mails (confirmação, recuperação de senha, lembretes, código da administração).

1. Troque a senha em <https://myaccount.google.com> → **Segurança** → **Senha**.
2. Crie uma senha de app nova em <https://myaccount.google.com/apppasswords> (nome: Somalto).
3. No `htdocs/config/config.local.php` (mesmo processo do item 2.4), troque `'SMTP_SENHA' => '...'` pela senha de app nova.
4. Teste pedindo "Esqueci minha senha" com o seu e-mail, ou veja **Administração → Saúde do sistema** (falhas de e-mail).

Se só quiser invalidar a senha de app (sem trocar a da conta Google), apague-a em apppasswords e crie outra (passos 2 e 3).

### 4. Sua senha no Somalto (inclusive a do admin)

No Somalto, **Perfil → Trocar senha**. Todas as outras sessões abertas são encerradas. Se esquecer, use "Esqueci minha
senha" na tela de entrada.
