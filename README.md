# Meetix

Meetix is an event booking REST API built with Laravel 13. It provides event management, organizer review workflows, ticket types, mock payments, and role-based access for administrators, organizers, and customers.

## Requirements

- PHP 8.4.1 or newer, with the extensions required by Laravel and SQLite or the selected database driver.
- Composer 2.
- Node.js and npm for building frontend assets.

## Local setup

```bash
composer install
cp .env.example .env
php artisan key:generate
```

Configure the database in `.env`, then run:

```bash
php artisan migrate
npm install
npm run build
```

For local development, Laravel's development processes can be started with:

```bash
composer run dev
```

Keep secrets and environment-specific values in `.env`; do not commit that file.

## Tests

The test suite uses PHPUnit and an in-memory SQLite database configured in `phpunit.xml`:

```bash
php artisan test
```

To run a focused test file:

```bash
php artisan test tests/Feature/Api/V1/Event/UpdateEventTest.php
```

## API

The versioned API routes are defined in `routes/api.php` and use the `/api/v1` prefix. Public event, category, and ticket type reads are available without authentication. Protected endpoints use Laravel Sanctum bearer tokens and role-based policies. Registration and login are rate limited.

## Before deployment

- Set `APP_ENV=production` and `APP_DEBUG=false`.
- Use a unique `APP_KEY` and production database credentials from the deployment environment.
- Run migrations with `php artisan migrate --force` as part of the release process.
- Build frontend assets with `npm run build`.
- Configure HTTPS, trusted hosts/proxies, cache, queue, and log services for the deployment platform.
- Run the automated tests and review dependency advisories before release.
