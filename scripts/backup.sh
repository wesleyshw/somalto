#!/usr/bin/env bash
# Backup do banco do Somalto (MariaDB/MySQL) com rotação.
#
# Uso:
#   scripts/backup.sh [-c ARQUIVO.cnf] [-d DESTINO] [-b BANCO] [-X]
#
#   -c  arquivo de opções do cliente MySQL com as credenciais ([client] user=... password=...).
#       Padrão: /etc/somalto/backup.cnf se existir; senão ~/.my.cnf. A senha NUNCA vai na linha de comando.
#   -d  diretório de destino (padrão /var/backups/somalto ou $SOMALTO_BACKUP_DESTINO). Precisa pertencer
#       ao usuário que executa, não ser gravável por grupo/outros nem ser link simbólico (o script
#       recusa); se não existir, é criado com permissão 700. Nunca use uma pasta do projeto/web.
#   -b  nome do banco (padrão somalto ou $SOMALTO_DB_NOME).
#   -X  modo compatível: sem --routines/--events. Só para ambientes de desenvolvimento cujo MariaDB
#       tem tabelas de sistema antigas ou event scheduler desligado (ex.: XAMPP sem mysql_upgrade),
#       onde o mysqldump falha em SHOW EVENTS / SHOW FUNCTION STATUS. O Somalto não usa rotinas nem eventos;
#       as triggers anti-DELETE continuam no backup.
#   Variáveis: MYSQLDUMP (caminho do mysqldump; ex.: /opt/lampp/bin/mysqldump no XAMPP).
#
# Resultado: DESTINO/diario/somalto-AAAA-MM-DD_HHMMSS.sql.gz (mantém os 7 mais recentes)
#            DESTINO/semanal/... cópia feita aos domingos (mantém as 4 mais recentes)
#
# Exemplo de /etc/somalto/backup.cnf (chmod 600, dono root):
#   [client]
#   user=somalto_backup
#   password=SENHA_FORTE
#   host=localhost
#
# Exemplo de crontab do root (/etc/cron.d/somalto):
#   30 2 * * * root /var/www/somalto/scripts/backup.sh -c /etc/somalto/backup.cnf >> /var/log/somalto-backup.log 2>&1

set -euo pipefail
umask 077

CNF=""
DESTINO="${SOMALTO_BACKUP_DESTINO:-/var/backups/somalto}"
BANCO="${SOMALTO_DB_NOME:-somalto}"
MYSQLDUMP="${MYSQLDUMP:-mysqldump}"
EXTRAS=(--routines --events)
MANTER_DIARIOS=7
MANTER_SEMANAIS=4

uso() { sed -n '2,27p' "$0" | sed 's/^# \{0,1\}//'; exit "${1:-0}"; }
log() { printf '[%s] backup: %s\n' "$(date '+%Y-%m-%d %H:%M:%S')" "$*"; }
falha() { log "ERRO: $*" >&2; exit 1; }

while getopts ":c:d:b:Xh" opt; do
    case "$opt" in
        c) CNF="$OPTARG" ;;
        d) DESTINO="$OPTARG" ;;
        b) BANCO="$OPTARG" ;;
        X) EXTRAS=(--skip-routines --skip-events) ;;
        h) uso 0 ;;
        *) uso 2 ;;
    esac
done

if [[ -z "$CNF" ]]; then
    if [[ -r /etc/somalto/backup.cnf ]]; then
        CNF=/etc/somalto/backup.cnf
    elif [[ -r "${HOME:-/root}/.my.cnf" ]]; then
        CNF="${HOME:-/root}/.my.cnf"
    else
        falha "nenhum arquivo de credenciais (use -c, /etc/somalto/backup.cnf ou ~/.my.cnf)"
    fi
fi
[[ -r "$CNF" ]] || falha "não consigo ler $CNF"
[[ "$BANCO" =~ ^[A-Za-z0-9_]{1,64}$ ]] || falha "nome de banco inválido: $BANCO"
command -v "$MYSQLDUMP" >/dev/null 2>&1 || falha "mysqldump não encontrado ($MYSQLDUMP)"

# Alerta se o arquivo de credenciais puder ser lido por outros usuários.
perm=$(stat -c '%a' "$CNF")
if [[ "${perm: -1}" != "0" ]]; then
    log "AVISO: $CNF pode ser lido por outros usuários (permissão $perm). Use chmod 600."
fi

# ---------------------------------------------------------------- destino seguro
# O script costuma rodar como root. Um destino que outro usuário consiga alterar (ex.: uma pasta
# de www-data) permitiria trocar um diretório por link simbólico e fazer o root escrever ou mudar
# permissões fora dali. Por isso: o destino (e cada pasta acima dele) precisa pertencer ao usuário
# que executa ou ao root, não pode ser gravável por grupo/outros (exceto pastas com sticky bit,
# como /tmp, nas ancestrais) e o destino e as subpastas não podem ser links simbólicos.
EU=$(id -u)

