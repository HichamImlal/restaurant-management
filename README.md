# Restaurant Management

A web application for managing a restaurant's menu, recipes, kitchen orders, ingredient stock, suppliers, and dish margins. The planned allergen lookup uses Open Food Facts.

## Technology

- Symfony 7.4 and PHP 8.2 or newer
- MySQL 8 and Doctrine ORM with migrations
- Twig templates
- Docker Compose for local setup

## Current status

The repository contains the Symfony scaffold and the first domain model, migration, stock and order rules, and Open Food Facts client. Staff screens, demo data, and full installation and test verification are still in progress.

## Start the local environment

1. Install Docker Engine and the Docker Compose plugin.
2. Copy `.env.example` to `.env` and replace the local database passwords.
3. Run `docker compose up --build`.
4. Open <http://localhost:8080>.

The first image build needs internet access to download PHP packages and container images. Do not reuse the example database passwords outside local development.

## Open Food Facts data

Ingredient product details are looked up by barcode and cached for 24 hours. The application identifies itself with the configured User-Agent and limits outbound product lookups to 15 per minute. Product data may be incomplete: API allergens are suggestions for staff review, and missing data remains unknown. Product information is attributed to [Open Food Facts](https://world.openfoodfacts.org/) and is subject to the [Open Database License](https://opendatacommons.org/licenses/odbl/).

## Tests

The project uses PHPUnit. After the test suite is added and the containers are running, run:

```sh
docker compose exec app vendor/bin/phpunit
```

## Design notes

Restaurant business rules and assumptions are recorded in [docs/DECISIONS.md](docs/DECISIONS.md). The data model will be documented in `docs/MODELE.md` as it is implemented.
