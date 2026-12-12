# CLAUDE.md: TeamPool rules for AI agents

Laravel 11+ / PHP 8.2+ / Pest / SQLite / Vue + Inertia (Breeze).
Treat this as real money for real users, some of them minors.

## Architecture
- Thin controllers: validate (FormRequest), authorize, call a service, return a response. No business logic.
- Business logic lives in `app/Services/<Domain>` (Allocation, Payments).
- Statuses are PHP backed enums in `app/Enums`. Use DTOs/value objects in `app/DTOs` for structured data.
- Each service owns its data. A service never queries another service's tables directly; it calls that service's public method.
- Use `declare(strict_types=1);` in all new PHP files.

## Money
- Amounts are integers in cents everywhere: DB columns, PHP, JSON. Never use float, `round()`, or decimal for money.
- Allocation parts must sum exactly to the total. Leftover cents go to the largest remainders; ties go to the lowest member id. Output must be deterministic.
- Use integer arithmetic only (intdiv, %). Use bcmath/cross-multiplication if values could overflow.

## Webhooks
- Verify HMAC-SHA256 on the RAW request body before any processing. Use `hash_equals`. Invalid signature returns 401.
- Idempotency is enforced by a UNIQUE constraint on the event id, not just an if-check.
- Events can arrive out of order. `refunded` is terminal and must never be overwritten by a late `payment.succeeded`.
- The controller returns 200 fast; processing happens in a queued job.

## Insert-only records
- Allocation runs and lines are never updated or deleted, at the app level (model guards) and the DB level (triggers).
- Corrections create a NEW run with `supersedes_id` and a reason.

## Security
- Authorization on every route (policies or scoped queries). Admin routes require an admin.
- Validate all input with FormRequests. Set `$fillable` deliberately. Never use `$guarded = []`.
- No raw SQL built from user input. Add unique constraints where duplicates would be dangerous.
- Send only the needed fields to the browser (explicit arrays or API Resources, never whole models). Never send emails, other users' data, weights, or allocation amounts to fans.
- Never log secrets or full webhook payloads. Rate-limit the webhook route.
- Secrets only in `.env` (git-ignored). `.env.example` has dummy values only.

## Testing and workflow
- Write tests with every change. Cover edge cases, not just the happy path. `php artisan test` must pass before every commit.
- Small commits with clear messages (feat:, test:, fix:, chore:, docs:).
- Do not add dependencies without asking.
- If a requirement is ambiguous, ask instead of guessing.
