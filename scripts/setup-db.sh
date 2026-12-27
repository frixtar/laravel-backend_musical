#!/usr/bin/env bash
# Prepara la base de datos de la Biblioteca Musical en el PostgreSQL existente
# (contenedor "postgres" del compose de sistema-sicanet-pld, el mismo que ve pgAdmin):
#   1. Comprueba que el contenedor "postgres" está en marcha.
#   2. Crea el usuario "biblioteca" (o sincroniza su contraseña con compose.yaml).
#   3. Crea las bases "biblioteca" y "biblioteca_test" y sus extensiones.
#   4. Aplica el changelog de Liquibase (tablas del dominio).
#   5. Ejecuta las migraciones de Laravel (tokens, sesiones, colas, caché).
#
# Uso:
#   ./scripts/setup-db.sh            # idempotente: se puede repetir sin perder datos
#   ./scripts/setup-db.sh --seed     # además carga roles, permisos y usuarios demo en "biblioteca"
#   ./scripts/setup-db.sh --fresh    # BORRA ambas bases y las recrea desde cero (pide confirmación)
set -euo pipefail

cd "$(dirname "$0")/.."

CONTAINER="postgres"          # servidor compartido de sistema-sicanet-pld
ADMIN_USER="postgres"         # superusuario de ese servidor (acceso local por socket)
DB_USER="biblioteca"
DATABASES=("biblioteca" "biblioteca_test")
EXTENSIONS=("unaccent" "pg_trgm" "pgcrypto")
SEED=false
FRESH=false

usage() {
    sed -n '2,14p' "$0" | sed 's/^# \{0,1\}//'
}

for arg in "$@"; do
    case "$arg" in
        --seed) SEED=true ;;
        --fresh) FRESH=true ;;
        -h | --help) usage; exit 0 ;;
        *) echo "Opción desconocida: $arg" >&2; usage >&2; exit 1 ;;
    esac
done

step() { printf '\n==> %s\n' "$*"; }

# psql como superusuario dentro del contenedor (socket local, sin contraseña).
psql_admin() {
    local database="$1"
    shift
    docker exec -i "$CONTAINER" psql -v ON_ERROR_STOP=1 -U "$ADMIN_USER" -d "$database" -Atq "$@"
}

# El contenedor PHP escribe en el proyecto con tu usuario, no como root.
export UID
GID="$(id -g)"
export GID

step "Comprobando el contenedor $CONTAINER"
if [[ "$(docker inspect -f '{{.State.Running}}' "$CONTAINER" 2>/dev/null)" != "true" ]]; then
    echo "El contenedor '$CONTAINER' no está en marcha." >&2
    echo "Levántalo desde /home/frix/Escritorio/Modulo/sistema-sicanet-pld con: docker compose up -d postgres" >&2
    exit 1
fi
echo "En marcha."

step "Usuario $DB_USER"
PASSWORD="$(sed -n 's/^x-db-password: &db_password //p' compose.yaml)"
if [[ -z "$PASSWORD" ]]; then
    echo "No se encontró x-db-password en compose.yaml." >&2
    exit 1
fi
ESCAPED_PASSWORD="${PASSWORD//\'/\'\'}"
if [[ -z "$(psql_admin postgres -c "SELECT 1 FROM pg_roles WHERE rolname = '$DB_USER'")" ]]; then
    psql_admin postgres -c "CREATE ROLE \"$DB_USER\" LOGIN PASSWORD '$ESCAPED_PASSWORD'"
    echo "Creado."
else
    psql_admin postgres -c "ALTER ROLE \"$DB_USER\" LOGIN PASSWORD '$ESCAPED_PASSWORD'"
    echo "Ya existía; contraseña sincronizada con compose.yaml."
fi

if $FRESH; then
    echo
    echo "ATENCIÓN: --fresh borrará por completo: ${DATABASES[*]}"
    read -r -p "Escribe 'si' para continuar: " answer
    if [[ "$answer" != "si" ]]; then
        echo "Cancelado. No se borró nada."
        exit 1
    fi
fi

for db in "${DATABASES[@]}"; do
    step "Base de datos: $db"

    if $FRESH; then
        psql_admin postgres -c "DROP DATABASE IF EXISTS \"$db\" WITH (FORCE)"
        echo "Eliminada."
    fi

    if [[ -z "$(psql_admin postgres -c "SELECT 1 FROM pg_database WHERE datname = '$db'")" ]]; then
        psql_admin postgres -c "CREATE DATABASE \"$db\" OWNER \"$DB_USER\""
        echo "Creada."
    else
        echo "Ya existía."
    fi

    # Las extensiones las crea el superusuario; el changelog usa IF NOT EXISTS y no falla.
    for extension in "${EXTENSIONS[@]}"; do
        psql_admin "$db" -c "CREATE EXTENSION IF NOT EXISTS \"$extension\""
    done

    echo "Aplicando changelog de Liquibase…"
    LIQUIBASE_DB="$db" docker compose run --rm liquibase 2>&1 \
        | grep -E '^(Run:|Previously run:|Liquibase: Update has been successful)|ERROR|Unexpected error' \
        || { echo "Liquibase falló en $db." >&2; exit 1; }

    echo "Ejecutando migraciones de Laravel…"
    docker compose run --rm -e DB_DATABASE="$db" php php artisan migrate --force --no-interaction 2>&1 \
        | grep -v -E '^\s*$| Container '
done

if $SEED; then
    step "Cargando roles, permisos y usuarios demo en biblioteca"
    docker compose run --rm -e DB_DATABASE=biblioteca php php artisan db:seed --force --no-interaction 2>&1 \
        | grep -v -E '^\s*$| Container '
fi

step "Tablas creadas"
for db in "${DATABASES[@]}"; do
    tables="$(psql_admin "$db" -c \
        "SELECT string_agg(tablename, ', ' ORDER BY tablename) FROM pg_tables WHERE schemaname = 'public'")"
    printf '%s: %s\n' "$db" "$tables"
done

cat <<'EOF'

Listo. Conexión desde pgAdmin:
  Host:     postgres
  Puerto:   5432
  Base:     biblioteca
  Usuario:  biblioteca
  Clave:    la de x-db-password en compose.yaml
Desde el equipo (DBeaver, psql, Laravel): host 127.0.0.1, puerto 5433.
EOF
