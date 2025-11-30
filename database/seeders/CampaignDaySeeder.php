<?php

namespace Database\Seeders;

use App\Models\CampaignDay;
use Illuminate\Database\Seeder;

/**
 * Seeder for campaign days configuration.
 *
 * Run this seeder only:
 * php artisan db:seed --class=CampaignDaySeeder
 */
class CampaignDaySeeder extends Seeder
{
    public function run(): void
    {
        $startDate = now()->startOfDay();

        for ($i = 0; $i < 2; $i++) {
            CampaignDay::create([
                'date' => $startDate->copy()->addDays($i),
                'total_rewards' => 50,
                'claimed_rewards' => 0,
                'start_time' => '09:00:00',
                'end_time' => '20:00:00',
            ]);
        }
    }
}
