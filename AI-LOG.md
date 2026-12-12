# AI-LOG

## Setup
- Plan: scaffolded with Breeze (Vue/Inertia) + Pest, wrote CLAUDE.md before any feature code.
## Part 1: Allocation
- Plan: tests first, then service. Largest remainder method with integer-only math.
- Checked: PHP silently turns int overflow into float, so I added an overflow guard.
- Checked: duplicate ids would silently drop a member, so I throw on them.
## Part 2: Webhook
- Plan given to the agent: signature check in middleware on `getContent()` before validation, store only the needed fields, UNIQUE `event_id` as the idempotency gate, job carries only the row id, conditional UPDATEs for status changes.
- Decided: no "find the event, skip it if it exists" check, because two deliveries at once would both pass it. The insert itself is the check (catch `UniqueConstraintViolationException`), as CLAUDE.md requires.
- Checked: an empty `WEBHOOK_SECRET` would make `hash_hmac` with an empty key, which anyone can forge. It now returns 500 instead of accepting.
- Checked: a FormRequest validation failure on a non-JSON request redirects (302). The provider sends no Accept header, so the request now always answers JSON 422 and lists field names only.
- Decided: a refund is applied even before the success event or with a different amount (safe direction for money). A success with the wrong amount is not applied.
- Caught: PowerShell `Set-Content -Encoding utf8` wrote a BOM into `User.php`, which breaks PHP namespaces. I rewrote the file without the BOM.
## Part 3: Allocation runs
- Plan: model guard trait plus SQLite/MySQL triggers. History is kept as a single line with `UNIQUE(pool_id, sequence)` and `UNIQUE(supersedes_id)`.
- Corrected: "mark the old run superseded" conflicts with insert-only. I didn't add an `is_superseded` column (that would need an UPDATE); the status is derived from the successor's `supersedes_id`.
- Caught: a test I wrote expected `[2501, 2500, 5000]` for 10001 split 1:1:2. The service was right (`[2500, 2500, 5001]`): the weight-2 member has the larger remainder (2/4 vs 1/4), and the lowest id only breaks ties. I fixed the test, not the service.
- Checked: query-builder `update()`/`delete()` skip model events, so there is a test showing the trigger stops them.
## Part 4: Contributor page
- Caught: Breeze's `HandleInertiaRequests` shared the whole `User` model (email, `is_admin`) with every page. Now it sends only `name`, and the profile page gets the user's own email as an explicit prop.
- Tests: strict key assertions (no `->etc()`), plus a raw-HTML check that no emails, weights, other fans' references or `id`/`user_id`/`pool_id` keys appear.
- URLs use the public reference. Another fan's reference returns 404, the same as a missing one, so references can't be probed.
## Wrap-up
- Caught: on a fresh clone `public/build` doesn't exist, so 12 page tests failed on the missing Vite manifest. I checked this by moving the build folder away, then added `withoutVite()` to the base TestCase.
- Smoke-tested the real database queue over HTTP: valid → 200 + 1 job, bad signature → 401, duplicate → 200 with no new job, and the worker set the contribution to `paid`. The log shows only the event id and outcome.
