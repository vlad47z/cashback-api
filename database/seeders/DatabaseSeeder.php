<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

/**
 * Main database seeder - runs all seeders.
 *
 * Run all seeders:
 * php artisan db:seed
 *
 * Fresh migration with seeding:
 * php artisan migrate:fresh --seed
 */
class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    public function run(): void
    {
        User::factory()->create([
            'name' => 'Test User',
            'email' => 'test@example.com',
        ]);

        $this->call([
            PartnerSeeder::class,
            PrizeSeeder::class,
            CampaignDaySeeder::class,
        ]);
    }
}
