# Somalto — implantação em produção (VPS Debian 12 / Ubuntu 24.04)

Guia passo a passo para colocar o Somalto no ar numa VPS própria, com Nginx + PHP-FPM + MariaDB,
HTTPS, backup diário e tarefa diária de recorrências/lembretes.

Convenções usadas abaixo (troque pelos seus valores):

| Item | Exemplo |
|---|---|
| Domínio | `financas.seudominio.com.br` |
| Pasta do sistema | `/var/www/somalto` (a raiz web é `/var/www/somalto/public`) |
| Versão do PHP | `8.2` no Debian 12, `8.3` no Ubuntu 24.04 (troque `8.x` nos comandos) |
| Banco | `somalto` |
| Usuário do banco da aplicação | `somalto_app` (SELECT, INSERT, UPDATE por tabela; em `auditoria` SELECT, INSERT e UPDATE(ip, user_agent, detalhes) |

> Regra do sistema: **nenhum registro é apagado** (RNF02). O usuário de banco da aplicação não tem
> permissão de DELETE, e triggers bloqueiam DELETE mesmo para administradores.

---

## 1. Preparar o servidor

```bash
sudo apt update && sudo apt full-upgrade -y
sudo timedatectl set-timezone America/Cuiaba     # mesmo fuso de APP_FUSO (config.php)
sudo apt install -y nginx mariadb-server unzip \
     php8.x-fpm php8.x-cli php8.x-mysql php8.x-mbstring php8.x-intl php8.x-zip
# Debian 12: php8.2-*   |   Ubuntu 24.04: php8.3-*
php -v && php -m | grep -E 'mysqli|mbstring|intl|zip|openssl'
```

Crie um usuário comum com `sudo` para administrar a máquina e desative o login SSH do root
(`PermitRootLogin no` e, de preferência, `PasswordAuthentication no` com chave SSH em
`/etc/ssh/sshd_config`, depois `sudo systemctl reload ssh`).

## 2. Firewall (ufw)

```bash
sudo apt install -y ufw
sudo ufw default deny incoming
sudo ufw default allow outgoing
sudo ufw allow 22/tcp      # ou a porta SSH que você usa
sudo ufw allow 80/tcp
sudo ufw allow 443/tcp
sudo ufw enable
sudo ufw status verbose
```

O MariaDB escuta só em `127.0.0.1` por padrão no Debian/Ubuntu — mantenha assim
(`bind-address = 127.0.0.1` em `/etc/mysql/mariadb.conf.d/50-server.cnf`).

## 3. MariaDB: proteger, criar banco e usuários

```bash
sudo mysql_secure_installation
#   - senha do root: no Debian/Ubuntu o root usa unix_socket (entra com "sudo mysql"); pode manter
#   - remover usuários anônimos: Y   - proibir root remoto: Y
#   - remover banco test: Y          - recarregar privilégios: Y
```

Crie o banco e os usuários (gere senhas fortes, ex.: `openssl rand -base64 30`):

```bash
sudo mysql
```
```sql
CREATE DATABASE somalto CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;

-- 1) Administrador de instalação: cria tabelas e triggers. Usado só por database/instalar.php
--    e pelo restauro de backup. NÃO vai para o config da aplicação.
CREATE USER 'somalto_admin'@'localhost' IDENTIFIED BY 'SENHA_FORTE_ADMIN';
GRANT ALL PRIVILEGES ON somalto.* TO 'somalto_admin'@'localhost';

-- 2) Usuário da aplicação: os privilégios são dados POR TABELA no passo 6, depois que o
--    instalador criar as tabelas (o MariaDB não aceita GRANT em tabela que ainda não existe).
CREATE USER 'somalto_app'@'localhost' IDENTIFIED BY 'SENHA_FORTE_APP';

-- 3) (recomendado) Usuário só para backup (leitura).
CREATE USER 'somalto_backup'@'localhost' IDENTIFIED BY 'SENHA_FORTE_BACKUP';
GRANT SELECT, SHOW VIEW, TRIGGER, LOCK TABLES ON somalto.* TO 'somalto_backup'@'localhost';
-- Só se for rodar o backup.sh SEM -X (ele usa --events): acrescente EVENT.
-- GRANT EVENT ON somalto.* TO 'somalto_backup'@'localhost';

FLUSH PRIVILEGES;
```

Sobre o usuário de backup:

- `TRIGGER` é necessário porque o `mysqldump` só exporta as triggers (as anti-DELETE do RNF02)
  de quem tem esse privilégio; sem ele o backup sai sem as triggers e o restauro deixa o banco sem a
  proteção. O efeito colateral é que esse usuário poderia apagar triggers — por isso as credenciais
  ficam em `/etc/somalto/backup.cnf` (root, 600) e nunca na aplicação.
- `EVENT` só é exigido pelo `--events` (padrão do `backup.sh`). O Somalto não usa eventos; com `-X`
  (`--skip-routines --skip-events`) ele é dispensável.

> Se o binlog estiver ligado (replicação), a criação de triggers por um usuário sem SUPER pode
> exigir `SET GLOBAL log_bin_trust_function_creators = 1;` — no MariaDB padrão de VPS ele vem desligado.

## 4. Copiar o sistema e ajustar permissões

```bash
sudo mkdir -p /var/www/somalto
# copie o projeto (git clone, rsync ou scp) para /var/www/somalto
```

### Bloco "ajustar permissões" (idempotente)

Use **este mesmo bloco** na instalação (agora e de novo depois do passo 5) e em **toda atualização**
(passo 14). Ele pode ser rodado quantas vezes quiser e sempre chega ao mesmo estado:

```bash
L=/var/www/somalto
sudo chown -R root:root "$L"
sudo find "$L" -type d -exec chmod 755 {} +
sudo find "$L" -type f -exec chmod 644 {} +
sudo chmod 750 "$L"/scripts/*.sh
# config com senhas: dono root, legível só pelo grupo do PHP-FPM
if [ -f "$L/config/config.local.php" ]; then
    sudo chown root:www-data "$L/config/config.local.php"
    sudo chmod 640 "$L/config/config.local.php"
fi
# Só storage/ é gravável pelo PHP (logs, e-mails em modo arquivo, trava do cron)
sudo chown -R www-data:www-data "$L/storage"
sudo chmod -R u=rwX,g=rX,o= "$L/storage"
# conferência rápida
sudo -u www-data test -r "$L/config/config.local.php" && echo "config legível pelo PHP: ok"
```

Os arquivos do código pertencem ao root: se a aplicação for comprometida, o invasor não consegue
alterar o código nem o config.

> **Por que o bloco inteiro e não só `chown -R root:root`:** o `chown` recursivo deixa o
> `config.local.php` como `640 root:root`, que o PHP-FPM (usuário `www-data`) não lê. O Somalto
> **falha fechado** nesse caso: toda página responde 500 ("Erro de configuração do servidor.") e o log
> do PHP-FPM (`/var/log/php8.x-fpm.log`; às vezes também no `somalto.error.log` do Nginx, como
> "FastCGI sent in stderr") registra
> `Somalto: config/config.local.php existe mas não pode ser lido pelo PHP (verifique dono/grupo e permissões).`
> Se o arquivo não existir, a web também recusa rodar em produção com `root` sem senha
> (`configuração de produção ausente`). Em ambos os casos, rode o bloco acima.

**Backups ficam fora da árvore do projeto**, em `/var/backups/somalto` (dono root, 700; o
`backup.sh` cria assim e recusa pastas de outros usuários, graváveis por grupo/outros ou links
simbólicos). Nunca use `storage/` nem outra pasta dentro de `/var/www` como destino de backup.

## 5. Configuração (config/config.local.php)

```bash
cd /var/www/somalto
sudo cp config/config.local.php.example config/config.local.php
sudo nano config/config.local.php       # APP_URL, DB_*, MAIL_*, SMTP_*
# rode de novo o bloco "ajustar permissões" do passo 4 (deixa o arquivo 640 root:www-data)
```

Valores importantes:

- `APP_URL` = `https://financas.seudominio.com.br` (sem barra no fim; usado nos links dos e-mails).
- `APP_AMBIENTE` = `producao` (esconde detalhes de erro). Já é o padrão do `config.php`; o modo `dev`
  só é ativado explicitamente (config local de desenvolvimento ou variável de ambiente).
- `DB_USUARIO` = `somalto_app` e `DB_SENHA` = senha do usuário da aplicação (**não** o admin).
- `PROXY_CONFIAVEL`: deixe **vazio** quando o Nginx recebe os clientes diretamente **e** quando usa o
  módulo `real_ip` atrás da Cloudflare (recomendado; veja 8.1). Só preencha se o PHP precisar ler o
  `X-Forwarded-For` por conta própria: aceita uma lista separada por vírgulas de IPs e faixas CIDR,
  IPv4 e IPv6 (ex.: `'10.0.0.5, 173.245.48.0/20, 2400:cb00::/32'`).

## 6. Instalar o banco e conceder os privilégios da aplicação

Rode o instalador com o **administrador**. Informe só o usuário; o instalador **pede a senha sem eco**
(ela não aparece no `ps`, no `/proc/<pid>/environ` nem no histórico do shell):

```bash
cd /var/www/somalto
sudo -u www-data env SOMALTO_ADMIN_USUARIO=somalto_admin php database/instalar.php
# Senha do usuário administrador do MariaDB (somalto_admin): ********
# Saída esperada: Banco 'somalto' pronto: 11 tabelas e 11 trigger(s) anti-DELETE.
```

O instalador é idempotente: pode rodar de novo a cada atualização. Ele lê `DB_HOST`/`DB_NOME` do
`config.local.php` (por isso roda como `www-data`, que tem leitura pelo grupo).

> Evite `SOMALTO_ADMIN_SENHA` na linha de comando ou exportada no shell: a senha fica visível na lista
> de processos e no histórico. Use-a só em automação, com o ambiente protegido (ex.: variável de um
> serviço systemd com `LoadCredential`/arquivo 600), nunca digitada num terminal.

Depois que as tabelas existem, conceda ao `somalto_app` **só** o necessário, tabela por tabela
(`sudo mysql`):

```sql
GRANT SELECT, INSERT, UPDATE ON somalto.usuarios      TO 'somalto_app'@'localhost';
GRANT SELECT, INSERT, UPDATE ON somalto.categorias    TO 'somalto_app'@'localhost';
GRANT SELECT, INSERT, UPDATE ON somalto.fontes_renda  TO 'somalto_app'@'localhost';
GRANT SELECT, INSERT, UPDATE ON somalto.dividas       TO 'somalto_app'@'localhost';
GRANT SELECT, INSERT, UPDATE ON somalto.movimentacoes TO 'somalto_app'@'localhost';
GRANT SELECT, INSERT, UPDATE ON somalto.importacoes   TO 'somalto_app'@'localhost';
GRANT SELECT, INSERT, UPDATE ON somalto.tokens_email  TO 'somalto_app'@'localhost';
GRANT SELECT, INSERT, UPDATE ON somalto.limites       TO 'somalto_app'@'localhost';
GRANT SELECT, INSERT, UPDATE ON somalto.metas         TO 'somalto_app'@'localhost';
GRANT SELECT, INSERT, UPDATE ON somalto.metas_movimentos TO 'somalto_app'@'localhost';
-- Auditoria: só leitura e inclusão. Sem UPDATE, o registro é imutável para a aplicação.
GRANT SELECT, INSERT         ON somalto.auditoria     TO 'somalto_app'@'localhost';
-- LGPD: anonimização de IP/navegador (retenção de 12 meses e encerramento de conta). Só estas colunas.
GRANT UPDATE (ip, user_agent, detalhes) ON somalto.auditoria TO 'somalto_app'@'localhost';
FLUSH PRIVILEGES;
SHOW GRANTS FOR 'somalto_app'@'localhost';
```

Nenhum `DELETE`, `DROP`, `ALTER`, `CREATE` nem privilégio no nível do banco (`somalto.*`). Se você
vinha de uma instalação antiga com `GRANT SELECT, INSERT, UPDATE ON somalto.*`, remova-o:
`REVOKE SELECT, INSERT, UPDATE ON somalto.* FROM 'somalto_app'@'localhost';` e aplique os GRANTs acima.
Se uma versão futura criar uma tabela nova, a nota da versão dirá qual GRANT acrescentar.
- **Somalto — LGPD e chaves compostas (30/nov/2026):** rode `database/instalar.php` de novo (cria as chaves estrangeiras compostas `(id, usuario_id)` — se acusar ligação entre usuários diferentes, ele para sem alterar nada — e as colunas `termos_versao`/`termos_aceitos_em`). Aplique `GRANT UPDATE (ip, user_agent, detalhes) ON somalto.auditoria TO 'somalto_app'@'localhost';`. Preencha `CONTROLADOR_NOME`, `CONTROLADOR_CNPJ`, `CONTROLADOR_ENDERECO` e `CONTATO_PRIVACIDADE` no `config.local.php` (aparecem nas políticas; com marcadores o log avisa). `storage/encerramentos.txt` precisa ser gravável pelo `www-data` e entrar no backup de arquivos (ver `.lgpd/retention.md`).
- **Metas de economia (nov/2026):** tabelas novas `metas` e `metas_movimentos`. Rode `database/instalar.php` de novo e aplique `GRANT SELECT, INSERT, UPDATE ON somalto.metas TO 'somalto_app'@'localhost';` e o mesmo para `somalto.metas_movimentos`.
- **Importação de extrato (nov/2026):** tabela nova `importacoes`. Quem já tinha instalado roda `database/instalar.php` de novo (acrescenta as colunas em `movimentacoes`) e aplica `GRANT SELECT, INSERT, UPDATE ON somalto.importacoes TO 'somalto_app'@'localhost';`. Ajuste também `upload_max_filesize`/`post_max_size` (passo do PHP-FPM) e `client_max_body_size` (Nginx). A leitura de PDF usa só a extensão `zlib` (padrão no PHP do Debian/Ubuntu) e `mbstring`.

## 7. PHP de produção (php.ini do FPM)

Crie `/etc/php/8.x/fpm/conf.d/99-somalto.ini`:

```ini
expose_php = Off
display_errors = Off
display_startup_errors = Off
log_errors = On
error_reporting = E_ALL & ~E_DEPRECATED & ~E_STRICT
memory_limit = 128M
max_execution_time = 30
; Único upload: o extrato do banco em importar.php (até 2 MB, lido em memória e descartado)
file_uploads = On
upload_max_filesize = 2M
max_file_uploads = 1
post_max_size = 3M
max_input_vars = 1000
; Sessão
session.cookie_secure = 1
session.cookie_httponly = 1
session.cookie_samesite = Lax
session.use_strict_mode = 1
session.use_only_cookies = 1
; Funções que o Somalto não usa
allow_url_include = Off
disable_functions = exec,passthru,shell_exec,system,proc_open,popen,pcntl_exec
; Opcache
opcache.enable = 1
opcache.validate_timestamps = 1
opcache.revalidate_freq = 60
```

```bash
sudo systemctl restart php8.x-fpm
```

(O CLI usa `/etc/php/8.x/cli/` — não precisa das restrições de sessão lá.)

**Recomendado: `open_basedir` no pool do PHP-FPM.** Limita os arquivos que o PHP web consegue abrir
à pasta do projeto, ao `/tmp` (o export de dados usa um arquivo temporário) e às sessões. Em
`/etc/php/8.x/fpm/pool.d/www.conf` (ou num pool próprio `somalto.conf`), acrescente:

```ini
php_admin_value[open_basedir] = /var/www/somalto/:/tmp/:/var/lib/php/sessions/
```

`php_admin_value` não pode ser alterado pelo código. Depois: `sudo systemctl restart php8.x-fpm` e
teste login, exportação de dados e um e-mail. O cron e o instalador (CLI) não são afetados.

**Recomendado: limites do pool.** A importação de extrato lê arquivos enviados pelos usuários. O
leitor tem tetos próprios, mas, como defesa extra, limite quantos workers existem e quanto tempo uma
requisição pode durar (no mesmo arquivo do pool; ajuste `max_children` à memória: ~128 MB cada):

```ini
pm = dynamic
pm.max_children = 8
pm.start_servers = 2
pm.min_spare_servers = 1
pm.max_spare_servers = 3
request_terminate_timeout = 40s
```

## 8. Nginx

Formato de log **sem query string** (os links de confirmação de e-mail e de redefinição de senha
levam o token na URL; com o formato padrão, ele ficaria gravado no access.log). Crie
`/etc/nginx/conf.d/somalto-log.conf` (contexto `http`):

```nginx
# Igual ao "combined", mas com $uri (caminho sem ?argumentos) no lugar de $request.
log_format somalto_sem_query '$remote_addr - $remote_user [$time_local] '
                            '"$request_method $uri $server_protocol" $status $body_bytes_sent '
                            '"$http_referer" "$http_user_agent"';
```

`/etc/nginx/sites-available/somalto`:

```nginx
# HTTP -> HTTPS (o certbot usa /.well-known/acme-challenge/)
server {
    listen 80;
    listen [::]:80;
    server_name financas.seudominio.com.br;

    location ^~ /.well-known/acme-challenge/ {
        root /var/www/somalto/public;
        default_type text/plain;
    }
    location / {
        return 301 https://$host$request_uri;
    }
}

server {
    listen 443 ssl;
    listen [::]:443 ssl;
    http2 on;                       # Nginx < 1.25: use "listen 443 ssl http2;"
    server_name financas.seudominio.com.br;

    root /var/www/somalto/public;
    index index.php;

    # Certificados (preenchidos pelo certbot no passo 9)
    ssl_certificate     /etc/letsencrypt/live/financas.seudominio.com.br/fullchain.pem;
    ssl_certificate_key /etc/letsencrypt/live/financas.seudominio.com.br/privkey.pem;
    ssl_protocols TLSv1.2 TLSv1.3;
    ssl_session_cache shared:SSL:10m;
    ssl_session_timeout 1d;

    server_tokens off;
    client_max_body_size 3m;        # maior envio: extrato do banco (até 2 MB) em importar.php
    charset utf-8;

    gzip on;
    gzip_vary on;
    gzip_min_length 512;
    gzip_types text/css application/javascript image/svg+xml application/manifest+json text/plain;

    # Sem query string no log: tokens de confirmar_email.php / redefinir_senha.php não vão para o disco.
    access_log /var/log/nginx/somalto.access.log somalto_sem_query;
    error_log  /var/log/nginx/somalto.error.log warn;

    # Nega arquivos ocultos (.git, .env, .htaccess...), exceto a validação do certbot
    location ^~ /.well-known/acme-challenge/ { default_type text/plain; }
    location ~ /\. { deny all; return 404; }

    # Defesa extra: se alguém apontar o root para a pasta do projeto em vez de public/,
    # nada fora de public/ é servido (storage/ só tem .htaccess, que o Nginx ignora).
    location ~ ^/(storage|config|database|scripts|tests|docs|includes|templates)/ { deny all; }

    # Arquivos estáticos: cache de 7 dias (o PHP envia os cabeçalhos de segurança das páginas)
    location ~* \.(?:css|js|svg|png|ico|webmanifest)$ {
        try_files $uri =404;
        expires 7d;
        add_header Cache-Control "public";
        add_header X-Content-Type-Options "nosniff" always;
        access_log off;
    }

    location / {
        try_files $uri $uri/ =404;
    }

    # PHP: só executa se o arquivo .php existir de verdade dentro de public/
    location ~ \.php$ {
        try_files $uri =404;
        include fastcgi_params;
        fastcgi_param SCRIPT_FILENAME $realpath_root$fastcgi_script_name;
        fastcgi_param DOCUMENT_ROOT   $realpath_root;
        fastcgi_param HTTPS on;
        fastcgi_param HTTP_PROXY "";    # httpoxy: nunca repassar o cabeçalho "Proxy" como variável
        fastcgi_pass unix:/run/php/php8.x-fpm.sock;
        fastcgi_read_timeout 60s;
    }
}
```

```bash
sudo ln -s /etc/nginx/sites-available/somalto /etc/nginx/sites-enabled/somalto
sudo rm -f /etc/nginx/sites-enabled/default
sudo nginx -t && sudo systemctl reload nginx
```

Só `public/` fica exposto: `config/`, `includes/`, `database/`, `scripts/` e `storage/` estão fora da raiz web.
**O `root` (Nginx) / `DocumentRoot` (Apache) tem de ser `/var/www/somalto/public`**, nunca
`/var/www/somalto`: a proteção de `storage/` por `.htaccess` só vale no Apache, e lá ficam logs com
e-mails e mensagens internas. O `location` de negação acima é só uma segunda barreira.

Observações:

- Se preferir manter o formato padrão de log nas demais páginas, troque o `access_log` global pelo
  padrão e crie `location = /confirmar_email.php` e `location = /redefinir_senha.php` com
  `access_log off;` (repetindo dentro delas o bloco `fastcgi` do `location ~ \.php$`).
- A confirmação de e-mail agora exige **clicar num botão** (POST) na página aberta pelo link: scanners
  de link de provedores de e-mail (que só fazem GET) não consomem o token.
- `ssl_session_tickets off;` é um endurecimento opcional do TLS.

### 8.1 Atrás da Cloudflare (ou outro proxy reverso)

Com um proxy na frente, o `REMOTE_ADDR` que chega ao PHP é o IP do proxy. Os limites por IP (20
falhas de login, 10 cadastros e 10 pedidos de "esqueci a senha" por IP) passam a valer para **todos os
usuários que saem pelo mesmo nó da Cloudflare** — um atacante consegue bloquear o login e o cadastro
de todo mundo, e a auditoria registra IPs da Cloudflare. **Não ponha o site atrás de proxy sem fazer
um dos dois ajustes abaixo.**

**Recomendado: módulo `real_ip` do Nginx**, com `PROXY_CONFIAVEL` vazio. O Nginx troca o
`REMOTE_ADDR` pelo IP real só quando a conexão vem de uma faixa da Cloudflare. Crie
`/etc/nginx/conf.d/cloudflare-real-ip.conf`:

```nginx
# Faixas atuais: https://www.cloudflare.com/ips-v4 e https://www.cloudflare.com/ips-v6
# (confira e atualize periodicamente; abaixo, a lista publicada na data desta versão)
set_real_ip_from 173.245.48.0/20;
set_real_ip_from 103.21.244.0/22;
set_real_ip_from 103.22.200.0/22;
set_real_ip_from 103.31.4.0/22;
set_real_ip_from 141.101.64.0/18;
set_real_ip_from 108.162.192.0/18;
set_real_ip_from 190.93.240.0/20;
set_real_ip_from 188.114.96.0/20;
set_real_ip_from 197.234.240.0/22;
set_real_ip_from 198.41.128.0/17;
set_real_ip_from 162.158.0.0/15;
set_real_ip_from 104.16.0.0/13;
set_real_ip_from 104.24.0.0/14;
set_real_ip_from 172.64.0.0/13;
set_real_ip_from 131.0.72.0/22;
set_real_ip_from 2400:cb00::/32;
set_real_ip_from 2606:4700::/32;
set_real_ip_from 2803:f800::/32;
set_real_ip_from 2405:b500::/32;
set_real_ip_from 2405:8100::/32;
set_real_ip_from 2a06:98c0::/29;
set_real_ip_from 2c0f:f248::/32;
real_ip_header    CF-Connecting-IP;
real_ip_recursive on;
```

Gerar a lista automaticamente (rode de vez em quando e recarregue o Nginx):

```bash
{ for v in 4 6; do curl -fsS "https://www.cloudflare.com/ips-v$v" | sed 's/^/set_real_ip_from /; s/$/;/'; done
  echo 'real_ip_header CF-Connecting-IP;'; echo 'real_ip_recursive on;'; } \
  | sudo tee /etc/nginx/conf.d/cloudflare-real-ip.conf >/dev/null && sudo nginx -t && sudo systemctl reload nginx
```

Como o Nginx termina o TLS com `fastcgi_param HTTPS on`, o PHP já sabe que a conexão é HTTPS; não é
preciso confiar em `X-Forwarded-Proto`. No Apache, o equivalente é o `mod_remoteip`
(`RemoteIPHeader CF-Connecting-IP` + uma linha `RemoteIPTrustedProxy` por faixa).

**Alternativa: `PROXY_CONFIAVEL` no `config.local.php`.** Deixe o Nginx sem `real_ip` e preencha a
lista com as mesmas faixas, separadas por vírgula:

```php
'PROXY_CONFIAVEL' => '173.245.48.0/20, 103.21.244.0/22, /* ...todas as faixas... */ 2400:cb00::/32, 2606:4700::/32',
```

O Somalto então lê o `X-Forwarded-For` **da direita para a esquerda** e usa o primeiro IP que não está
na lista (o cliente que falou com o proxy; valores forjados à esquerda são ignorados). Também passa a
aceitar `X-Forwarded-Proto: https` vindo desses IPs. **Não use as duas coisas juntas**: com `real_ip`,
o `REMOTE_ADDR` já é o do cliente.

**Confira depois de configurar:** entre no sistema e abra *Perfil → Meus acessos*. O IP mostrado tem de
ser o **seu** IP público, não um `104.x`, `172.64.x`, `162.158.x` ou `2400:cb00:...`. Se aparecer um IP
da Cloudflare, o IP real não está sendo recuperado e qualquer pessoa consegue bloquear todos os
usuários.

Endereços IPv6 são agrupados por prefixo **/64** nos limites (um cliente costuma controlar o /64
inteiro), então girar endereços dentro da mesma rede não contorna os limites.

Opcional: com Cloudflare, libere as portas 80/443 no ufw só para as faixas dela, para ninguém falar
com a VPS diretamente.

> **Antes do certificado existir**, o bloco 443 faz o `nginx -t` falhar. Na primeira vez, comente o
> bloco `server { listen 443 ... }`, recarregue, rode o certbot (passo 9) e depois descomente.

### Alternativa: Apache 2.4 + PHP-FPM

```bash
sudo apt install -y apache2
sudo a2enmod proxy_fcgi setenvif headers ssl rewrite
# (não é preciso libapache2-mod-fcgid nem "a2enconf php8.x-fpm": o vhost abaixo já liga o PHP-FPM)
```

`/etc/apache2/sites-available/somalto.conf`:

```apache
<VirtualHost *:80>
    ServerName financas.seudominio.com.br
    Redirect permanent / https://financas.seudominio.com.br/
</VirtualHost>

<VirtualHost *:443>
    ServerName financas.seudominio.com.br
    DocumentRoot /var/www/somalto/public

    SSLEngine on
    SSLCertificateFile    /etc/letsencrypt/live/financas.seudominio.com.br/fullchain.pem
    SSLCertificateKeyFile /etc/letsencrypt/live/financas.seudominio.com.br/privkey.pem
    SSLProtocol -all +TLSv1.2 +TLSv1.3

    ServerSignature Off
    LimitRequestBody 1048576

    <Directory /var/www/somalto/public>
        Options -Indexes -MultiViews +FollowSymLinks
        AllowOverride None
        Require all granted
        DirectoryIndex index.php
    </Directory>

    # Nega arquivos ocultos
    <LocationMatch "/\.(?!well-known/)">
        Require all denied
    </LocationMatch>

    # Defesa extra caso o DocumentRoot aponte para a raiz do projeto por engano
    <LocationMatch "^/(storage|config|database|scripts|tests|docs|includes|templates)/">
        Require all denied
    </LocationMatch>

    # httpoxy: descarta o cabeçalho "Proxy" antes de chegar ao PHP
    RequestHeader unset Proxy early

    <FilesMatch "\.php$">
        <If "-f %{REQUEST_FILENAME}">
            SetHandler "proxy:unix:/run/php/php8.x-fpm.sock|fcgi://localhost"
        </If>
    </FilesMatch>

    ErrorLog  ${APACHE_LOG_DIR}/somalto.error.log
    # Sem query string no log (tokens em confirmar_email.php / redefinir_senha.php)
    LogFormat "%h %l %u %t \"%m %U %H\" %>s %O \"%{Referer}i\" \"%{User-Agent}i\"" somalto_sem_query
    CustomLog ${APACHE_LOG_DIR}/somalto.access.log somalto_sem_query
</VirtualHost>
```

Em `/etc/apache2/conf-available/security.conf`: `ServerTokens Prod` e `ServerSignature Off`.
`sudo a2ensite somalto && sudo a2dissite 000-default && sudo apachectl configtest && sudo systemctl reload apache2`.

## 9. HTTPS com Let's Encrypt (certbot)

```bash
sudo apt install -y certbot python3-certbot-nginx     # Apache: python3-certbot-apache
sudo certbot --nginx -d financas.seudominio.com.br --redirect -m voce@seudominio.com.br --agree-tos
sudo certbot renew --dry-run                          # a renovação automática já vem no systemd timer
```

Confira: `curl -I https://financas.seudominio.com.br/login.php` deve mostrar `Strict-Transport-Security`,
`Content-Security-Policy` e o cookie `__Host-somalto` com `Secure; HttpOnly; SameSite=Lax`.

## 10. E-mail (SMTP) — confirmação, recuperação de senha e lembretes

### Opção A — Gmail (mais simples, sem domínio próprio)

1. Na conta Google que vai enviar (de preferência uma conta só para o Somalto, ex.: `somalto.app@gmail.com`),
   ative a **verificação em duas etapas** e crie uma **senha de app** em
   <https://myaccount.google.com/apppasswords> (nome: "Somalto"). O Google mostra 16 letras em 4 grupos.
2. Em `config/config.local.php`:
   ```php
   'MAIL_MODO'     => 'smtp',
   'MAIL_DE_NOME'  => 'Somalto',
   'SMTP_PROVEDOR' => 'gmail',                 // smtp.gmail.com:587 com STARTTLS, automático
   'SMTP_USUARIO'  => 'somalto.app@gmail.com',
   'SMTP_SENHA'    => 'abcd efgh ijkl mnop',   // a senha de app (com ou sem espaços), NUNCA a senha da conta
   ```
   O remetente passa a ser a própria conta do Gmail (`MAIL_DE` é ignorado), porque o Gmail troca o
   endereço de qualquer forma.
3. Teste: `sudo -u www-data php scripts/testar_email.php seu-email@exemplo.com`.
4. Limites e cuidados:
   - **Volume:** conta Gmail comum envia cerca de **500 mensagens por dia**. Basta para confirmações e
     recuperações de senha num serviço pequeno. Acima disso, o Google bloqueia o envio por um dia.
   - **Senha:** a senha de app dá acesso ao e-mail da conta. Guarde só no `config.local.php` (chmod 640).
     Se vazar, revogue em <https://myaccount.google.com/apppasswords>.
   - **LGPD:** o Google passa a receber nome, e-mail e conteúdo das mensagens, em servidores fora do
     Brasil. A Política de Privacidade mostra isso automaticamente quando `SMTP_PROVEDOR=gmail`.
     Veja `.lgpd/vendors/google-gmail.md`.
   - **Porta:** se a VPS bloquear a 587 de saída, peça a liberação ao provedor da hospedagem.

### Opção B — servidor próprio ou serviço transacional

1. Crie uma conta de envio no seu provedor (ex.: `nao-responda@seudominio.com.br`) ou use um serviço
   transacional (Amazon SES, Brevo, Mailgun, Postmark...).
2. Em `config/config.local.php`:
   ```php
   'MAIL_MODO'      => 'smtp',
   'MAIL_DE'        => 'nao-responda@seudominio.com.br',
   'MAIL_DE_NOME'   => 'Somalto',
   'SMTP_HOST'      => 'smtp.seuprovedor.com.br',
   'SMTP_PORTA'     => '587',      // 587 = STARTTLS ('tls'); 465 = SSL direto ('ssl')
   'SMTP_SEGURANCA' => 'tls',
   'SMTP_USUARIO'   => 'nao-responda@seudominio.com.br',
   'SMTP_SENHA'     => 'senha-do-smtp',
   ```
   O cliente SMTP do Somalto **verifica o certificado** do servidor (não aceita autoassinado) e se recusa
   a autenticar sem criptografia, exceto em `127.0.0.1`.
3. DNS do domínio, para os e-mails não caírem no spam:
   - **SPF** (TXT em `seudominio.com.br`): `v=spf1 include:_spf.seuprovedor.com.br -all` (o valor exato é do provedor).
   - **DKIM**: o provedor gera a chave; publique o TXT `seletor._domainkey.seudominio.com.br` indicado.
   - **DMARC** (TXT em `_dmarc.seudominio.com.br`): comece com `v=DMARC1; p=none; rua=mailto:dmarc@seudominio.com.br`
     e, depois de alguns dias sem falhas, passe para `p=quarantine`.
   - Se o IP da VPS envia direto, configure o **PTR (DNS reverso)** no painel da hospedagem.
4. Teste: peça "Esqueci minha senha" para um usuário com e-mail confirmado. Falhas ficam em
   `storage/logs/app-AAAA-MM.log` (a senha SMTP nunca é registrada).

Muitas VPS bloqueiam a porta 25 de saída; use 587 ou 465.

## 11. Tarefas agendadas (cron)

`sudo nano /etc/cron.d/somalto`:

```cron
SHELL=/bin/bash
PATH=/usr/local/sbin:/usr/local/bin:/usr/sbin:/usr/bin:/sbin:/bin
CRON_TZ=America/Cuiaba

# 06:00 — recorrências do mês e e-mails de lembrete (no máximo 1 por usuário por dia)
0 6 * * *   www-data  php /var/www/somalto/scripts/cron_diario.php >> /var/www/somalto/storage/logs/cron.log 2>&1

# 02:30 — backup do banco com rotação (7 diários + 4 semanais)
30 2 * * *  root      /var/www/somalto/scripts/backup.sh -c /etc/somalto/backup.cnf >> /var/log/somalto-backup.log 2>&1
```

Credenciais do backup (fora do projeto, só o root lê):

```bash
sudo mkdir -p /etc/somalto && sudo chmod 700 /etc/somalto
sudo tee /etc/somalto/backup.cnf > /dev/null <<'EOF'
[client]
user=somalto_backup
password=SENHA_FORTE_BACKUP
host=localhost
EOF
sudo chmod 600 /etc/somalto/backup.cnf

# credenciais de administrador para restauro (passo 14)
sudo tee /etc/somalto/admin.cnf > /dev/null <<'EOF'
[client]
user=somalto_admin
password=SENHA_FORTE_ADMIN
host=localhost
EOF
sudo chmod 600 /etc/somalto/admin.cnf

# Teste manual
sudo /var/www/somalto/scripts/backup.sh -c /etc/somalto/backup.cnf
sudo ls -l /var/backups/somalto/diario
sudo -u www-data php /var/www/somalto/scripts/cron_diario.php
```

O backup grava em `/var/backups/somalto` (dono root, permissão 700, arquivos 600), **fora da árvore
web**. O script cria a pasta com `install -d -m 700` e **recusa** um destino que não pertença ao usuário
que o executa, que seja gravável por grupo/outros ou que seja um link simbólico (proteção contra um
processo `www-data` comprometido redirecionar a escrita do root); o arquivo é gravado num temporário
(`mktemp`) no próprio destino e renomeado de forma atômica. Se usar `-d`, aponte para uma pasta do root,
nunca para dentro de `/var/www`. **Copie os backups para fora
da VPS** (outro servidor, armazenamento de objetos com criptografia, ex.: `rclone` ou `restic`):
backup na mesma máquina não protege contra perda do disco ou da conta da hospedagem.

## 12. fail2ban (opcional, recomendado)

```bash
sudo apt install -y fail2ban
sudo tee /etc/fail2ban/jail.d/somalto.local > /dev/null <<'EOF'
[sshd]
enabled = true

[nginx-botsearch]
enabled = true
logpath = /var/log/nginx/somalto.access.log

[nginx-limit-req]
enabled = false
EOF
sudo systemctl restart fail2ban && sudo fail2ban-client status
```

O login do Somalto já tem limite próprio, em janelas de 15 min: 5 tentativas por conta **e** IP, 30
por conta vindas de qualquer IP e 20 falhas por IP (IPv6 agrupado por /64), registrado na tabela
`limites`. Atrás de proxy, isso depende do IP real (passo 8.1).

## 13. Checklist de go-live

- [ ] `APP_AMBIENTE=producao`, `APP_URL` com `https://` e o domínio certo.
- [ ] `config/config.local.php` com `640 root:www-data` (bloco "ajustar permissões"); nenhuma senha em arquivo versionado.
- [ ] Aplicação conecta como `somalto_app` com GRANTs por tabela (sem DELETE; `auditoria` só SELECT, INSERT e UPDATE(ip, user_agent, detalhes); nada em `somalto.*`): `sudo mysql -e "SHOW GRANTS FOR 'somalto_app'@'localhost'"`.
- [ ] Usuário de backup com `SELECT, SHOW VIEW, TRIGGER, LOCK TABLES` (+ `EVENT` se não usar `-X`); dump contém as 9 triggers.
- [ ] Triggers anti-DELETE presentes: `sudo mysql -e "SELECT TRIGGER_NAME FROM information_schema.TRIGGERS WHERE TRIGGER_SCHEMA='somalto'"` (11 linhas).
- [ ] Código com dono root; só `storage/` gravável por `www-data`.
- [ ] `root`/`DocumentRoot` = `/var/www/somalto/public`; `https://.../config/config.php`, `/.git/`, `/storage/logs/` e `/../includes/` retornam 404/403.
- [ ] `fastcgi_param HTTP_PROXY ""` no Nginx; `open_basedir` no pool (recomendado).
- [ ] Access log sem query string: abra um link de redefinição e confira que o token **não** aparece em `/var/log/nginx/somalto.access.log`.
- [ ] Atrás da Cloudflare/proxy: *Perfil → Meus acessos* mostra o seu IP real (passo 8.1).
- [ ] HTTPS válido, redirecionamento de HTTP, HSTS presente; `display_errors=Off`, `expose_php=Off`.
- [ ] ufw ativo (22, 80, 443); MariaDB só em 127.0.0.1.
- [ ] Cadastro → e-mail de confirmação chega (e não cai no spam: SPF/DKIM/DMARC ok).
- [ ] "Esqueci minha senha" chega e o link funciona uma única vez.
- [ ] Cron diário rodou (veja `storage/logs/cron.log`) e backup gerado em `/var/backups/somalto` (root, 700); **restauro testado** num banco descartável.
- [ ] Cópia externa dos backups configurada.
- [ ] Página de privacidade com o **e-mail do responsável** preenchido (`public/privacidade.php`, troque `[e-mail do responsável]`).

## 14. Como atualizar

```bash
# 1) backup antes de tudo
sudo /var/www/somalto/scripts/backup.sh -c /etc/somalto/backup.cnf
# 2) código novo (ex.: git)
cd /var/www/somalto && sudo git pull       # ou rsync da nova versão, preservando config/config.local.php e storage/
# 3) permissões: rode o bloco "ajustar permissões" do passo 4 INTEIRO
#    (um "chown -R root:root" sozinho deixa o config.local.php ilegível ao PHP-FPM -> 500 em tudo)
# 4) banco (idempotente; a senha do somalto_admin é pedida sem eco)
sudo -u www-data env SOMALTO_ADMIN_USUARIO=somalto_admin php database/instalar.php
#    se a nota da versão citar tabela nova, aplique o GRANT indicado (passo 6)
# 5) recarregar o PHP (limpa o opcache)
sudo systemctl reload php8.x-fpm
# 6) conferir
curl -sI https://financas.seudominio.com.br/login.php | head -1     # espera HTTP/2 200
```

Se depois da atualização tudo responder 500, veja `/var/log/php8.x-fpm.log` (e o `somalto.error.log` do Nginx): a mensagem
`config/config.local.php existe mas não pode ser lido pelo PHP` indica permissões trocadas — rode o
bloco "ajustar permissões" de novo.

## 15. Como restaurar um backup

1. **Sempre teste primeiro num banco descartável:**
   ```bash
   sudo /var/www/somalto/scripts/restaurar_backup.sh -c /etc/somalto/admin.cnf \
        /var/backups/somalto/diario/somalto-AAAA-MM-DD_HHMMSS.sql.gz somalto_restauro_teste
   # digite "somalto_restauro_teste" para confirmar; confira as contagens exibidas
   sudo mysql -e "DROP DATABASE somalto_restauro_teste"
   ```
   (o `somalto_admin` só tem acesso a `somalto`; para o banco de teste use o root: `sudo ... -c /root/.my.cnf`
   ou crie as credenciais equivalentes.)
2. **Restauro real** (com o site em manutenção para ninguém gravar durante o processo):
   ```bash
   sudo systemctl stop nginx                  # ou devolva uma página de manutenção
   sudo /var/www/somalto/scripts/backup.sh -c /etc/somalto/backup.cnf   # cópia do estado atual, por segurança
   sudo /var/www/somalto/scripts/restaurar_backup.sh -c /etc/somalto/admin.cnf \
        /var/backups/somalto/diario/somalto-AAAA-MM-DD_HHMMSS.sql.gz somalto
   sudo systemctl start nginx
   ```
   O restauro recria tabelas e triggers a partir do arquivo. Como o dump roda com credenciais de
   administrador, o `restaurar_backup.sh` recusa arquivos que não sejam do root (ou de quem executa),
   graváveis por grupo/outros ou guardados numa pasta gravável por terceiros. Todos os usuários precisarão entrar de novo
   se a `versao_sessao` tiver mudado.

   No fim, o script reanonimiza as contas encerradas depois da data do backup
   (`scripts/reaplicar_encerramentos.php`, a partir de `storage/encerramentos.txt`). Esse passo roda
   como o **dono de `storage/`** (www-data), nunca como root, com as credenciais da aplicação. Se ele
   falhar, o script termina com erro: **não religue o site** antes de rodar de novo
   `sudo -u www-data php /var/www/somalto/scripts/reaplicar_encerramentos.php`. No banco de teste
   (passo 1) esse passo pode falhar porque o `somalto_app` não tem acesso a ele; nesse caso é esperado.
   Inclua `storage/encerramentos.txt` nas suas cópias externas: sem ele, a reanonimização não sabe
   quais contas foram encerradas depois do backup.

## 16. Onde olhar quando algo der errado

| O quê | Onde |
|---|---|
| Erros da aplicação e de e-mail | `/var/www/somalto/storage/logs/app-AAAA-MM.log` |
| Erros do PHP | `/var/www/somalto/storage/logs/php-erros.log`; erros antes de carregar a config (ex.: config ilegível) em `/var/log/php8.x-fpm.log` |
| Cron diário | `/var/www/somalto/storage/logs/cron.log` |
| Backup | `/var/log/somalto-backup.log` |
| Nginx | `/var/log/nginx/somalto.error.log` |
| Auditoria por usuário | tabela `auditoria` (também visível ao usuário em *Perfil → Meus acessos*) |

Configure `logrotate` para `storage/logs/*.log` se o volume crescer
(`/etc/logrotate.d/somalto` com `weekly`, `rotate 8`, `compress`, `su www-data www-data`).

## 17. Riscos aceitos

Comportamentos conhecidos, avaliados e mantidos por decisão de produto. Revise se o cenário mudar.

| Risco | Por que foi aceito | Mitigação atual |
|---|---|---|
| **Enumeração de e-mail pelo cadastro**: cadastrar um e-mail já usado dá uma resposta diferente, então dá para descobrir se alguém tem conta. | O fluxo de cadastro entra direto na conta recém-criada; uma resposta "neutra" exigiria mudar a experiência (confirmar antes de entrar). | Limite de **10 cadastros por IP por hora** (IPv6 por /64); depende do IP real atrás de proxy (8.1). |
| **Bloqueio temporário de login por conta**: um atacante que conhece o e-mail pode provocar bloqueio de 15 min. | Necessário contra força bruta distribuída. | O bloqueio é por **conta + IP** (5 tentativas): quem erra num IP não bloqueia a vítima em outro. Só **30 tentativas por conta vindas de qualquer IP** em 15 min bloqueiam a conta inteira. |
| **Tokens em URL** (confirmação de e-mail e redefinição de senha). | É o formato esperado de um link de e-mail. | Tokens de **uso único**, com validade de **1 h** (redefinição) e **48 h** (confirmação); `Referrer-Policy: no-referrer`; access log sem query string (passo 8); a confirmação exige clicar num botão (POST), então scanners de link não consomem o token. |

