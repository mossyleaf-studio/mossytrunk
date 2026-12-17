#!/bin/sh
DEPLOY_HOST=${DEPLOY_HOST:-debian@duprat.cloud}
DEPLOY_DIR=${DEPLOY_DIR:-/mnt/mossytrunk}
REMOTE_DOCKER=${REMOTE_DOCKER:-sudo -n docker}
here=$(dirname "$0")
psql_command="psql -U app app -X -q -v ON_ERROR_STOP=1 --csv"
out=$(mktemp)
trap 'rm -f "$out"' EXIT

run() {
    { echo 'BEGIN TRANSACTION READ ONLY;'; cat "$here/audit-figures.sql"; echo 'ROLLBACK;'; } | "$@"
}

if [ "$1" = "--local" ]; then
    run docker compose exec -T -e PGOPTIONS='-c default_transaction_read_only=on' database $psql_command > "$out"
else
    run ssh -o BatchMode=yes "$DEPLOY_HOST" "cd $DEPLOY_DIR && $REMOTE_DOCKER compose exec -T -e PGOPTIONS='-c default_transaction_read_only=on' database $psql_command" > "$out"
fi
status=$?

if [ "$status" -ne 0 ] || [ ! -s "$out" ]; then
    echo "The audit could not run" >&2
    exit 2
fi

cat "$out"
rows=$(($(wc -l < "$out") - 1))
if [ "$rows" -eq 0 ]; then
    echo "No row breaks a promise" >&2
    exit 0
fi
echo "$rows rows break a promise" >&2
exit 1
