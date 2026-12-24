#!/bin/sh
set -eu

fail() {
    echo "$1" >&2
    exit 1
}

in_database() {
    compose=$1
    shift
    $compose exec -T database sh -c "$1"
}

sql() {
    in_database "$1" "psql -U \"\$POSTGRES_USER\" -d \"\$POSTGRES_DB\" -X -At -F ' ' -v ON_ERROR_STOP=1 -c \"$2\""
}

row_counts() {
    sql "$1" "SELECT table_schema || '.' || table_name, (xpath('/row/c/text()', query_to_xml(format('SELECT count(*) AS c FROM %I.%I', table_schema, table_name), false, true, '')))[1] FROM information_schema.tables WHERE table_type = 'BASE TABLE' AND table_schema NOT IN ('pg_catalog', 'information_schema') ORDER BY 1"
}

dump() {
    in_database "$1" 'pg_dump -U "$POSTGRES_USER" -d "$POSTGRES_DB" -Fc' > "$2"
}

set_major() {
    { grep -v '^POSTGRES_MAJOR=' .env > .env.next || [ $? = 1 ]; } \
        && { [ -z "$1" ] || echo "POSTGRES_MAJOR=$1" >> .env.next; } \
        && mv .env.next .env
}

back_to_18() {
    set +e
    trap '' PIPE
    echo "The upgrade failed: starting PostgreSQL 18 again, its data was not touched." >&2
    rm -f .env.upgrade
    if grep -q '^POSTGRES_MAJOR=' .env && ! set_major ""; then
        echo ".env could not be written and still says PostgreSQL 19: free some space, remove POSTGRES_MAJOR from .env, then run docker compose up -d." >&2
        return
    fi
    $dc rm -sf database
    $dc up -d --wait
}

upgrade() {
    grep -q POSTGRES_MAJOR compose.yaml || fail "compose.yaml is older than the upgrade: run make deploy first."
    ! grep -q '^POSTGRES_MAJOR=19' .env || fail ".env already says PostgreSQL 19."
    version=$(sql "$dc" 'SHOW server_version_num') || fail "The database does not answer: start the stack first."
    [ "${version%????}" = 18 ] || fail "The running database is not PostgreSQL 18."

    printf 'POSTGRES_MAJOR=19\nPOSTGRES_UPGRADING=1\n' > .env.upgrade
    next="$dc --env-file .env --env-file .env.upgrade"
    $next pull database
    backup=before-19-$(date +%Y%m%d-%H%M%S).dump

    trap back_to_18 EXIT
    trap 'exit 1' HUP INT TERM PIPE
    $dc stop app
    row_counts "$dc" > rows-18.txt
    [ -s rows-18.txt ] || fail "No table found."
    dump "$dc" "$backup" || { rm -f "$backup"; fail "The dump failed."; }
    $dc rm -sf database
    project=$($dc config | sed -n 's/^name: //p')
    leftover=$($docker volume ls -q --filter "label=com.docker.compose.project=$project" --filter label=com.docker.compose.volume=database_data_19)
    [ -z "$leftover" ] || $docker volume rm "$leftover"
    $next up -d --wait database
    in_database "$next" 'pg_restore -U "$POSTGRES_USER" -d "$POSTGRES_DB" --exit-on-error' < "$backup"
    row_counts "$next" > rows-19.txt
    echo "Rows per table, PostgreSQL 18 then 19:"
    cat rows-18.txt
    diff rows-18.txt rows-19.txt || fail "The row counts differ."
    echo "identical on PostgreSQL 19"
    $next exec -T database touch /var/lib/postgresql/.upgraded
    set_major 19
    rm .env.upgrade
    $dc up -d --wait
    trap - EXIT
    echo "Upgraded to PostgreSQL 19. Backup: $backup"
}

rollback() {
    grep -q '^POSTGRES_MAJOR=19' .env || fail ".env does not say PostgreSQL 19: nothing to roll back."
    $dc run --rm --no-deps -T --entrypoint test database -f /mnt/database_18/18/docker/PG_VERSION \
        || fail "There is no PostgreSQL 18 data to go back to."
    $dc stop app
    backup=after-19-$(date +%Y%m%d-%H%M%S).dump
    if dump "$dc" "$backup"; then
        kept="What was written since the upgrade is only in $backup."
    else
        rm -f "$backup"
        echo "PostgreSQL 19 could not be dumped, going back anyway." >&2
        kept="What was written since the upgrade could not be dumped: it is only in the database_data_19 volume, which the next upgrade deletes."
    fi
    set_major "" || fail ".env could not be written and still says PostgreSQL 19, the app is stopped: free some space, then run rollback again."
    $dc exec -T database rm -f /var/lib/postgresql/.upgraded || true
    $dc up -d --wait
    echo "Back on PostgreSQL 18. $kept"
}

main() {
    case "${1:-}" in
        upgrade | rollback) ;;
        *) fail "usage: sh deploy/upgrade-postgres.sh upgrade|rollback [--here]" ;;
    esac
    if [ "${2:-}" != "--here" ]; then
        exec ssh -o BatchMode=yes "${DEPLOY_HOST:-debian@duprat.cloud}" \
            "cd ${DEPLOY_DIR:-/mnt/mossytrunk} && REMOTE_DOCKER='${REMOTE_DOCKER:-sudo -n docker}' sh -s -- $1 --here" < "$0"
    fi
    exec < /dev/null
    umask 077
    docker=${REMOTE_DOCKER:-docker}
    dc="$docker compose"
    "$1"
}

main "$@"; exit
