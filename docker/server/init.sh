#!/bin/sh
# Alleen voor een aparte servercheckout, vanuit de projectmap.
set -eu
test -f compose.server.yaml
if [ -e .env ]; then
    echo 'Er bestaat al een .env. Deze blijft ongewijzigd.' >&2
    exit 1
fi
umask 077
set -C
key=$(openssl rand -base64 32)
password=$(openssl rand -hex 32)
root_password=$(openssl rand -hex 32)
cat > .env <<ENV
COMPOSE_PROJECT_NAME=wwtransit
APP_KEY=base64:$key
APP_URL=http://127.0.0.1:8082
WWTRANSIT_PORT=8082
WWTRANSIT_DB_PASSWORD=$password
WWTRANSIT_ROOT_PASSWORD=$root_password
DISCORD_CLIENT_ID=
DISCORD_CLIENT_SECRET=
ENV
