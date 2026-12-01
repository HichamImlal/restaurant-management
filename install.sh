#!/bin/sh
set -eu

if [ ! -f .env ]; then
    echo 'Missing .env. Copy .env.example to .env and set local values first.' >&2
    exit 1
fi

docker compose up --build -d
docker compose exec -T app composer install --no-interaction --prefer-dist --no-progress --no-plugins --no-scripts
docker compose exec -T app php bin/console doctrine:migrations:migrate --no-interaction
docker compose exec -T app php bin/console doctrine:fixtures:load --append --no-interaction

echo 'Restaurant Management is ready at http://localhost:8080.'
