# Installation Guide

This guide starts the restaurant application and its MySQL database with Docker Compose.

## Prerequisites

- Docker Engine
- Docker Compose plugin (`docker compose`)
- A free local TCP port 8080
- Internet access for the first image and PHP dependency build

## Install and start

1. Clone the repository and enter its directory.
2. Copy the example environment file and edit it:

   ```sh
   cp .env.example .env
   ```

   Set unique local values for `MYSQL_PASSWORD`, `MYSQL_ROOT_PASSWORD`, and `DEMO_PASSWORD`. Keep `.env` private; it is ignored by Git.

3. Build and start the full application, run migrations, and load sample data:

   ```sh
   ./install.sh
   ```

4. Open <http://localhost:8080>.

The first startup can take several minutes while Docker downloads the base images and Composer packages. The install script uses `--append`; fixture loading skips an already-present demo manager account, so rerunning the script does not purge an existing database.

## Demo accounts

All accounts use the `DEMO_PASSWORD` value from `.env`:

| Role | Email |
|---|---|
| Manager | `manager@example.test` |
| Server | `server@example.test` |
| Kitchen | `kitchen@example.test` |

Demo accounts and password configuration are intended for local evaluation only. Do not use the sample password in a public or production deployment.

## Tests

Run the PHPUnit suite inside the application container:

```sh
docker compose exec -T app vendor/bin/phpunit
```

The test environment uses the `restaurant_test` database. The MySQL container creates it on first initialization. If the database volume already existed before the test database was configured, recreate the local database volume only if it contains no data you need to keep.

## Useful commands

```sh
docker compose logs -f app database web
docker compose exec app php bin/console doctrine:migrations:status
docker compose down
```

`docker compose down` stops and removes containers but keeps the database volume. `docker compose down -v` deletes the database volume and all local data.

## Troubleshooting

- **Port 8080 is busy:** stop the other service using it, or change the host side of `8080:80` in `compose.yaml` and use the new port in the browser.
- **Database connection fails:** check the database container with `docker compose ps` and `docker compose logs database`. Ensure the database values in `.env` are set and consistent.
- **A changed database password has no effect:** MySQL keeps its existing credentials in the persistent volume. Update the password in MySQL or use a fresh empty database volume; deleting a volume permanently deletes its data.
- **Install script is not executable:** run `sh install.sh`.
- **No demo accounts appear:** inspect `docker compose logs app`; make sure `DEMO_PASSWORD` is non-empty, then run `docker compose exec app php bin/console doctrine:fixtures:load --append --no-interaction`.
- **Open Food Facts lookup does not return a product:** confirm the ingredient has a valid 8–14 digit barcode and that outbound internet access is available. Product and allergen data can be incomplete; review it against the package label.
