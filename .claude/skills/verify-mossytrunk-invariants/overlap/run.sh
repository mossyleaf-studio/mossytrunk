set -eu
export LC_ALL=C
here=/work/.claude/skills/verify-mossytrunk-invariants/overlap
lanes=${LANES:-6}
php bin/console doctrine:database:drop --force --if-exists --quiet
php bin/console doctrine:database:create --quiet
php bin/console doctrine:migrations:migrate --no-interaction --quiet
php "$here/lanes.php" "$lanes"

if [ "$#" -eq 2 ]; then
  TEST_TOKEN=0 exec php "$here/check.php" --first="$1" --second="$2"
fi

lane=0
pids=""
while [ "$lane" -lt "$lanes" ]; do
  TEST_TOKEN=$lane php "$here/check.php" --lane="$lane" --lanes="$lanes" > "/tmp/lane-$lane" 2>&1 &
  pids="$pids $!"
  lane=$((lane + 1))
done
crashed=0
for pid in $pids; do wait "$pid" || crashed=1; done
if [ "$crashed" -eq 1 ]; then
  grep -hvE '^(ok|BROKEN)' /tmp/lane-* >&2 || true
  echo "overlap: CHECK BROKEN, it did not run to the end (above)" >&2
  exit 2
fi

pairs=$(cat /tmp/lane-* | grep -cE '^(ok|BROKEN)')
cat /tmp/lane-* | sed -n 's/^BROKEN	//p' | sort > /tmp/broken
sort "$here/known.txt" > /tmp/known
comm -23 /tmp/broken /tmp/known > /tmp/new
comm -13 /tmp/broken /tmp/known > /tmp/mended
echo "overlap: $pairs pairs of requests, $(wc -l < /tmp/broken) broken, $(wc -l < /tmp/new) not known yet"
status=0
if [ -s /tmp/new ]; then
  echo "overlap: FAIL, pairs that did not break before:"
  sed 's/^/  /; s/	/  +  /' /tmp/new
  status=1
fi
if [ -s /tmp/mended ]; then
  echo "overlap: FAIL, pairs of overlap/known.txt that no longer break, take them off the list:"
  sed 's/^/  /; s/	/  +  /' /tmp/mended
  status=1
fi
[ "$status" -eq 1 ] || echo "overlap: PASS, apart from the known pairs"
exit "$status"
