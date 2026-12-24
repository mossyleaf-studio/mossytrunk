set -eu
for name in $(env | sed -n 's/^\(KELTA_[A-Za-z0-9_]*\)=.*/\1/p'); do unset "$name"; done
export COMPOSE_PROJECT_NAME=formal-mossytrunk-$$
here=$(cd "$(dirname "$0")" && pwd)
skill=.claude/skills/verify-mossytrunk-invariants
compose() { docker compose --progress quiet -f "$here/compose.yaml" "$@"; }
trap 'compose down --volumes --remove-orphans >/dev/null 2>&1 || true' EXIT
trap 'exit 129' HUP
trap 'exit 130' INT
trap 'exit 143' TERM

only=${1:-all}
case "$only" in all | history | edits | overlap) ;; *) echo "usage: sh check.sh [history | edits | overlap [\"first request\" \"second request\"]]" >&2; exit 2 ;; esac
[ "$#" -eq 0 ] || shift

docker volume create formal-mossytrunk-composer >/dev/null

status=0
if [ "$only" = all ] || [ "$only" = history ]; then
  compose run --rm -T -e SEED -e HISTORIES check php vendor/bin/phpunit -c "$skill/phpunit.xml" --display-all-issues || status=1
fi
if [ "$only" = all ] || [ "$only" = edits ]; then
  compose run --rm -T -e SEED -e HISTORIES -e LANES check sh "$skill/edits/run.sh" || status=1
fi
if [ "$only" = all ] || [ "$only" = overlap ]; then
  compose run --rm -T -e LANES check sh "$skill/overlap/run.sh" "$@" || status=1
fi
[ "$status" -eq 0 ] && echo "mossytrunk invariants: PASS, apart from the known findings" || echo "mossytrunk invariants: FAIL" >&2
exit "$status"
