# NOTES

## What I built
- **Part 1, allocation engine:** `app/Services/Allocation/AllocationService.php`. Largest remainder method, integer math only. 19 unit tests, including a 500-case randomized "sum equals total" check and an input-order independence check.
- **Part 2, payment webhook:** `POST /webhooks/payments`. Signature middleware, FormRequest to DTO, `WebhookService::record()` stores the event, a queued job `ProcessPaymentWebhook` applies it through `ContributionService`.
- **Part 3, insert-only allocation runs:** `AllocationRunService` with model guards plus DB triggers, superseding with a reason, an input snapshot per run, and admin JSON endpoints for the current run and the history.
- **Part 4, My contributions:** Inertia pages `Contributions/Index` and `Contributions/Show`, every query scoped to the logged-in fan, props built from a DTO.
- Seeder, README setup. 90 tests pass, including from a fresh clone without a frontend build.

## What I skipped, and why
- **Periods.** A run allocates all paid contributions of the pool so far. With real periods I'd add `period_start`/`period_end` to the run and filter contributions by `paid_at`.
- **Checkout flow.** Contributions are created by the seeder or factories (pending). The webhook only moves existing contributions.
- **Admin UI.** Admin endpoints return JSON. The spec allows "an endpoint or command".
- **Pending contributions on the fan page.** The spec lists paid/refunded, so pending ones are hidden. This is a one-line change if fans should see them.

## Key decisions
- **Rounding:** each member gets `intdiv(total * weight, sumWeights)`. The leftover cents (always fewer than the member count) go one each to the largest `(total * weight) % sumWeights`. Ties go to the lowest member id. Results don't depend on input order. All weights 0 or missing means equal weights. No members returns `[]`. A negative total or weight, a non-integer weight, or a duplicate id throws `InvalidAllocationException`. If `total * weight` would overflow `PHP_INT_MAX`, it throws instead of letting PHP silently switch to float.
- **Idempotency:** `webhook_events.event_id` is `UNIQUE`. The controller inserts the event, and a `UniqueConstraintViolationException` means a duplicate: return 200 and queue nothing. That's a database guarantee, so two simultaneous deliveries can't both pass. The job also claims the event with `UPDATE ... SET processed_at WHERE processed_at IS NULL` in the same transaction as the status change. A retried or double-dispatched job is then a no-op, and a failed attempt rolls back and can be retried.
- **Out-of-order events:** status changes are conditional single-statement UPDATEs, with no read-then-write race:
  - `succeeded`: `pending -> paid` only (`WHERE status = 'pending'`).
  - `refunded`: `pending|paid -> refunded` (`WHERE status != 'refunded'`).
  - `refunded` is terminal. A late `succeeded` matches 0 rows and is recorded as `ignored_already_refunded`.
- **Amount checks:** `succeeded` with a different amount than the contribution is not applied (`amount_mismatch`, kept for review). A refund is always applied, because excluding money from an allocation is the safe direction. A mismatched refund is recorded as `refunded_amount_mismatch`.
- **Unknown contribution:** 200, recorded as `unknown_contribution`. Returning an error would make the provider retry forever.
- **Insert-only enforcement:**
  - App level: the `InsertOnly` trait throws on Eloquent `updating`/`deleting`.
  - DB level: `BEFORE UPDATE` / `BEFORE DELETE` triggers on both tables: `RAISE(ABORT)` on SQLite, `SIGNAL SQLSTATE '45000'` on MySQL. These also catch query-builder updates, tinker and raw SQL, which skip model events. I chose triggers over DB permissions because SQLite has no GRANTs and triggers travel with the migrations.
- **"Marked superseded" without an UPDATE:** setting a flag on the old run would break insert-only. Instead, a run is superseded when another run has `supersedes_id` pointing at it, and the API shows `status` and `superseded_by_id`. `UNIQUE(pool_id, sequence)` and `UNIQUE(supersedes_id)` keep the history a single line: two admins creating a run at the same time get one success and one 409.
- **Snapshot:** `inputs` JSON holds `total_cents` plus every member's `{id, name, weight}`. Lines repeat the weight. A test replays a run from its snapshot after the live weights change.
- **Service ownership:** Payments owns `contributions`/`webhook_events`, Pools owns `pools`/`members`, Allocation owns `allocation_runs`/`allocation_lines`. Cross-domain reads go through public methods (`paidTotalCentsForPool`, `membersForAllocation`, `namesByIds`).

## Security checklist
Covered:
- [x] Webhook HMAC-SHA256 over the **raw body**, `hash_equals`, checked in middleware before parsing or validation, 401 on failure. An empty or missing secret is a 500 and never a forgeable empty key. Bodies over 64 KB get 413.
- [x] Webhook rate limit, 120/min per IP, applied before the signature check. The route is stateless (no session or CSRF).
- [x] Malformed signed payloads get 422 listing field names only, never the input echoed back.
- [x] Logs hold only event id, outcome and IP. Full payloads are never logged or stored. The queue job carries only the event row id.
- [x] Admin routes use `auth` + `can:admin`. `is_admin` is not fillable and is hidden from serialization, with a test.
- [x] Fan routes: queries are scoped to `user_id`. Another fan's reference returns 404, the same as a missing one. URLs use the public reference, not the numeric id. The route parameter is constrained by a regex.
- [x] Minimal props: contribution DTOs send exactly `reference, amount_cents, date, status, pool_name`. Breeze shared the **whole User model** (email, flags) with every page; now it sends only `name`, and the profile page gets the user's own email as an explicit prop. Tests check the exact keys and that no emails, weights, ids or other fans' data appear in the HTML.
- [x] Every model sets `$fillable` deliberately, with no `$guarded = []`. Status and admin fields are only written through services.
- [x] Unique constraints on event id, contribution reference, run sequence, `supersedes_id`, and one line per run per member.
- [x] No raw SQL from input. The only `DB::unprepared` is the trigger DDL in the migration, which uses constants.
- [x] `.env` is git-ignored. `.env.example` has a dummy `WEBHOOK_SECRET`.

With more time:
- Replay window: sign a timestamp header and reject old deliveries. Idempotency already covers exact replays.
- Secret rotation (accept two secrets during the rollover) and an IP allowlist for the provider.
- Ziggy currently sends all route names (including admin paths) to the browser. Filter them with `config/ziggy.php`.
- Rate-limit login/registration more tightly, use MFA for admins, and audit-log admin actions.
- A dead-letter or alert for `amount_mismatch` / `unknown_contribution` events.
- Stronger protection for minors: no public profiles, parental consent flags, data retention rules.

## Next steps with more time
Periods on allocation runs, a checkout flow that creates pending contributions, an admin UI, an artisan command for run history, payouts built from the current run, and a CI matrix for SQLite and MySQL. The full suite (90 tests) passes on both SQLite and MariaDB 10.4. I ran it on MySQL by hand (`DB_CONNECTION=mysql DB_DATABASE=teampool_test php artisan test`), so the triggers are proven on both drivers.

## Time spent
About __ hours (fill in).
