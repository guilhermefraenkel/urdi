#!/bin/sh
# Urdi · tarefas do servidor depois de enviar um pacote, para hospedagens sem SSH.
# Rode uma vez pelo Cron do cPanel e leia storage/logs/publicacao.log.
# Uso: sh $HOME/<pasta da Urdi>/bin/publicar.sh [e-mail "Nome" da conta administradora]
# Sem e-mail: só aplica as migrações e confere o que a web enxerga (atualizações).
cd "$(dirname "$0")/.." || exit 1
LOG=storage/logs/publicacao.log
PHP=""
for p in /usr/local/bin/ea-php84 /usr/local/bin/ea-php83 /usr/local/bin/ea-php82 \
         /opt/cpanel/ea-php84/root/usr/bin/php /opt/cpanel/ea-php83/root/usr/bin/php /opt/cpanel/ea-php82/root/usr/bin/php \
         /usr/local/bin/php /usr/bin/php; do
    if [ -x "$p" ]; then PHP="$p"; break; fi
done
{
    echo "=== $(date) ==="
    echo "PHP: $PHP"
    "$PHP" -v | head -n 1
    "$PHP" bin/urdi migrar
    "$PHP" bin/urdi migrar:situacao
    if [ -n "$1" ]; then "$PHP" bin/urdi conta:admin --email="$1" --nome="${2:-$1}"; fi
    "$PHP" bin/urdi verificar-publica
    echo "=== fim ==="
} >> "$LOG" 2>&1
