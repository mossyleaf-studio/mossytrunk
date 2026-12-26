set -eu
here=/work/.claude/skills/verify-mossytrunk-invariants/edits
lanes=${LANES:-$(nproc)}
sh "$here/../database.sh" "$lanes"
rm -f /tmp/edits-*

lane=0
pids=""
while [ "$lane" -lt "$lanes" ]; do
  TEST_TOKEN=$lane php "$here/check.php" --lane="$lane" --lanes="$lanes" > "/tmp/edits-$lane" 2>&1 &
  pids="$pids $!"
  lane=$((lane + 1))
done
crashed=0
for pid in $pids; do wait "$pid" || crashed=1; done
if [ "$crashed" -eq 1 ]; then
  cat /tmp/edits-* >&2
  echo "edits: CHECK BROKEN, it did not run to the end (above)" >&2
  exit 2
fi

first=$(grep -h '^History ' /tmp/edits-* | sed 's/^History \([0-9]*\) .*/\1/' | sort -n | head -1)
if [ -n "$first" ]; then
  file=$(grep -l "^History $first of" /tmp/edits-*)
  echo "edits: FAIL"
  sed -n "/^History $first of/,\$p" "$file"
  exit 1
fi

cat /tmp/edits-* | sed -n 's/^accepted	//p' | sort -u > /tmp/edits-accepted
never=$(php "$here/check.php" --kinds | sort | comm -23 - /tmp/edits-accepted)
if [ -n "$never" ]; then
  echo "edits: FAIL, the app never accepted these kinds of step, so nothing was checked for them:"
  echo "$never" | sed 's/^/  /'
  exit 1
fi
echo "edits: PASS, $(cat /tmp/edits-* | sed -n 's/^histories	//p' | awk '{n += $1} END {print n}') histories of variant and format edits"
