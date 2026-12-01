#!/usr/bin/env bash
# Restaura um backup do Somalto (gerado por scripts/backup.sh) em um banco informado.
#
# Uso:
#   scripts/restaurar_backup.sh [-c ARQUIVO.cnf] ARQUIVO.sql.gz BANCO_DESTINO
#
#   -c  arquivo de opções do cliente MySQL com credenciais de ADMINISTRADOR (precisa criar banco,
#       tabelas e triggers). Padrão: /etc/somalto/admin.cnf se existir; senão ~/.my.cnf.
#   Variáveis: MYSQL (caminho do cliente; ex.: /opt/lampp/bin/mysql no XAMPP).
#
# ATENÇÃO: as tabelas existentes no banco destino são SUBSTITUÍDAS pelo conteúdo do backup.
# Prefira restaurar primeiro num banco de teste (ex.: somalto_restauro_teste), conferir, e só
# então restaurar no banco de produção com a aplicação em manutenção.
# O script pede que você digite o nome do banco destino para confirmar.
#
# Segurança: o dump é executado com credenciais de administrador, então quem puder alterar o
# arquivo consegue rodar SQL arbitrário no restauro. O script recusa um arquivo que não pertença
# ao usuário que executa (ou ao root), que seja gravável por grupo/outros ou que esteja numa pasta
# gravável por grupo/outros. Restaure só backups gerados por scripts/backup.sh em pasta protegida
# (ex.: /var/backups/somalto, dono root, 700) ou cópias externas cuja integridade você conferiu.

set -euo pipefail
umask 077

CNF=""
MYSQL="${MYSQL:-mysql}"

log() { printf '[%s] restauro: %s\n' "$(date '+%Y-%m-%d %H:%M:%S')" "$*"; }
falha() { log "ERRO: $*" >&2; exit 1; }
uso() { sed -n '2,22p' "$0" | sed 's/^# \{0,1\}//'; exit "${1:-0}"; }

while getopts ":c:h" opt; do
    case "$opt" in
        c) CNF="$OPTARG" ;;
        h) uso 0 ;;
        *) uso 2 ;;
    esac
done
shift $((OPTIND - 1))
[[ $# -eq 2 ]] || uso 2
ARQUIVO="$1"
BANCO="$2"

if [[ -z "$CNF" ]]; then
    if [[ -r /etc/somalto/admin.cnf ]]; then
        CNF=/etc/somalto/admin.cnf
    elif [[ -r "${HOME:-/root}/.my.cnf" ]]; then
        CNF="${HOME:-/root}/.my.cnf"
    else
        falha "nenhum arquivo de credenciais (use -c, /etc/somalto/admin.cnf ou ~/.my.cnf)"
    fi
fi
[[ -r "$CNF" ]] || falha "não consigo ler $CNF"
[[ -r "$ARQUIVO" ]] || falha "arquivo não encontrado: $ARQUIVO"
[[ -f "$ARQUIVO" ]] || falha "não é um arquivo comum: $ARQUIVO"

EU=$(id -u)
perm=$(stat -c '%a' -- "$CNF")
if [[ "${perm: -1}" != "0" ]]; then
    log "AVISO: $CNF pode ser lido por outros usuários (permissão $perm). Use chmod 600."
fi
# O arquivo (seguindo links) e a pasta onde ele está não podem ser alteráveis por terceiros.
real=$(readlink -f -- "$ARQUIVO")
read -r dono modo < <(stat -c '%u %a' -- "$real")
[[ "$dono" == "$EU" || "$dono" == "0" ]] || falha "backup $real pertence ao uid $dono (esperado root ou uid $EU)"
(( 8#$modo & 8#022 )) && falha "backup $real é gravável por grupo/outros (permissão $modo)"
# Todas as pastas acima do arquivo também (senão alguém poderia trocar o arquivo entre a verificação e a leitura).
d=$(dirname -- "$real")
while :; do
    read -r dono modo < <(stat -c '%u %a' -- "$d")
    [[ "$dono" == "$EU" || "$dono" == "0" ]] || falha "a pasta $d pertence ao uid $dono (esperado root ou uid $EU)"
    if (( 8#$modo & 8#022 )) && ! (( 8#$modo & 8#1000 )); then
        falha "a pasta $d é gravável por grupo/outros sem sticky bit (permissão $modo)"
    fi
    [[ "$d" == "/" ]] && break
    d=$(dirname -- "$d")
done
[[ "$BANCO" =~ ^[A-Za-z0-9_]{1,64}$ ]] || falha "nome de banco inválido: $BANCO"
command -v "$MYSQL" >/dev/null 2>&1 || falha "cliente mysql não encontrado ($MYSQL)"

log "verificando integridade de $ARQUIVO"
gzip -t "$real" || falha "arquivo corrompido"

tabelas=$("$MYSQL" --defaults-extra-file="$CNF" -N -B -e \
    "SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = '$BANCO'")
echo "Backup:  $ARQUIVO"
echo "Destino: banco '$BANCO' (tem $tabelas tabela(s) hoje — serão substituídas)"
printf 'Digite o nome do banco destino para confirmar: '
read -r resposta || resposta=""
[[ "$resposta" == "$BANCO" ]] || falha "confirmação não confere; nada foi feito"

"$MYSQL" --defaults-extra-file="$CNF" -e \
    "CREATE DATABASE IF NOT EXISTS \`$BANCO\` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci"
log "restaurando..."
gzip -dc "$real" | "$MYSQL" --defaults-extra-file="$CNF" --default-character-set=utf8mb4 "$BANCO"

usuarios=$("$MYSQL" --defaults-extra-file="$CNF" -N -B -e "SELECT COUNT(*) FROM \`$BANCO\`.usuarios")
movs=$("$MYSQL" --defaults-extra-file="$CNF" -N -B -e "SELECT COUNT(*) FROM \`$BANCO\`.movimentacoes")
gatilhos=$("$MYSQL" --defaults-extra-file="$CNF" -N -B -e \
    "SELECT COUNT(*) FROM information_schema.triggers WHERE trigger_schema = '$BANCO'")
log "concluído: $usuarios usuário(s), $movs movimentação(ões), $gatilhos trigger(s) anti-DELETE"

# LGPD: contas encerradas depois da data deste backup voltaram com dados pessoais; reanonimiza.
# Roda com o dono de storage/ (o usuário do PHP), nunca como root: storage/ é gravável por esse
# usuário, e um processo root seguiria links simbólicos plantados ali. Falha aqui é erro: o site
# não deve voltar com dados de contas encerradas.
PHP_BIN="${PHP:-php}"
RAIZ="$(cd -- "$(dirname -- "$0")/.." && pwd)"
command -v "$PHP_BIN" >/dev/null 2>&1 \
    || falha "PHP não encontrado; rode scripts/reaplicar_encerramentos.php (como o usuário do PHP) antes de liberar o site"
CMD=(env SOMALTO_DB_NOME="$BANCO" "$(command -v "$PHP_BIN")" "$RAIZ/scripts/reaplicar_encerramentos.php")
if [[ "$EU" == "0" ]]; then
    DONO_STORAGE=$(stat -c '%U' -- "$RAIZ/storage")
    [[ "$DONO_STORAGE" != "root" ]] || falha "storage/ pertence ao root; ajuste o dono para o usuário do PHP (ex.: www-data)"
    CMD=(runuser -u "$DONO_STORAGE" -- "${CMD[@]}")
fi
"${CMD[@]}" || falha "a reanonimização de contas encerradas falhou; corrija e rode scripts/reaplicar_encerramentos.php antes de liberar o site"
log "reanonimização de contas encerradas concluída"