# Recusa link simbólico, dono diferente de quem executa e escrita por grupo/outros.
conferir_pasta_propria() {
    local p="$1" dono modo
    [[ -L "$p" ]] && falha "destino é um link simbólico (recusado): $p"
    [[ -d "$p" ]] || falha "destino não é um diretório: $p"
    read -r dono modo < <(stat -c '%u %a' -- "$p")
    [[ "$dono" == "$EU" ]] || falha "destino $p pertence ao uid $dono, não ao usuário que executa (uid $EU)"
    (( 8#$modo & 8#022 )) && falha "destino $p é gravável por grupo/outros (permissão $modo)"
    return 0
}

# Cada pasta acima do destino: dono root ou quem executa; se gravável por grupo/outros, só com sticky bit.
conferir_ancestrais() {
    local d dono modo
    d=$(cd -P -- "$1" 2>/dev/null && pwd) || falha "pasta inexistente: $1"
    while :; do
        read -r dono modo < <(stat -c '%u %a' -- "$d")
        if [[ "$dono" != "0" && "$dono" != "$EU" ]]; then
            falha "pasta $d (acima do destino) pertence ao uid $dono; escolha um destino fora de pastas de outros usuários"
        fi
        if (( 8#$modo & 8#022 )) && ! (( 8#$modo & 8#1000 )); then
            falha "pasta $d (acima do destino) é gravável por grupo/outros sem sticky bit (permissão $modo)"
        fi
        [[ "$d" == "/" ]] && break
        d=$(dirname -- "$d")
    done
}

DESTINO="${DESTINO%/}"
[[ -n "$DESTINO" ]] || falha "destino inválido"
conferir_ancestrais "$(dirname -- "$DESTINO")"
if [[ ! -e "$DESTINO" && ! -L "$DESTINO" ]]; then
    install -d -m 700 -- "$DESTINO"
fi
conferir_pasta_propria "$DESTINO"
chmod 700 -- "$DESTINO"
for sub in diario semanal; do
    if [[ ! -e "$DESTINO/$sub" && ! -L "$DESTINO/$sub" ]]; then
        install -d -m 700 -- "$DESTINO/$sub"
    fi
    conferir_pasta_propria "$DESTINO/$sub"
    chmod 700 -- "$DESTINO/$sub"
done

# ---------------------------------------------------------------- dump
carimbo=$(date '+%Y-%m-%d_%H%M%S')
final="$DESTINO/diario/${BANCO}-${carimbo}.sql.gz"
[[ -e "$final" || -L "$final" ]] && falha "já existe $final; tente de novo em 1 segundo"
# Arquivo temporário criado com nome imprevisível (O_EXCL) dentro do próprio destino; o mv no
# mesmo sistema de arquivos é atômico, então nunca existe um .sql.gz pela metade.
parcial=$(mktemp -- "$DESTINO/diario/.${BANCO}-${carimbo}.XXXXXX.parcial")
trap 'rm -f -- "$parcial"' EXIT

log "iniciando dump de '$BANCO' -> $final"
"$MYSQLDUMP" --defaults-extra-file="$CNF" \
    --single-transaction --quick --triggers --hex-blob "${EXTRAS[@]}" \
    --no-tablespaces --default-character-set=utf8mb4 \
    "$BANCO" | gzip -9 >> "$parcial"

gzip -t "$parcial" || falha "arquivo gerado está corrompido"
# Um dump completo termina com a linha "-- Dump completed".
gzip -dc "$parcial" | tail -n 1 | grep -q 'Dump completed' || falha "dump incompleto (sem 'Dump completed')"
mv -T -- "$parcial" "$final"
trap - EXIT
log "ok: $(du -h "$final" | cut -f1)"

# Cópia semanal aos domingos (também via temporário + mv atômico).
if [[ "$(date '+%u')" == "7" ]]; then
    semanal_tmp=$(mktemp -- "$DESTINO/semanal/.${BANCO}-${carimbo}.XXXXXX.parcial")
    trap 'rm -f -- "$semanal_tmp"' EXIT
    cat -- "$final" >> "$semanal_tmp"
    touch -r "$final" -- "$semanal_tmp"
    mv -T -- "$semanal_tmp" "$DESTINO/semanal/${BANCO}-${carimbo}.sql.gz"
    trap - EXIT
    log "cópia semanal feita"
fi

# Rotação: mantém os N mais recentes de cada pasta (nomes ordenam por data).
rotacionar() {
    local pasta="$1" manter="$2"
    find "$pasta" -maxdepth 1 -type f -name "${BANCO}-*.sql.gz" -printf '%f\n' | sort -r \
        | tail -n +"$((manter + 1))" | while IFS= read -r velho; do
            rm -f -- "$pasta/$velho"
            log "removido backup antigo: $pasta/$velho"
        done
}
rotacionar "$DESTINO/diario" "$MANTER_DIARIOS"
rotacionar "$DESTINO/semanal" "$MANTER_SEMANAIS"
log "concluído"
