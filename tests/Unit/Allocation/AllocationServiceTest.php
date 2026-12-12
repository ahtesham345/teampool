<?php

declare(strict_types=1);

use App\Services\Allocation\AllocationService;
use App\Services\Allocation\InvalidAllocationException;

function m(array $weights, int $startId = 1): array
{
    $members = [];
    foreach ($weights as $i => $w) {
        $members[] = ['id' => $startId + $i, 'weight' => $w];
    }
    return $members;
}

beforeEach(function () {
    $this->service = new AllocationService();
});

it('splits by weight', function () {
    expect($this->service->allocate(10000, m([1, 1, 2])))
        ->toBe([1 => 2500, 2 => 2500, 3 => 5000]);
});

it('gives the leftover cent to the lowest id on a tie', function () {
    expect($this->service->allocate(10000, m([1, 1, 1])))
        ->toBe([1 => 3334, 2 => 3333, 3 => 3333]);
});

it('splits equally when all weights are zero', function () {
    expect($this->service->allocate(100, m([0, 0, 0])))
        ->toBe([1 => 34, 2 => 33, 3 => 33]);
});

it('splits equally when all weights are missing', function () {
    $members = [['id' => 1], ['id' => 2, 'weight' => null]];
    expect($this->service->allocate(101, $members))->toBe([1 => 51, 2 => 50]);
});

it('breaks ties by lowest id, not by input order', function () {
    $members = [['id' => 9, 'weight' => 1], ['id' => 5, 'weight' => 1]];
    expect($this->service->allocate(1, $members))->toBe([9 => 0, 5 => 1]);
});

it('gives the single cent to id 5 over id 9', function () {
    expect($this->service->allocate(1, [
        ['id' => 5, 'weight' => 1],
        ['id' => 9, 'weight' => 1],
    ]))->toBe([5 => 1, 9 => 0]);
});

it('gives leftover to the largest remainder, not just the lowest id', function () {
    // total 10, weights 1,2,2 -> exact 2.0, 4.0, 4.0 (no leftover)
    // total 10, weights 3,3,4 -> exact 3.0,3.0,4.0
    // total 7, weights 1,1,1 -> 2,2,2 + 1 leftover to id 1
    // total 5, weights 2,2,1 -> exact 2,2,1 ; use a case with distinct remainders:
    // total 10, weights 1,1,1,7 (sum 10) is exact; use total 11:
    // exact: 1.1, 1.1, 1.1, 7.7 -> floor 1,1,1,7 (=10), leftover 1 -> id 4 (rem .7)
    expect($this->service->allocate(11, m([1, 1, 1, 7])))
        ->toBe([1 => 1, 2 => 1, 3 => 1, 4 => 8]);
});

it('returns an empty result for no members', function () {
    expect($this->service->allocate(10000, []))->toBe([]);
});

it('gives everyone zero when the total is zero', function () {
    expect($this->service->allocate(0, m([1, 2])))->toBe([1 => 0, 2 => 0]);
});

it('gives zero to zero-weight members when others have weight', function () {
    expect($this->service->allocate(100, m([0, 1])))->toBe([1 => 0, 2 => 100]);
});

it('rejects a negative total', function () {
    $this->service->allocate(-1, m([1]));
})->throws(InvalidAllocationException::class);

it('rejects a negative total even with no members', function () {
    $this->service->allocate(-1, []);
})->throws(InvalidAllocationException::class);

it('rejects a negative weight', function () {
    $this->service->allocate(100, m([1, -1]));
})->throws(InvalidAllocationException::class);

it('rejects duplicate member ids', function () {
    $this->service->allocate(100, [
        ['id' => 1, 'weight' => 1],
        ['id' => 1, 'weight' => 2],
    ]);
})->throws(InvalidAllocationException::class);

it('rejects non-integer weights', function () {
    $this->service->allocate(100, [['id' => 1, 'weight' => 1.5]]);
})->throws(InvalidAllocationException::class);

it('rejects arithmetic overflow instead of returning wrong money', function () {
    $this->service->allocate(PHP_INT_MAX, m([2, 1]));
})->throws(InvalidAllocationException::class);

it('always sums exactly to the total', function () {
    mt_srand(12345);
    for ($run = 0; $run < 500; $run++) {
        $total = mt_rand(0, 1_000_000);
        $members = m(array_map(fn () => mt_rand(0, 50), range(1, mt_rand(1, 12))));

        expect(array_sum($this->service->allocate($total, $members)))->toBe($total);
    }
});

it('gives the same amounts regardless of input order', function () {
    $members = m([3, 1, 4, 1, 5, 9, 2, 6]);
    $forward = $this->service->allocate(1_000_003, $members);
    $backward = $this->service->allocate(1_000_003, array_reverse($members));

    ksort($forward);
    ksort($backward);
    expect($backward)->toBe($forward);
});
