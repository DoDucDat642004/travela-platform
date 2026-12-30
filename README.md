# Travela Platform (`travela-platform`)

[![PHP Laravel CI](https://github.com/DoDucDat642004/travela-platform/actions/workflows/ci.yml/badge.svg)](https://github.com/DoDucDat642004/travela-platform/actions/workflows/ci.yml)

Full-stack travel discovery and tour booking platform built on **PHP 8.2+ / Laravel 12** with an integrated local **RAG travel assistant** ([`rag-assistant/`](rag-assistant/README.md)), featuring tour search and filtering, transactional seat reservation, HMAC-verified **MoMo** e-wallet checkout, user booking management, and an administrative back office.

## Key Engineering & Security Guarantees

- **Case-Sensitive Linux PSR-4 Compliance**: Standardized lowercase `App\Models\clients\*` and `App\Http\Controllers\clients\*` namespaces verified via `composer dump-autoload --strict-psr --optimize`.
- **Transactional Server-Priced Bookings (`BookingController.php`, `TourBookedController.php`)**:
  - Computes booking totals strictly from database `priceAdult` / `priceChild` values inside `DB::transaction`, atomically decrements available tour seats (`where('quantity', '>=', $totalGuests)->decrement(...)`) to prevent overbooking, and initializes `paymentStatus = 'n'` until payment is cryptographically confirmed.
  - Protects profile, password, avatar, booking, and cancellation routes behind `checkLoginClient` session middleware, enforces booking ownership on cancellation, and restores tour capacity at most once per cancelled booking.
- **HMAC-SHA256 MoMo Verification**: Validates signed MoMo return callbacks against `MOMO_ACCESS_KEY` and `MOMO_SECRET_KEY` and records verified receipts in the `momo_payments` ledger before marking checkout `paymentStatus = 'y'`.
- **Bcrypt Authentication & Legacy MD5 Migration (`PasswordHashVerifier.php`)**:
  - Hashes all new customer, Google-auth, and admin passwords with `Hash::make` (`bcrypt`), enforces active/non-banned account status and session regeneration on login, and transparently upgrades legacy 32-character MD5 hashes to `bcrypt` upon successful authentication.
- **XSS & Upload Hardening**: Rich tour/blog HTML rendered in Blade templates is filtered through `App\Support\HtmlSanitizer::clean`, and admin tour/avatar uploads validate image MIME types and extensions.

## Local Setup & Database Migrations

Requires **PHP 8.2+**, **Composer**, **Node.js**, and MySQL/MariaDB (or SQLite for local testing):

```bash
git clone https://github.com/DoDucDat642004/travela-platform.git
cd travela-platform
composer install
npm install
cp .env.example .env
php artisan key:generate
```

Composer publishes PHPFlasher assets to `public/vendor/flasher` during autoload generation. If installation skipped scripts, run `php artisan package:discover` and `php artisan flasher:install --no-interaction` before serving pages.

Use a new local database for the demo. The dump selects `travela` and includes synthetic users, bookings and reviews. Demo accounts have no usable passwords. Provision an administrator locally before signing in. Never commit live data or a populated session table.

Import the baseline schema (`travela.sql`) if starting from the legacy dump, then run the Laravel migrations (including password-column widening to `varchar(255)` for `bcrypt` and the `momo_payments` receipt ledger):

```bash
php artisan migrate
# If upgrading an existing travela.sql database selectively:
php artisan migrate --path=database/migrations/2026_12_29_000001_widen_password_columns_for_bcrypt.php
php artisan migrate --path=database/migrations/2026_12_29_000002_create_momo_payments.php
php artisan migrate --path=database/migrations/2026_12_29_000003_preserve_checkout_payment_date.php
```

Configure `MOMO_ENDPOINT`, `MOMO_PARTNER_CODE`, `MOMO_ACCESS_KEY`, `MOMO_SECRET_KEY`, `MOMO_REDIRECT_URL`, and `MOMO_IPN_URL` in `.env` using authorized sandbox credentials, then start the development servers:

```bash
npm run dev
php artisan serve
```

## Automated Verification & CI

The PHPUnit 11 suite runs against an isolated in-memory SQLite schema and works out-of-the-box on fresh clones even without a `.env` file:

```bash
composer dump-autoload --strict-psr --optimize
./vendor/bin/phpunit --testdox
```

The [CI workflow](.github/workflows/ci.yml) runs Composer audit and PHPUnit. The suite covers booking, authentication, MoMo receipts, HTML sanitization, and one-time logout notifications. Booking fixtures require SQLite in memory and stop before resetting tables if a different database is selected.

The MySQL 8.4 integration check requires pdo_mysql and a disposable local MySQL instance. Set `MYSQL_TEST_PORT` and `MYSQL_TEST_PASSWORD` for that instance and run `./vendor/bin/phpunit tests/Integration/MySqlDashboardTest.php`. The test uses a randomly named database, imports table definitions only and drops its own database afterward.

The dashboard groups paid receipts by payment month across all years. Apply the payment date migration before enabling the new receipt flow. It prevents later metadata edits from moving receipts to another month. Previously overwritten dates cannot be recovered from this table alone.

Both customer and admin logout endpoints require POST with a CSRF token. Each endpoint signs out only its own role.

## Integrated RAG Microservice ([`rag-assistant/`](rag-assistant/README.md))

The Python FastAPI + Chroma + Ollama microservice lives inside [`rag-assistant/`](rag-assistant/README.md) so PHP web transactions and Python LLM dependencies stay decoupled within one repository:

- **Shared `tbl_tours` Catalog Contract**: The RAG service reads the 14-column `tbl_tours` schema (`tourId`, `title`, `time`, `quantity`, `priceAdult`, `priceChild`, `duration`, `destination`, `availability`, `description`, `reviews`, `domain`, `startDate`, `endDate`), filters active tours (`availability = 1 AND endDate >= CURDATE()`), and upserts deterministic Chroma IDs (`mysql-tour-<tourId>`) with automatic cache-generation invalidation.
- **Versioned HTTP API v1**: `GET /health` (`status`, `api_version: "1"`, `ollama_model`, `sync_generation`) and `POST /chat` (`{"query": "..."}` -> `{"api_version": "1", "response": "...", "cached": false}`).
- **Quick Start & CI**: See [`rag-assistant/README.md`](rag-assistant/README.md) for local setup (`cd rag-assistant && uvicorn app:app --host 127.0.0.1 --port 8001` with `CORS_ALLOW_ORIGINS` set to your Laravel origin). Both the PHP Laravel suite and the **9/9** Python offline suite run automatically in [`.github/workflows/ci.yml`](.github/workflows/ci.yml).

## Security & Audit Notes

- Historical MoMo sandbox literals were purged from Git commit history via `git filter-repo` and replaced with environment-backed `config('services.momo.*')` settings.
- Four generic API-key pattern matches flagged by Gitleaks inside vendored minified libraries (`dataTables.keyTable.min.js`, `echarts*.min.js`) were audited and confirmed as benign vendor code.
- `_ide_helper.php` is untracked and gitignored (`php artisan ide-helper:generate` locally if needed).
