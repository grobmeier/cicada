#!/bin/sh
set -eu
cd "$(dirname "$0")"
for app in slim flight; do
    docker run --rm --user "$(id -u):$(id -g)" -e COMPOSER_HOME=/tmp/composer \
        -v "$PWD/apps/$app:/app" -w /app \
        composer@sha256:e9b7acaf51666397cca0df2e570b7e1bf01a3bb8154737244025b6e215baaa0e \
        install --no-scripts --no-plugins --no-interaction --no-dev --prefer-dist --no-progress
done
