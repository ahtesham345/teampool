# TEST.md: manual test guide

## 1. What the PDF asks for, and where it is

TeamPool is a **backend exercise**, not a CRUD app. Fans don't create anything in the UI: payments arrive as **webhooks** from a fake provider, and admins trigger **allocation runs**. Most of what the reviewers check (money math, webhook safety, insert-only records, data exposure) has no buttons, so you test it with the commands below.

| # | PDF requirement | Status | Where |
|---|---|---|---|
| **Part 1** | Split cents by weight: integers only, exact sum, largest remainder, ties to the lowest id, all-zero weights split equally, no members returns empty, negatives throw | ✅ | `app/Services/Allocation/AllocationService.php`, 19 unit tests |
| **Part 2** | `POST /webhooks/payments`: HMAC-SHA256 of the raw body, 401 on a bad signature | ✅ | `app/Http/Middleware/VerifyWebhookSignature.php` |
| | Same event id is processed only once | ✅ | UNIQUE `webhook_events.event_id` |
| | Refund before success stays refunded | ✅ | `app/Services/Payments/ContributionService.php` |
| | Return 200 fast, process in a queued job | ✅ | `app/Jobs/ProcessPaymentWebhook.php` |
| | Statuses pending / paid / refunded | ✅ | `app/Enums/ContributionStatus.php` |
| | Feature tests: valid, bad signature, duplicate, refund-before-success | ✅ | `tests/Feature/PaymentWebhookTest.php` |
| **Part 3** | Admin creates a run from paid contributions (refunded excluded) | ✅ | `app/Services/Allocation/AllocationRunService.php` |
| | Runs and lines are insert-only (app level + DB triggers) | ✅ | `app/Models/Concerns/InsertOnly.php` + migration triggers |
| | Corrections: new run with `supersedes_id` + reason, old run kept and marked superseded | ✅ | same service |
| | Snapshot of inputs (members, weights, total) | ✅ | `allocation_runs.inputs` |
| | Endpoint for the current run + history | ✅ | `GET /admin/pools/{pool}/allocation-runs` |
| **Part 4** | "My contributions": own contributions only, with amount, date, status, pool name | ✅ | `/my/contributions` |
| | No emails, weights, allocation amounts or other fans' data sent to the browser | ✅ | `app/DTOs/FanContribution.php` |
| | Changing the id in the URL can't show another fan's contribution (tested) | ✅ | `tests/Feature/MyContributionsTest.php` |
| | Test that the page props contain only the allowed keys | ✅ | same test file |
| **Security** | Authorization on every route, FormRequests, `$fillable`, rate limit, no secrets or payloads in logs, unique constraints | ✅ | see NOTES.md checklist |
| **Submit** | README setup, seeder (pool, 3 members, contributions, 2 fans), commit history, CLAUDE.md, AI-LOG.md, NOTES.md | ✅ | repo root |

Not in the PDF, so not built: a checkout UI, an admin UI (the admin endpoint returns JSON), and allocation periods.

---

## 2. Setup (do this once before testing)

Run all commands in PowerShell from `d:\teampool`.

```powershell
php artisan migrate:fresh --seed   # resets the DB to the demo data below
npm run build                      # only needed once, for the UI
```

Open **two terminals** and leave them running:

```powershell
php artisan serve        # terminal 1: http://127.0.0.1:8000
php artisan queue:work   # terminal 2: processes webhooks
```

Use a **third terminal** for the test commands.

### Demo data (password for every account: `password`)

| Account | Role | Contributions |
|---|---|---|
| `admin@example.test` | admin | none |
| `alex@example.test` | fan | `c_demo_1` €25.00 **paid**, `c_demo_2` €10.00 **refunded**, `c_demo_3` €15.00 **pending** |
| `sam@example.test` | fan | `c_demo_4` €75.01 **paid** |

Pool: **Harbour Rowing Club**. Members: Mia (weight 1), Noah (weight 1), Lena (weight 2).

### Webhook helper

Paste this into terminal 3 once. It signs and sends a webhook and prints the HTTP status.

