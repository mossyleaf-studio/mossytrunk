set -eu
config=/work/.claude/skills/verify-mossytrunk-invariants/phpunit.xml
lanes=${LANES:-$(nproc)}

lane=0
pids=""
while [ "$lane" -lt "$lanes" ]; do
  LANE=$lane LANES=$lanes php vendor/bin/phpunit -c "$config" --do-not-cache-result --display-all-issues > "/tmp/history-$lane" 2>&1 &
  pids="$pids $!"
  lane=$((lane + 1))
done
lane=0
for pid in $pids; do
  if ! wait "$pid"; then
    cat "/tmp/history-$lane" >&2
    echo "history: FAIL" >&2
    exit 1
  fi
  lane=$((lane + 1))
done
echo "history: PASS, in $lanes lanes"
