#!/bin/sh
set -eu

apt-get update
apt-get install -y --no-install-recommends curl git libicu-dev libzip-dev unzip
docker-php-ext-install -j "$(nproc)" intl zip

installer="$(mktemp)"
trap 'rm -f -- "$installer"' EXIT
expected="$(curl -fsSL https://composer.github.io/installer.sig)"
curl -fsSL https://getcomposer.org/installer -o "$installer"
printf '%s  %s\n' "$expected" "$installer" | sha384sum --check --status
php "$installer" --quiet --install-dir=/usr/local/bin --filename=composer
