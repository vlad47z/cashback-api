<?php

namespace Tests\Feature;

use App\Models\CampaignDay;
use App\Models\Partner;
use App\Models\PartnerTranslation;
use App\Models\Prize;
use App\Models\Reward;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Redis;
use Tests\TestCase;

class ConcurrencyStressTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Redis::flushall();
    }

    public function test_concurrent_claims_respect_daily_limit(): void
    {
        Carbon::setTestNow(today()->setTime(10, 0));

        $partner = Partner::create([
            'code' => 'TEST-PARTNER',
            'url' => 'https://test.com',
        ]);

        PartnerTranslation::create([
            'partner_id' => $partner->id,
            'locale' => 'en',
            'name' => 'Test Partner',
        ]);

        $dailyLimit = 10;

        for ($i = 1; $i <= $dailyLimit; $i++) {
            Prize::create([
                'partner_id' => $partner->id,
                'name' => "Prize $i",
                'description' => "Description $i",
                'code' => "PRIZE-$i",
                'is_claimed' => false,
            ]);
        }

        CampaignDay::create([
            'date' => today(),
            'total_rewards' => $dailyLimit,
            'claimed_rewards' => 0,
            'start_time' => '09:00:00',
            'end_time' => '20:00:00',
        ]);

        $numberOfUsers = 25;
        $users = [];

        for ($i = 1; $i <= $numberOfUsers; $i++) {
            $users[] = User::factory()->create([
                'email' => "user$i@test.com",
            ]);
        }

        $results = [
            'success' => 0,
            'no_rewards_left' => 0,
            'errors' => 0,
        ];

        foreach ($users as $user) {
            $response = $this->actingAs($user, 'sanctum')
                ->postJson('/api/play');

            if ($response->status() === 200) {
                $results['success']++;
            } elseif ($response->status() === 410) {
                $results['no_rewards_left']++;
            } else {
                $results['errors']++;
            }
        }

        $this->assertEquals($dailyLimit, $results['success'], 'Exactly daily limit users should get rewards');
        $this->assertEquals($numberOfUsers - $dailyLimit, $results['no_rewards_left'], 'Remaining users should get no_rewards_left');
        $this->assertEquals(0, $results['errors'], 'There should be no unexpected errors');

        $this->assertEquals($dailyLimit, Reward::count(), 'Database should have exactly daily limit rewards');
        $this->assertEquals($dailyLimit, Prize::where('is_claimed', true)->count(), 'All prizes should be claimed');
        $this->assertEquals(0, Prize::where('is_claimed', false)->count(), 'No unclaimed prizes should remain');

        $redisCount = (int) Redis::get('cashback:day:' . today()->format('Y-m-d'));
        $this->assertEquals(0, $redisCount, 'Redis counter should be at zero');

        Carbon::setTestNow();
    }

    public function test_same_user_cannot_claim_multiple_rewards(): void
    {
        Carbon::setTestNow(today()->setTime(10, 0));

        $partner = Partner::create([
            'code' => 'TEST-PARTNER',
            'url' => 'https://test.com',
        ]);

        PartnerTranslation::create([
            'partner_id' => $partner->id,
            'locale' => 'en',
            'name' => 'Test Partner',
        ]);

        for ($i = 1; $i <= 5; $i++) {
            Prize::create([
                'partner_id' => $partner->id,
                'name' => "Prize $i",
                'description' => "Description $i",
                'code' => "PRIZE-$i",
                'is_claimed' => false,
            ]);
        }

        CampaignDay::create([
            'date' => today(),
            'total_rewards' => 5,
            'claimed_rewards' => 0,
            'start_time' => '09:00:00',
            'end_time' => '20:00:00',
        ]);

        $user = User::factory()->create();

        $results = [
            'success' => 0,
            'already_claimed' => 0,
        ];

        for ($attempt = 1; $attempt <= 5; $attempt++) {
            $response = $this->actingAs($user, 'sanctum')
                ->postJson('/api/play');

            if ($response->status() === 200) {
                $results['success']++;
            } elseif ($response->status() === 409) {
                $results['already_claimed']++;
            }
        }

        $this->assertEquals(1, $results['success'], 'User should only succeed once');
        $this->assertEquals(4, $results['already_claimed'], 'Subsequent attempts should be rejected');
        $this->assertEquals(1, Reward::where('user_id', $user->id)->count(), 'User should have exactly one reward');

        Carbon::setTestNow();
    }

    public function test_high_volume_claims_maintains_data_integrity(): void
    {
        Carbon::setTestNow(today()->setTime(10, 0));

        $partner = Partner::create([
            'code' => 'TEST-PARTNER',
            'url' => 'https://test.com',
        ]);

        PartnerTranslation::create([
            'partner_id' => $partner->id,
            'locale' => 'en',
            'name' => 'Test Partner',
        ]);

        $totalPrizes = 50;

        for ($i = 1; $i <= $totalPrizes; $i++) {
            Prize::create([
                'partner_id' => $partner->id,
                'name' => "Prize $i",
                'description' => "Description $i",
                'code' => "PRIZE-$i",
                'is_claimed' => false,
            ]);
        }

        CampaignDay::create([
            'date' => today(),
            'total_rewards' => $totalPrizes,
            'claimed_rewards' => 0,
            'start_time' => '09:00:00',
            'end_time' => '20:00:00',
        ]);

        $numberOfUsers = 100;
        $users = [];

        for ($i = 1; $i <= $numberOfUsers; $i++) {
            $users[] = User::factory()->create([
                'email' => "user$i@test.com",
            ]);
        }

        $successCount = 0;
        $noRewardsCount = 0;

        foreach ($users as $user) {
            $response = $this->actingAs($user, 'sanctum')
                ->postJson('/api/play');

            if ($response->status() === 200) {
                $successCount++;
            } elseif ($response->status() === 410) {
                $noRewardsCount++;
            }
        }

        $this->assertEquals($totalPrizes, $successCount, "Should have exactly $totalPrizes successful claims");
        $this->assertEquals($numberOfUsers - $totalPrizes, $noRewardsCount, 'Remaining users should get no_rewards_left');

        $this->assertEquals($totalPrizes, Reward::count(), 'Rewards count should match total prizes');
        $this->assertEquals($totalPrizes, Prize::where('is_claimed', true)->count(), 'All prizes should be claimed');
        $this->assertEquals(0, Prize::where('is_claimed', false)->count(), 'No unclaimed prizes');

        $uniqueUsers = Reward::distinct('user_id')->count('user_id');
        $this->assertEquals($totalPrizes, $uniqueUsers, 'Each reward should be for a unique user');

        $uniquePrizes = Reward::distinct('prize_id')->count('prize_id');
        $this->assertEquals($totalPrizes, $uniquePrizes, 'Each reward should be for a unique prize');

        $campaignDay = CampaignDay::where('date', today())->first();
        $this->assertEquals($totalPrizes, $campaignDay->claimed_rewards, 'Campaign day claimed_rewards should match');

        Carbon::setTestNow();
    }
}
