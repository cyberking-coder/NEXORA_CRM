# NEXORA API

Laravel 12 modular monolith for NEXORA CRM. PHP 8.4, MySQL 8.4, Redis 7, Horizon queues.

- Local setup, queues, backups and restore: [docs/RUNBOOK.md](../docs/RUNBOOK.md)
- Decisions: [docs/DECISIONS.md](../docs/DECISIONS.md)
- Module layout: [app/Modules/README.md](app/Modules/README.md)
- Every environment variable: [.env.example](.env.example)

```bash
composer install
cp .env.example .env && php artisan key:generate
php artisan migrate
php artisan serve            # http://localhost:8000/api/v1/health
vendor/bin/pest              # tests (MySQL database nexora_test)
vendor/bin/phpstan analyse   # Larastan level 8
vendor/bin/pint --test       # code style
```
