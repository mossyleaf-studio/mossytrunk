set -eu
cd /work
lock=$(sha256sum /repo/composer.lock | cut -d' ' -f1)
tar -C /repo --exclude=./vendor --exclude=./var --exclude=./node_modules --exclude=./.git --exclude=./e2e --exclude=./public/build --exclude=./public/build-e2e --exclude=./public/verify --exclude=./graft --exclude=./.claude/worktrees --exclude=./.claude/verify-evidence -cf - . | tar -xf - -C /work
if [ "$(cat vendor/.locked-at 2>/dev/null)" != "$lock" ]; then
  composer install --quiet --no-scripts --no-interaction --no-progress --prefer-dist
  echo "$lock" > vendor/.locked-at
fi
composer dump-autoload --quiet --no-scripts
exec "$@"
