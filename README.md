# Restaurant Management

A web application for managing a restaurant's menu, recipes, kitchen orders, ingredient stock, suppliers, and dish margins. The planned allergen lookup uses Open Food Facts.

## Technology

- Symfony 7.4 and PHP 8.2 or newer
- MySQL 8 and Doctrine ORM with migrations
- Twig templates
- Docker Compose for local setup

## Current status

The repository currently contains the application and Docker scaffold. Domain features, screens, migrations, and demo data are still being built.

## Start the local environment

1. Install Docker Engine and the Docker Compose plugin.
2. Copy `.env.example` to `.env` and replace the local database passwords.
3. Run `docker compose up --build`.
4. Open <http://localhost:8080>.

The first image build needs internet access to download PHP packages and container images. Do not reuse the example database passwords outside local development.

## Tests

The project uses PHPUnit. After the test suite is added and the containers are running, run:

```sh
docker compose exec app vendor/bin/phpunit
```

## Design notes

Restaurant business rules and assumptions are recorded in [docs/DECISIONS.md](docs/DECISIONS.md). The data model will be documented in `docs/MODELE.md` as it is implemented.
