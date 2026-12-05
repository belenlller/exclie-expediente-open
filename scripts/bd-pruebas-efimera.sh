#!/usr/bin/env bash
# BD de pruebas efímera para el expediente (SGSI A.8.31: separación de entornos).
# Levanta una MariaDB propia en 127.0.0.1:3320 con datos en /tmp, sin servicio del sistema,
# para que la suite nunca use una base de datos de desarrollo o de producción.
#
#   scripts/bd-pruebas-efimera.sh start   # crea e inicia; imprime las variables a exportar
#   scripts/bd-pruebas-efimera.sh stop    # detiene y borra los datos de /tmp
#
# Uso típico:
#   eval "$(scripts/bd-pruebas-efimera.sh start)"
#   DB_DATABASE=test_mitema SCOUT_DRIVER=null php artisan test
set -euo pipefail

BIN="${MARIADB_BIN:-/opt/homebrew/opt/mariadb/bin}"
DIR="${BD_PRUEBAS_DIR:-/tmp/exclie-bd-pruebas}"
PORT="${BD_PRUEBAS_PORT:-3320}"
USER_T="exclie_test"
PASS_T="solo-pruebas-local"   # no es secreto: instancia local, efímera, solo bases test_*

cliente() { "$BIN/mariadb" -uroot -S "$DIR/sock" "$@"; }

case "${1:-}" in
  start)
    if ! cliente -e 'select 1' >/dev/null 2>&1; then
      mkdir -p "$DIR/data"
      if [ ! -d "$DIR/data/mysql" ]; then
        "$BIN/mariadb-install-db" --datadir="$DIR/data" \
          --auth-root-authentication-method=normal --skip-test-db >"$DIR/install.log" 2>&1
      fi
      nohup "$BIN/mariadbd" --no-defaults --datadir="$DIR/data" --port="$PORT" \
        --bind-address=127.0.0.1 --socket="$DIR/sock" --skip-name-resolve \
        --innodb-buffer-pool-size=512M --max-connections=200 >"$DIR/server.log" 2>&1 &
      for _ in $(seq 1 30); do cliente -e 'select 1' >/dev/null 2>&1 && break; sleep 1; done
      cliente -e "CREATE USER IF NOT EXISTS '$USER_T'@'127.0.0.1' IDENTIFIED BY '$PASS_T';
                  GRANT ALL ON \`test\\_%\`.* TO '$USER_T'@'127.0.0.1';" >&2
    fi
    echo "export DB_CONNECTION=mysql DB_HOST=127.0.0.1 DB_PORT=$PORT DB_USERNAME=$USER_T DB_PASSWORD=$PASS_T"
    ;;
  stop)
    cliente -e 'shutdown' 2>/dev/null || true
    sleep 2
    case "$DIR" in /tmp/*|/private/tmp/*) rm -rf "$DIR" ;; esac
    ;;
  *) echo "uso: $0 start|stop" >&2; exit 2 ;;
esac
