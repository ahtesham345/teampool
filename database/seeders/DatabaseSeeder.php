<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Models\Contribution;
use App\Models\Member;
use App\Models\Pool;
use App\Models\User;
use Illuminate\Database\Seeder;

/** Fictional demo data. Every account's password is "password". */
class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $admin = User::factory()->create(['name' => 'Demo Admin', 'email' => 'admin@example.test']);
        $admin->forceFill(['is_admin' => true])->save();

        $fanA = User::factory()->create(['name' => 'Fan Alex', 'email' => 'alex@example.test']);
        $fanB = User::factory()->create(['name' => 'Fan Sam', 'email' => 'sam@example.test']);

        $pool = Pool::factory()->create(['name' => 'Harbour Rowing Club']);
        foreach (['Mia' => 1, 'Noah' => 1, 'Lena' => 2] as $name => $weight) {
            Member::factory()->for($pool)->create(['name' => $name, 'weight' => $weight]);
        }

        Contribution::factory()->for($pool)->for($fanA)->paid()->create(['reference' => 'c_demo_1', 'amount_cents' => 2500]);
        Contribution::factory()->for($pool)->for($fanA)->refunded()->create(['reference' => 'c_demo_2', 'amount_cents' => 1000]);
        Contribution::factory()->for($pool)->for($fanA)->create(['reference' => 'c_demo_3', 'amount_cents' => 1500]); // pending: try the webhook
        Contribution::factory()->for($pool)->for($fanB)->paid()->create(['reference' => 'c_demo_4', 'amount_cents' => 7501]);
    }
}
