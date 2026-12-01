# Somalto — instalação no ambiente de desenvolvimento (XAMPP)

Para rodar o Somalto na sua máquina com o XAMPP (Linux, em `/opt/lampp`). Os padrões de banco de
`config/config.php` servem para este ambiente (MariaDB em `127.0.0.1:3306`, usuário `root` sem senha,
banco `somalto`, e-mails gravados em arquivo), **mas o ambiente padrão é `producao`**: sem configuração
local, a web se recusa a rodar com `root` sem senha (responde 500 e registra
`configuração de produção ausente` no log). Para desenvolver, ative o modo `dev` explicitamente:

```bash
cp config/config.local.dev.php.example config/config.local.php   # APP_AMBIENTE=dev, root sem senha, e-mail em arquivo
```

(`config/config.local.php` não é versionado. Nesta máquina ele já existe.) Alternativa sem arquivo:
`SOMALTO_APP_AMBIENTE=dev` na linha do servidor. Nunca leve esse arquivo para produção — lá se usa
`config.local.php.example` (veja `docs/DEPLOY.md`).

## 1. Subir o MariaDB do XAMPP

```bash
sudo /opt/lampp/lampp startmysql      # ou: sudo /opt/lampp/lampp start (Apache + MySQL)
```

## 2. Criar/atualizar o banco

Na pasta do projeto:

```bash
/opt/lampp/bin/php database/instalar.php
# Banco 'somalto' pronto: 11 tabelas e 11 trigger(s) anti-DELETE.
```

Para um banco separado (ex.: testes manuais): `/opt/lampp/bin/php database/instalar.php --banco=somalto_dev2`
(e rode o servidor com `SOMALTO_DB_NOME=somalto_dev2`). Não use `somalto_teste`: os testes automatizados o apagam.

## 3. Rodar o servidor de desenvolvimento

```bash
/opt/lampp/bin/php -S 127.0.0.1:8090 -t public
```

Abra <http://127.0.0.1:8090>. A porta 8090 é a mesma de `APP_URL` (usada nos links dos e-mails);
se usar outra, rode com `SOMALTO_APP_URL=http://127.0.0.1:PORTA`.

Para sobrescrever qualquer configuração sem editar arquivos, use variáveis `SOMALTO_<CHAVE>`, por exemplo:

```bash
SOMALTO_DB_NOME=somalto_dev2 SOMALTO_APP_URL=http://127.0.0.1:8091 /opt/lampp/bin/php -S 127.0.0.1:8091 -t public
```

## 4. Testes automatizados

```bash
/opt/lampp/bin/php tests/executar.php            # todos
/opt/lampp/bin/php tests/executar.php login      # só os que casam com o filtro
```

Os testes apagam e recriam do zero o banco descartável **`somalto_teste`** (nunca tocam no `somalto`)
e usam e-mail em arquivo.

## 5. phpMyAdmin

Com o Apache do XAMPP ligado: <http://localhost/phpmyadmin> → banco `somalto`.
Lembre: **não há DELETE** no Somalto — os triggers recusam exclusões (`Exclusao proibida (RNF02)`).
Para "apagar" use mudança de status, como o sistema faz.

## 6. E-mails no desenvolvimento

Com `MAIL_MODO=arquivo` (padrão), cada e-mail vira um arquivo `.eml` em `storage/emails/`
(permissão 600). Abra no Thunderbird/Evolution ou veja o texto:

```bash
ls -t storage/emails | head
python3 -c 'import email,sys; m=email.message_from_file(open(sys.argv[1]))
[print(p.get_payload(decode=True).decode()) for p in m.walk() if p.get_content_type()=="text/plain"]' storage/emails/ARQUIVO.eml
```

Os links usam `APP_URL`. Para testar SMTP de verdade, preencha `MAIL_MODO=smtp` e `SMTP_*` em
`config/config.local.php` (veja `docs/DEPLOY.md`, seção E-mail).

## 7. Tarefa diária e backup

```bash
/opt/lampp/bin/php scripts/cron_diario.php                    # recorrências + lembretes de hoje
/opt/lampp/bin/php scripts/cron_diario.php --data=2026-12-01  # simula outro dia (idempotente)
```

Backup local (o mysqldump do XAMPP precisa de `-X`: as tabelas de sistema do MariaDB do XAMPP são
antigas e o event scheduler vem desligado). Guarde os backups **fora da pasta do projeto** (nunca em
`storage/`, que pode acabar exposta se a raiz web for a pasta do projeto):

```bash
printf '[client]\nuser=root\nhost=127.0.0.1\n' > ~/.somalto-dev.cnf && chmod 600 ~/.somalto-dev.cnf
install -d -m 700 ~/somalto-backups
MYSQLDUMP=/opt/lampp/bin/mysqldump scripts/backup.sh -X -c ~/.somalto-dev.cnf -d ~/somalto-backups
echo somalto_restauro_teste | MYSQL=/opt/lampp/bin/mysql \
    scripts/restaurar_backup.sh -c ~/.somalto-dev.cnf ~/somalto-backups/diario/ARQUIVO.sql.gz somalto_restauro_teste
/opt/lampp/bin/mysql -uroot -h127.0.0.1 -e "DROP DATABASE somalto_restauro_teste"
```

O `backup.sh` recusa um destino que não seja seu, que seja gravável por grupo/outros (ex.: 777) ou
que seja link simbólico; se a pasta não existir, ele a cria com permissão 700. O
`restaurar_backup.sh` recusa arquivos de outro usuário ou graváveis por terceiros.

## 8. Conferências rápidas

```bash
for f in includes/*.php public/*.php scripts/*.php database/*.php; do /opt/lampp/bin/php -l "$f"; done
bash -n scripts/backup.sh && bash -n scripts/restaurar_backup.sh
```

Logs: `storage/logs/app-AAAA-MM.log` (aplicação, e-mail, cron) e `storage/logs/php-erros.log`.
Regras de código: `docs/CONTRATO-DEV.md`.
