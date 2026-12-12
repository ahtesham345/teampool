<?php

declare(strict_types=1);

use App\Models\Contribution;
use App\Models\Member;
use App\Models\Pool;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    $this->pool = Pool::factory()->create(['name' => 'Harbour Rowers']);
    Member::factory()->for($this->pool)->create(['weight' => 7331]);
    $this->fan = User::factory()->create(['email' => 'fan-one@example.test']);
    $this->other = User::factory()->create(['email' => 'fan-two@example.test']);

    $this->paid = Contribution::factory()->for($this->pool)->for($this->fan)->paid()
        ->create(['reference' => 'c_mine_paid', 'amount_cents' => 2500]);
    $this->refunded = Contribution::factory()->for($this->pool)->for($this->fan)->refunded()
        ->create(['reference' => 'c_mine_refunded', 'amount_cents' => 1000]);
    $this->pending = Contribution::factory()->for($this->pool)->for($this->fan)
        ->create(['reference' => 'c_mine_pending']);
    $this->theirs = Contribution::factory()->for($this->pool)->for($this->other)->paid()
        ->create(['reference' => 'c_theirs', 'amount_cents' => 8888]);
});

const ALLOWED_KEYS = ['reference', 'amount_cents', 'date', 'status', 'pool_name'];

it('requires login', function () {
    $this->get('/my/contributions')->assertRedirect('/login');
    $this->get('/my/contributions/c_mine_paid')->assertRedirect('/login');
});

it('shows only the fan\'s own paid and refunded contributions', function () {
    $this->actingAs($this->fan)->get('/my/contributions')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Contributions/Index')
            ->has('contributions', 2)
            ->where('contributions', fn ($rows) => collect($rows)->pluck('reference')->sort()->values()->all()
                === ['c_mine_paid', 'c_mine_refunded']));
});

it('sends only the allowed keys to the page', function () {
    $this->actingAs($this->fan)->get('/my/contributions')
        ->assertInertia(fn (Assert $page) => $page
            ->where('auth.user', ['name' => $this->fan->name])
            ->has('contributions.0', fn (Assert $row) => $row->hasAll(ALLOWED_KEYS)) // strict: no ->etc()
            ->has('contributions.1', fn (Assert $row) => $row
                ->where('reference', 'c_mine_paid')
                ->where('amount_cents', 2500)
                ->where('status', 'paid')
                ->where('pool_name', 'Harbour Rowers')
                ->where('date', $this->paid->created_at->toDateString())));
});

it('never leaks emails, weights, internal ids or other fans\' data in the HTML', function () {
    $html = $this->actingAs($this->fan)->get('/my/contributions')->getContent();

    expect($html)
        ->not->toContain('fan-one@example.test')
        ->not->toContain('fan-two@example.test')
        ->not->toContain('c_theirs')
        ->not->toContain('8888')
        ->not->toContain('7331')
        ->not->toContain('&quot;user_id&quot;')
        ->not->toContain('&quot;pool_id&quot;')
        ->not->toContain('&quot;id&quot;');
});

it('shows a single own contribution with only the allowed keys', function () {
    $this->actingAs($this->fan)->get('/my/contributions/c_mine_refunded')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Contributions/Show')
            ->has('contribution', fn (Assert $c) => $c->hasAll(ALLOWED_KEYS)->where('status', 'refunded')));
});

it('returns 404 when a fan changes the URL to another fan\'s contribution', function () {
    $this->actingAs($this->fan)->get('/my/contributions/c_theirs')->assertNotFound();
    $this->actingAs($this->other)->get('/my/contributions/c_mine_paid')->assertNotFound();
});

it('returns 404 for numeric ids, unknown references and pending contributions', function (string $ref) {
    $this->actingAs($this->fan)->get("/my/contributions/{$ref}")->assertNotFound();
})->with([
    'numeric internal id' => fn () => (string) $this->theirs->id,
    'unknown' => 'c_nope',
    'pending' => 'c_mine_pending',
    'bad characters' => "c_mine_paid'--",
]);
