<?php

declare(strict_types=1);

use App\Exceptions\InsertOnlyViolation;
use App\Models\AllocationLine;
use App\Models\AllocationRun;
use App\Models\Contribution;
use App\Models\Member;
use App\Models\Pool;
use App\Models\User;
use App\Services\Allocation\AllocationRunService;
use App\Services\Allocation\AllocationService;
use Illuminate\Database\QueryException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

beforeEach(function () {
    $this->admin = User::factory()->create();
    $this->admin->forceFill(['is_admin' => true])->save();
    $this->pool = Pool::factory()->create();
    foreach ([1, 1, 2] as $weight) {
        Member::factory()->for($this->pool)->create(['weight' => $weight]);
    }
});

function runFor(Pool $pool, User $by, ?string $reason = null): AllocationRun
{
    return app(AllocationRunService::class)->create($pool->id, $by->id, $reason);
}

it('allocates only paid contributions and stores a snapshot', function () {
    Contribution::factory()->for($this->pool)->paid()->create(['amount_cents' => 6000]);
    Contribution::factory()->for($this->pool)->paid()->create(['amount_cents' => 4001]);
    Contribution::factory()->for($this->pool)->refunded()->create(['amount_cents' => 500]);
    Contribution::factory()->for($this->pool)->create(['amount_cents' => 700]); // pending
    Contribution::factory()->paid()->create(['amount_cents' => 9999]);           // other pool

    $run = runFor($this->pool, $this->admin);

    expect($run->total_cents)->toBe(10001)
        // remainders: 10001*1 % 4 = 1, 10001*2 % 4 = 2, so the leftover cent goes to the weight-2 member
        ->and($run->lines->pluck('amount_cents')->all())->toBe([2500, 2500, 5001])
        ->and($run->lines->sum('amount_cents'))->toBe(10001)
        ->and($run->inputs['total_cents'])->toBe(10001)
        ->and(array_column($run->inputs['members'], 'weight'))->toBe([1, 1, 2]);
});

it('can be reproduced from its snapshot even after weights change', function () {
    Contribution::factory()->for($this->pool)->paid()->create(['amount_cents' => 777]);
    $run = runFor($this->pool, $this->admin);

    Member::query()->update(['weight' => 9]);

    $replayed = (new AllocationService)->allocate($run->inputs['total_cents'], $run->inputs['members']);
    expect($replayed)->toBe($run->fresh()->lines->pluck('amount_cents', 'member_id')->all());
});

it('supersedes the previous run with a reason and keeps it on file', function () {
    $paid = Contribution::factory()->for($this->pool)->paid()->create(['amount_cents' => 1000]);
    $first = runFor($this->pool, $this->admin);

    $paid->forceFill(['status' => 'refunded'])->save();
    $second = runFor($this->pool, $this->admin, 'Contribution refunded after close');

    expect($second->supersedes_id)->toBe($first->id)
        ->and($second->sequence)->toBe(2)
        ->and($second->total_cents)->toBe(0)
        ->and($first->fresh()->isSuperseded())->toBeTrue()
        ->and($second->isSuperseded())->toBeFalse()
        ->and(AllocationRun::count())->toBe(2);
});

it('requires a reason to supersede a run', function () {
    runFor($this->pool, $this->admin);

    $this->actingAs($this->admin)
        ->postJson("/admin/pools/{$this->pool->id}/allocation-runs", ['reason' => '   '])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('reason');

    expect(AllocationRun::count())->toBe(1);
});

it('refuses a run for a pool without members', function () {
    $empty = Pool::factory()->create();

    $this->actingAs($this->admin)
        ->postJson("/admin/pools/{$empty->id}/allocation-runs")
        ->assertUnprocessable();
});

it('blocks updates and deletes of runs and lines at the model level', function () {
    $run = runFor($this->pool, $this->admin);
    $line = $run->lines->first();

    expect(fn () => $run->forceFill(['total_cents' => 1])->save())->toThrow(InsertOnlyViolation::class)
        ->and(fn () => $run->delete())->toThrow(InsertOnlyViolation::class)
        ->and(fn () => $line->forceFill(['amount_cents' => 1])->save())->toThrow(InsertOnlyViolation::class)
        ->and(fn () => $line->delete())->toThrow(InsertOnlyViolation::class);
});

it('blocks updates and deletes at the database level', function (string $table, string $sql) {
    runFor($this->pool, $this->admin);

    expect(fn () => DB::statement(str_replace('{t}', $table, $sql)))
        ->toThrow(QueryException::class, "{$table} is insert-only");
})->with(['allocation_runs', 'allocation_lines'])->with([
    'update' => 'UPDATE {t} SET id = id',
    'delete' => 'DELETE FROM {t}',
]);

it('blocks query-builder writes that skip model events', function () {
    runFor($this->pool, $this->admin);

    expect(fn () => AllocationLine::query()->update(['amount_cents' => 0]))->toThrow(QueryException::class)
        ->and(fn () => AllocationRun::query()->delete())->toThrow(QueryException::class);
});

it('cannot fork history: one run per sequence and one successor per run', function () {
    $run = runFor($this->pool, $this->admin);

    $clone = fn (array $overrides) => DB::table('allocation_runs')->insert([
        'pool_id' => $this->pool->id, 'sequence' => 2, 'supersedes_id' => null, 'total_cents' => 0,
        'inputs' => '{}', 'created_by' => $this->admin->id, 'created_at' => now(), ...$overrides,
    ]);

    expect(fn () => $clone(['sequence' => 1]))->toThrow(UniqueConstraintViolationException::class);
    $clone(['supersedes_id' => $run->id]);
    expect(fn () => $clone(['sequence' => 3, 'supersedes_id' => $run->id]))->toThrow(UniqueConstraintViolationException::class);
});

it('shows the current run and full history to an admin', function () {
    $first = runFor($this->pool, $this->admin);
    $second = runFor($this->pool, $this->admin, 'Correction');

    $this->actingAs($this->admin)
        ->getJson("/admin/pools/{$this->pool->id}/allocation-runs")
        ->assertOk()
        ->assertJsonPath('current.id', $second->id)
        ->assertJsonPath('current.status', 'current')
        ->assertJsonPath('history.1.id', $first->id)
        ->assertJsonPath('history.1.status', 'superseded')
        ->assertJsonPath('history.1.superseded_by_id', $second->id)
        ->assertJsonCount(2, 'history');
});

it('creates a run through the endpoint', function () {
    Contribution::factory()->for($this->pool)->paid()->create(['amount_cents' => 10000]);

    $this->actingAs($this->admin)
        ->postJson("/admin/pools/{$this->pool->id}/allocation-runs", ['reason' => 'November close'])
        ->assertCreated()
        ->assertJsonPath('data.total_cents', 10000)
        ->assertJsonPath('data.reason', 'November close');
});

it('forbids non-admins and guests', function () {
    $fan = User::factory()->create();

    $this->actingAs($fan)->getJson("/admin/pools/{$this->pool->id}/allocation-runs")->assertForbidden();
    $this->actingAs($fan)->postJson("/admin/pools/{$this->pool->id}/allocation-runs")->assertForbidden();
    expect(AllocationRun::count())->toBe(0);
});

it('redirects guests to login', function () {
    $this->get("/admin/pools/{$this->pool->id}/allocation-runs")->assertRedirect('/login');
});

it('cannot make a user admin through mass assignment', function () {
    $user = new User(['name' => 'x', 'email' => 'x@example.test', 'password' => 'secret', 'is_admin' => true]);

    expect($user->is_admin)->toBeNull();
});
