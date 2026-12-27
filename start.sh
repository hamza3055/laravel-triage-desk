#!/bin/sh
set -eu
umask 077
if [ ! -e .env ]; then
    command -v openssl >/dev/null
    key=$(openssl rand -base64 32)
    password=$(openssl rand -hex 24)
    token=$(openssl rand -hex 24)
    printf 'APP_KEY=base64:%s\nDB_PASSWORD=%s\nDESK_TOKEN=%s\nTRIAGE_MODE=demo\n' "$key" "$password" "$token" > .env
fi
docker compose build web
docker compose up -d --wait --pull missing
echo "Open http://$(docker compose port web 8080) and enter DESK_TOKEN from .env"