```powershell
function Send-Webhook($id, $type, $ref, $amount, $sig = $null) {
    $body = '{"id":"' + $id + '","type":"' + $type + '","created":1765400000,"data":{"contribution_id":"' + $ref + '","amount_cents":' + $amount + '}}'
    if (-not $sig) {
        $h = New-Object Security.Cryptography.HMACSHA256 (, [Text.Encoding]::UTF8.GetBytes('local-dev-webhook-secret'))
        $sig = -join ($h.ComputeHash([Text.Encoding]::UTF8.GetBytes($body)) | ForEach-Object { $_.ToString('x2') })
    }
    try { $r = Invoke-WebRequest -UseBasicParsing -Method Post http://127.0.0.1:8000/webhooks/payments -Body $body -ContentType 'application/json' -Headers @{ 'X-Signature' = $sig }; "$($r.StatusCode) $($r.Content)" }
    catch { "$([int]$_.Exception.Response.StatusCode)" }
}
function Show-Events { php artisan tinker --execute="foreach (App\Models\WebhookEvent::orderBy('id')->get() as `$e) echo `$e->event_id.' => '.`$e->outcome.PHP_EOL; echo 'total events: '.App\Models\WebhookEvent::count();" }
```

---

## 3. Test scenarios

Run them **in order**: later scenarios expect the state left by earlier ones. Tick each box when the result matches.

### A. Automated tests

| ID | Steps | Expected | ✓ |
|---|---|---|---|
| A1 | `php artisan test` | `Tests: 90 passed`. These use in-memory SQLite and don't touch your MySQL data. | ☐ |

### B. Part 1: Allocation engine (the four examples from the PDF)

Run each command in terminal 3.

| ID | Command | Expected | ✓ |
|---|---|---|---|
| B1 | `php artisan tinker --execute="print_r(app(App\Services\Allocation\AllocationService::class)->allocate(10000, [['id'=>1,'weight'=>1],['id'=>2,'weight'=>1],['id'=>3,'weight'=>2]]));"` | `1=>2500, 2=>2500, 3=>5000` | ☐ |
| B2 | same command, total `10000`, weights `1,1,1` | `1=>3334, 2=>3333, 3=>3333` | ☐ |
| B3 | same command, total `100`, weights `0,0,0` | `1=>34, 2=>33, 3=>33` (all-zero weights split equally) | ☐ |
| B4 | same command, total `1`, members `['id'=>5,'weight'=>1],['id'=>9,'weight'=>1]` | `5=>1, 9=>0` (tie goes to the lowest id) | ☐ |
| B5 | same command, total `10000`, members `[]` | `Array ( )`: empty, no division-by-zero error | ☐ |
| B6 | `php artisan tinker --execute="try { app(App\Services\Allocation\AllocationService::class)->allocate(-5, [['id'=>1,'weight'=>1]]); } catch (Throwable `$e) { echo get_class(`$e).': '.`$e->getMessage(); }"` | `InvalidAllocationException: Total amount must not be negative.` | ☐ |
| B7 | B6 with total `100` and `'weight'=>-1` | `InvalidAllocationException: Weight for member 1 must not be negative.` | ☐ |

### C. Part 4: Contributor page (UI)

| ID | Steps | Expected | ✓ |
|---|---|---|---|
| C1 | Log out (if logged in) and open http://127.0.0.1:8000/my/contributions | Redirects to the login page | ☐ |
| C2 | Log in as `alex@example.test` and click **My contributions** in the top menu | 2 rows: €25.00 **Paid** and €10.00 **Refunded**, pool "Harbour Rowing Club". The pending €15.00 is not shown. | ☐ |
| C3 | Click the date of a row | Detail page with pool, amount, date and status | ☐ |
| C4 | Change the URL to http://127.0.0.1:8000/my/contributions/c_demo_4 (Sam's contribution) | **404 Not Found** | ☐ |
| C5 | Try http://127.0.0.1:8000/my/contributions/4 (numeric id) | **404** | ☐ |
| C6 | On the list page press **Ctrl+U** (view source) and search (Ctrl+F) for `@example`, then for `weight` | No matches: no emails or weights are sent to the browser | ☐ |
| C7 | In the same source, find `data-page=` and read the props | Each row has only `reference, amount_cents, date, status, pool_name`; `auth.user` has only `name` | ☐ |
| C8 | Log out, log in as `sam@example.test`, open My contributions | Only one row, €75.01 Paid. None of Alex's data. | ☐ |

### D. Part 2: Payment webhook

Terminal 3, after pasting the helper from section 2.

| ID | Steps | Expected | ✓ |
|---|---|---|---|
| D1 | **Bad signature:** `Send-Webhook 'evt_bad' 'payment.succeeded' 'c_demo_3' 1500 'wrong-signature'` | `401` | ☐ |
| D2 | Then `Show-Events` | `total events: 0`: a rejected request stores nothing | ☐ |
| D3 | **Amount mismatch:** `Send-Webhook 'evt_0' 'payment.succeeded' 'c_demo_3' 9999` | `200 {"received":true}`. `Show-Events` shows `evt_0 => amount_mismatch`. `c_demo_3` stays pending (still hidden on Alex's page). | ☐ |
| D4 | **Queued, not inline:** stop the queue worker (Ctrl+C in terminal 2), then `Send-Webhook 'evt_1' 'payment.succeeded' 'c_demo_3' 1500` | `200` right away. Refresh Alex's page: €15.00 is **not** there yet. | ☐ |
| D5 | Start the worker again: `php artisan queue:work` | Terminal 2 shows `ProcessPaymentWebhook ... DONE`. Refresh Alex's page: **€15.00 Paid** now appears. | ☐ |
| D6 | **Duplicate:** run D4's `Send-Webhook` command again (same `evt_1`) | `200`, but terminal 2 runs **no** new job. `Show-Events` lists `evt_1` once. | ☐ |
| D7 | **Refund before success:** `Send-Webhook 'evt_2' 'payment.refunded' 'c_demo_4' 7501` | `200`. The job runs. | ☐ |
| D8 | Then the late success: `Send-Webhook 'evt_3' 'payment.succeeded' 'c_demo_4' 7501` | `200`. `Show-Events` shows `evt_3 => ignored_already_refunded`. | ☐ |
| D9 | Log in as `sam@example.test` and open My contributions | €75.01 is **Refunded**, not overwritten by the late success | ☐ |
| D10 | **Invalid payload:** `Send-Webhook 'evt_4' 'payment.stolen' 'c_demo_3' 1500` | `422` (signature valid, but the event type is unknown) | ☐ |
| D11 | **Logs:** open `storage/logs/laravel.log` and read the last lines | Only `event_id`, `outcome` and `ip`. No payload, amounts or secret. | ☐ |

State after D: Alex has €25.00 + €15.00 paid. Sam's €75.01 is refunded. The paid total for the pool is **€40.00 (4000 cents)**.

### E. Part 3: Allocation runs (admin)

The admin endpoint returns JSON (the PDF allows "an endpoint or command").

| ID | Steps | Expected | ✓ |
|---|---|---|---|
| E1 | Log in as `admin@example.test` and open http://127.0.0.1:8000/admin/pools/1/allocation-runs | JSON: `"current": null, "history": []` | ☐ |
| E2 | Press **F12 → Console** and paste the snippet below this table, which defines `run()` | No error | ☐ |
| E3 | `run('November close')` | `201`. `total_cents: 4000`, lines: Mia **1000**, Noah **1000**, Lena **2000** (sum = 4000; refunded and pending contributions excluded) | ☐ |
| E4 | Reload the URL from E1 | `current.sequence = 1`, `current.status = "current"`, `inputs` holds the snapshot: total and each member's name and weight | ☐ |
| E5 | **Correction needs a reason:** `run('')` | `422` with an error on `reason`. No new run. | ☐ |
| E6 | **A refund after close:** in terminal 3, `Send-Webhook 'evt_5' 'payment.refunded' 'c_demo_1' 2500` | `200`. Alex's €25.00 is now Refunded. | ☐ |
| E7 | Back in the console: `run('c_demo_1 refunded after close')` | `201`. `total_cents: 1500`, lines Mia **375**, Noah **375**, Lena **750**. `supersedes_id` = id of run 1. | ☐ |
| E8 | Reload the URL from E1 | `current` = run 2. History has 2 runs: run 1 with `status: "superseded"` and `superseded_by_id: 2`. Run 1 still shows its original 4000 split. | ☐ |
| E9 | **Fans can't reach admin:** log in as `alex@example.test` and open the URL from E1 | **403 Forbidden** | ☐ |
| E10 | **Insert-only in the DB:** `php artisan tinker --execute="DB::statement('DELETE FROM allocation_runs');"` | Error: `allocation_runs is insert-only` | ☐ |
| E11 | `php artisan tinker --execute="DB::table('allocation_lines')->update(['amount_cents'=>0]);"` | Error: `allocation_lines is insert-only` | ☐ |
| E12 | **Insert-only in the app:** `php artisan tinker --execute="App\Models\AllocationRun::first()->delete();"` | `InsertOnlyViolation: ... records cannot be deleted.` | ☐ |
| E13 | Reload the URL from E1 as admin | Both runs are still there, unchanged | ☐ |

Console snippet for E2:

```js
const t = decodeURIComponent(document.cookie.match(/XSRF-TOKEN=([^;]+)/)[1]);
const run = (reason) => fetch('/admin/pools/1/allocation-runs', {method:'POST', headers:{'Content-Type':'application/json','Accept':'application/json','X-XSRF-TOKEN':t}, body: JSON.stringify({reason})}).then(async r => console.log(r.status, await r.json()));
```

### F. Security checks

| ID | Steps | Expected | ✓ |
|---|---|---|---|
| F1 | `git check-ignore .env` | Prints `.env` (not committed) | ☐ |
| F2 | Open `.env.example` | `WEBHOOK_SECRET=change-me-dummy-webhook-secret`: a dummy value only | ☐ |
| F3 | **Rate limit:** run the command below this table | The last results are `429` (limit: 120 per minute per IP) | ☐ |
| F4 | `php artisan tinker --execute="`$u = new App\Models\User(['name'=>'x','email'=>'x@x.test','password'=>'p','is_admin'=>true]); var_dump(`$u->is_admin);"` | `NULL`: you can't make yourself admin through mass assignment | ☐ |

Command for F3:

```powershell
1..125 | ForEach-Object { Send-Webhook "rl_$_" 'payment.succeeded' 'x' 1 'bad' } | Select-Object -Last 3
```

---

## 4. Reset

Start again from the demo data at any time:

```powershell
php artisan migrate:fresh --seed
```
