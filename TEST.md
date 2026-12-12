# How to test TeamPool

## How it works
1. A **fan** pays into a pool. The payment starts as `pending`.
2. The **payment provider** confirms it by sending a **webhook** (an HTTP POST). The app sets the payment to `paid` or `refunded`.
3. The **admin** creates an **allocation run**, which splits all paid money between the athletes by weight.
4. The fan sees their own payments on **My contributions**.

There is no payment provider here, so in step 2 **you play the provider** with the `Send-Webhook` command below.

## Logins (password for all: `password`)
| Email | Role | Starting data |
|---|---|---|
| `admin@example.test` | admin | none |
| `alex@example.test` | fan | €25.00 paid · €10.00 refunded · €15.00 pending (`c_demo_3`) |
| `sam@example.test` | fan | €75.01 paid (`c_demo_4`) |

Athletes: Mia (weight 1), Noah (weight 1), Lena (weight 2).

---

## Setup: open 3 PowerShell terminals in `d:\teampool`

**Terminal 1**: reset the data and start the website (leave it running):
```powershell
php artisan migrate:fresh --seed
php artisan serve
```

**Terminal 2**: start the queue worker, which processes the webhooks (leave it running):
```powershell
php artisan queue:work
```

**Terminal 3**: this is where you type the test commands. Paste this block **once** (it defines two commands, so nothing visible happens):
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
function Show-Events { php artisan tinker --execute="foreach (App\Models\WebhookEvent::orderBy('id')->get() as `$e) echo `$e->event_id.' => '.`$e->outcome.PHP_EOL;" }
```
- `Send-Webhook <event-id> <type> <contribution> <cents>` sends a signed webhook, like the real provider would.
- `Show-Events` lists the webhooks the app stored and what it did with each one.
- If you close terminal 3, paste the block again.

---

## Tests (do them in order)

### 1. Automated tests (Terminal 3)
```powershell
php artisan test
```
✅ `Tests: 90 passed`

### 2. Money splitting (Terminal 3)
```powershell
php artisan tinker --execute="print_r(app(App\Services\Allocation\AllocationService::class)->allocate(10000, [['id'=>1,'weight'=>1],['id'=>2,'weight'=>1],['id'=>3,'weight'=>1]]));"
```
✅ `[1] => 3334 [2] => 3333 [3] => 3333`: the total is exact, and the extra cent goes to the lowest id.

```powershell
php artisan tinker --execute="print_r(app(App\Services\Allocation\AllocationService::class)->allocate(100, [['id'=>1,'weight'=>0],['id'=>2,'weight'=>0],['id'=>3,'weight'=>0]]));"
```
✅ `34, 33, 33`: all weights are 0, so it splits equally.

### 3. Fan page (Browser)
| Do | ✅ Expected |
|---|---|
| Open http://127.0.0.1:8000/login and log in as `alex@example.test` → click **My contributions** | 2 rows: €25.00 Paid, €10.00 Refunded. The pending €15.00 is hidden. |
| Open http://127.0.0.1:8000/my/contributions/c_demo_4 (Sam's payment) | **404**: Alex can't see Sam's data |
| Press **Ctrl+U**, then search for `@example` | No match: no emails are sent to the browser |

### 4. Webhooks (Terminal 3, keep Alex's page open in the browser)
| Run in Terminal 3 | ✅ Expected |
|---|---|
| `Send-Webhook 'evt_x' 'payment.succeeded' 'c_demo_3' 1500 'fake-signature'` | `401`: a forged webhook is rejected |
| `Send-Webhook 'evt_1' 'payment.succeeded' 'c_demo_3' 1500` | `200`. Terminal 2 shows the job `DONE`. Refresh Alex's page: **€15.00 Paid** appears. |
| `Send-Webhook 'evt_1' 'payment.succeeded' 'c_demo_3' 1500` (same again) | `200`, but **no** new job in Terminal 2: a duplicate is ignored |
| `Send-Webhook 'evt_2' 'payment.refunded' 'c_demo_4' 7501` | `200`: refund **before** the payment |
| `Send-Webhook 'evt_3' 'payment.succeeded' 'c_demo_4' 7501` | `200`: the late payment event |
| `Show-Events` | `evt_1 => paid`, `evt_2 => refunded`, `evt_3 => ignored_already_refunded` |

Log in as `sam@example.test` in the browser → My contributions: ✅ €75.01 is **Refunded**. The late payment didn't overwrite it.

### 5. Allocation runs (Browser as admin)
1. Log out, log in as `admin@example.test`, and open http://127.0.0.1:8000/admin/pools/1/allocation-runs
   ✅ `"current": null`: no runs yet.
2. Press **F12 → Console** and paste:
   ```js
   const t = decodeURIComponent(document.cookie.match(/XSRF-TOKEN=([^;]+)/)[1]);
   const run = (reason) => fetch('/admin/pools/1/allocation-runs', {method:'POST', headers:{'Content-Type':'application/json','Accept':'application/json','X-XSRF-TOKEN':t}, body: JSON.stringify({reason})}).then(async r => console.log(r.status, await r.json()));
   ```

| Type in the Console | ✅ Expected |
|---|---|
| `run('November close')` | `201`, `total_cents: 4000` (€25 + €15 paid), lines **1000 / 1000 / 2000** |
| `run('')` | `422`: a correction needs a reason |

Then refund a payment after the run, in **Terminal 3**:
```powershell
Send-Webhook 'evt_4' 'payment.refunded' 'c_demo_1' 2500
```

| Type in the Console | ✅ Expected |
|---|---|
| `run('Alex refunded after close')` | `201`, `total_cents: 1500`, lines **375 / 375 / 750**, `supersedes_id: 1` |

Reload the admin URL: ✅ run 2 is `current`, and run 1 is still there, marked `superseded`.

Log in as `alex@example.test` and open the admin URL: ✅ **403**

### 6. Runs can't be changed or deleted (Terminal 3)
```powershell
php artisan tinker --execute="DB::statement('DELETE FROM allocation_runs');"
```
✅ Error: `allocation_runs is insert-only`. The database itself blocks the delete.

---

**Start over at any time:** stop Terminal 1 (Ctrl+C) and run `php artisan migrate:fresh --seed`, then `php artisan serve` again.
