#!/bin/sh

set -eu

umask 027

echo "[Concierway] Initialisation Symfony production"

php bin/console cache:clear \
    --env=prod \
    --no-debug \
    --no-warmup

php bin/console cache:warmup \
    --env=prod \
    --no-debug

echo "[Concierway] Demarrage PHP-FPM"

exec "$@"
