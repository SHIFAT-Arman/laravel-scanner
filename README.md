# IEEE AIUB Student Branch — Members Orientation 2026

[![Laravel](https://img.shields.io/badge/Laravel-13-FF2D20?logo=laravel&logoColor=white)](#)
[![PHP](https://img.shields.io/badge/PHP-8.5-777BB4?logo=php&logoColor=white)](#)
[![Livewire](https://img.shields.io/badge/Livewire-4-4E56A6?logo=livewire&logoColor=white)](#)
[![Tailwind CSS](https://img.shields.io/badge/Tailwind_CSS-4-06B6D4?logo=tailwindcss&logoColor=white)](#)
[![Pest](https://img.shields.io/badge/tests-Pest-5A45FF?logo=pest&logoColor=white)](#)

An event operations app for the IEEE AIUB Student Branch Members Orientation 2026. Staff can scan attendee QR codes and record receipt, while administrators manage attendees, staff access, display settings, and invitation email delivery.

## Features

- Mobile-friendly QR scanning with atomic receipt marking.
- Attendee lookup using only administrator-configured display fields.
- Admin attendee CRUD, search, receipt filtering, CSV import/export, and QR preview/download.
- Faculty attendee listing with manual receipt status and exclusion controls.
- Staff account management and role-based access.
- Queued QR invitation emails with delivery feedback and retry handling.
- Fortify authentication, email verification, password confirmation, and appearance settings.

## Tech stack

- Laravel 13 and PHP 8.5
- Livewire 4, Flux UI, and Blaze
- Tailwind CSS 4 and Vite Plus
- PostgreSQL/Supabase in production; SQLite is available for local setup
- Pest, Larastan, and Laravel Pint

## Local development

Requirements: PHP 8.5, Composer, Node.js, and npm. The project is also configured for the lerd local PHP environment.

```sh
git clone <repository-url>
cd my-scanner-app
composer setup
php artisan serve
```

For the full development process, including Vite and the queue worker, use:

```sh
composer run dev
```

Copy `.env.example` to `.env` if your environment does not do so automatically, configure the database and mail settings, and create an initial administrator with:

```sh
php artisan app:bootstrap-admin
```

## Testing and quality checks

```sh
composer test
composer types:check
```

## Production deployment

The repository includes a Docker Compose deployment with PHP-FPM, Caddy-managed HTTPS, a queue worker, health checks, and PostgreSQL backup/restore scripts. See [docs/DEPLOYMENT.md](docs/DEPLOYMENT.md) for the deployment and recovery procedure.

## Project documentation

- [Implementation snapshot](docs/IMPLEMENTATION.md)
- [Faculty attendees](docs/feature_FACULTY.md)
- [Bulk attendee updates](docs/feature_BULK_UPDATE.md)
- [Deployment guide](docs/DEPLOYMENT.md)
