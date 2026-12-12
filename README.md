# TeamPool

Fans contribute to a team pool. A fake payment provider confirms payments by webhook, and an admin splits the pool between members (athletes) by weight in insert-only allocation runs.

Laravel 12 · PHP 8.2 · SQLite · Vue + Inertia (Breeze) · Pest. Design notes are in [NOTES.md](NOTES.md). How the AI agent was driven is in [AI-LOG.md](AI-LOG.md) and [CLAUDE.md](CLAUDE.md).

## Setup

```bash
composer install
cp .env.example .env
php artisan key:generate
touch database/database.sqlite        # Windows: type nul > database\database.sqlite
php artisan migrate --seed
php artisan test
```

**MySQL instead of SQLite:** create a database, set `DB_CONNECTION=mysql` and `DB_HOST/DB_PORT/DB_DATABASE/DB_USERNAME/DB_PASSWORD` in `.env`, then run `php artisan migrate --seed`. The tests use in-memory SQLite (phpunit.xml) by default. To run them on MySQL, point them at a separate, empty database, because the tests wipe it: `DB_CONNECTION=mysql DB_DATABASE=teampool_test php artisan test`.

To use the UI:

```bash
npm install && npm run build
php artisan serve
php artisan queue:work                # processes webhook jobs
```

## Demo accounts (password: `password`)

| Email | Role |
|---|---|
| admin@example.test | admin (allocation runs) |
| alex@example.test | fan |
| sam@example.test | fan |

## Endpoints

| Method | Path | Who |
|---|---|---|
| POST | `/webhooks/payments` | payment provider (HMAC signed, 120 req/min per IP) |
| GET | `/my/contributions` | logged-in fan, own contributions only |
| GET | `/my/contributions/{reference}` | logged-in fan, own contribution only |
| GET | `/admin/pools/{pool}/allocation-runs` | admin: current run + full history (JSON) |
| POST | `/admin/pools/{pool}/allocation-runs` | admin: create a run (`reason` required when superseding) |

## Try the webhook

The seeder creates a pending contribution `c_demo_3` (1500 cents). With `WEBHOOK_SECRET` from your `.env`:

```bash
BODY='{"id":"evt_1","type":"payment.succeeded","created":1765400000,"data":{"contribution_id":"c_demo_3","amount_cents":1500}}'
SIG=$(printf '%s' "$BODY" | openssl dgst -sha256 -hmac "$WEBHOOK_SECRET" -hex | sed 's/^.* //')
curl -i -X POST http://127.0.0.1:8000/webhooks/payments -H "Content-Type: application/json" -H "X-Signature: $SIG" -d "$BODY"
php artisan queue:work --stop-when-empty
```

Windows PowerShell:

```powershell
$body='{"id":"evt_1","type":"payment.succeeded","created":1765400000,"data":{"contribution_id":"c_demo_3","amount_cents":1500}}'
$h=New-Object Security.Cryptography.HMACSHA256 (,[Text.Encoding]::UTF8.GetBytes('your-WEBHOOK_SECRET'))
$sig=-join ($h.ComputeHash([Text.Encoding]::UTF8.GetBytes($body)) | % { $_.ToString('x2') })
Invoke-WebRequest -UseBasicParsing -Method Post http://127.0.0.1:8000/webhooks/payments -Body $body -ContentType 'application/json' -Headers @{'X-Signature'=$sig}
```
