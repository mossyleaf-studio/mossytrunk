set -eu
lanes=$1
php bin/console doctrine:database:drop --force --if-exists --quiet
php bin/console doctrine:database:create --quiet
php bin/console doctrine:migrations:migrate --no-interaction --quiet
php /work/.claude/skills/verify-mossytrunk-invariants/lanes.php "$lanes"
