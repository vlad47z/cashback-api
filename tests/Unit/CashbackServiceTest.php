<?php

namespace Tests\Unit;

use App\DTOs\CampaignStatusDTO;
use App\DTOs\ClaimResultDTO;
use App\Models\CampaignDay;
use App\Models\Partner;
use App\Models\Prize;
use App\Models\Reward;
use App\Models\User;
use App\Services\CashbackService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Redis;
use Tests\TestCase;

class CashbackServiceTest extends TestCase
{
    use RefreshDatabase;

    private CashbackService $service;

    protected function setUp(): void
    {
        parent::setUp();
        $this->service = new CashbackService();
        Redis::flushall();
    }

    /** @test */
    public function it_returns_no_campaign_when_no_campaign_day_exists(): void
    {
        $user = User::factory()->create();

        $result = $this->service->attemptClaim($user);

        $this->assertInstanceOf(ClaimResultDTO::class, $result);
        $this->assertFalse($result->success);
        $this->assertEquals('no_campaign', $result->reason);
        $this->assertEquals('No active campaign today.', $result->message);
    }

    /** @test */
    public function it_returns_outside_hours_when_campaign_is_not_active(): void
    {
        $user = User::factory()->create();

        CampaignDay::create([
            'date' => today(),
            'total_rewards' => 50,
            'claimed_rewards' => 0,
            'start_time' => '09:00:00',
            'end_time' => '20:00:00',
        ]);

        // Set time to 08:00 (before campaign hours)
        Carbon::setTestNow(today()->setTime(8, 0));

        $result = $this->service->attemptClaim($user);

        $this->assertInstanceOf(ClaimResultDTO::class, $result);
        $this->assertFalse($result->success);
        $this->assertEquals('outside_hours', $result->reason);

        Carbon::setTestNow();
    }

    /** @test */
    public function it_returns_already_claimed_when_user_already_has_reward_today(): void
    {
        $user = User::factory()->create();
        $partner = Partner::factory()->create();
        $prize = Prize::factory()->create(['partner_id' => $partner->id]);

        CampaignDay::create([
            'date' => today(),
            'total_rewards' => 50,
            'claimed_rewards' => 1,
            'start_time' => '09:00:00',
            'end_time' => '20:00:00',
        ]);

        Reward::create([
            'user_id' => $user->id,
            'prize_id' => $prize->id,
            'reward_date' => today(),
        ]);

        // Set time to 10:00 (within campaign hours)
        Carbon::setTestNow(today()->setTime(10, 0));

        $result = $this->service->attemptClaim($user);

        $this->assertInstanceOf(ClaimResultDTO::class, $result);
        $this->assertFalse($result->success);
        $this->assertEquals('already_claimed', $result->reason);

        Carbon::setTestNow();
    }

    /** @test */
    public function it_returns_no_rewards_left_when_all_rewards_claimed(): void
    {
        $user = User::factory()->create();
        $partner = Partner::factory()->create();
        Prize::factory()->create(['partner_id' => $partner->id, 'is_claimed' => false]);

        CampaignDay::create([
            'date' => today(),
            'total_rewards' => 50,
            'claimed_rewards' => 50,
            'start_time' => '09:00:00',
            'end_time' => '20:00:00',
        ]);

        // Set Redis counter to 0
        Redis::set('cashback:day:' . today()->format('Y-m-d'), 0);

        Carbon::setTestNow(today()->setTime(10, 0));

        $result = $this->service->attemptClaim($user);

        $this->assertInstanceOf(ClaimResultDTO::class, $result);
        $this->assertFalse($result->success);
        $this->assertEquals('no_rewards_left', $result->reason);

        Carbon::setTestNow();
    }

    /** @test */
    public function it_successfully_claims_reward_when_all_conditions_met(): void
    {
        $user = User::factory()->create();
        $partner = Partner::factory()->withName('Test Partner')->create(['url' => 'https://test.com']);
        $prize = Prize::factory()->create([
            'partner_id' => $partner->id,
            'name' => 'Test Prize',
            'code' => 'TEST-001',
            'is_claimed' => false,
        ]);

        CampaignDay::create([
            'date' => today(),
            'total_rewards' => 50,
            'claimed_rewards' => 0,
            'start_time' => '09:00:00',
            'end_time' => '20:00:00',
        ]);

        Carbon::setTestNow(today()->setTime(10, 0));

        $result = $this->service->attemptClaim($user);

        $this->assertInstanceOf(ClaimResultDTO::class, $result);
        $this->assertTrue($result->success);
        $this->assertNotNull($result->reward);
        $this->assertEquals('Test Prize', $result->reward->prizeName);
        $this->assertEquals('TEST-001', $result->reward->prizeCode);

        // Verify database state
        $this->assertDatabaseHas('rewards', [
            'user_id' => $user->id,
            'prize_id' => $prize->id,
        ]);

        $prize->refresh();
        $this->assertTrue($prize->is_claimed);

        Carbon::setTestNow();
    }

    /** @test */
    public function it_decrements_redis_counter_on_successful_claim(): void
    {
        $user = User::factory()->create();
        $partner = Partner::factory()->create();
        Prize::factory()->create(['partner_id' => $partner->id, 'is_claimed' => false]);

        CampaignDay::create([
            'date' => today(),
            'total_rewards' => 50,
            'claimed_rewards' => 0,
            'start_time' => '09:00:00',
            'end_time' => '20:00:00',
        ]);

        Carbon::setTestNow(today()->setTime(10, 0));

        $this->service->attemptClaim($user);

        $redisKey = 'cashback:day:' . today()->format('Y-m-d');
        $remaining = (int) Redis::get($redisKey);

        $this->assertEquals(49, $remaining);

        Carbon::setTestNow();
    }

    /** @test */
    public function get_status_returns_inactive_when_no_campaign(): void
    {
        $user = User::factory()->create();

        $status = $this->service->getStatus($user);

        $this->assertInstanceOf(CampaignStatusDTO::class, $status);
        $this->assertFalse($status->campaignActive);
        $this->assertFalse($status->withinHours);
        $this->assertEquals(0, $status->rewardsRemaining);
        $this->assertFalse($status->alreadyClaimedToday);
        $this->assertNull($status->todayReward);
    }

    /** @test */
    public function get_status_returns_correct_status_during_active_campaign(): void
    {
        $user = User::factory()->create();

        CampaignDay::create([
            'date' => today(),
            'total_rewards' => 50,
            'claimed_rewards' => 10,
            'start_time' => '09:00:00',
            'end_time' => '20:00:00',
        ]);

        Carbon::setTestNow(today()->setTime(10, 0));

        $status = $this->service->getStatus($user);

        $this->assertInstanceOf(CampaignStatusDTO::class, $status);
        $this->assertTrue($status->campaignActive);
        $this->assertTrue($status->withinHours);
        $this->assertEquals(40, $status->rewardsRemaining);
        $this->assertFalse($status->alreadyClaimedToday);

        Carbon::setTestNow();
    }

    /** @test */
    public function get_status_shows_claimed_reward_when_user_has_claimed_today(): void
    {
        $user = User::factory()->create();
        $partner = Partner::factory()->withName('Test Partner')->create(['url' => 'https://test.com']);
        $prize = Prize::factory()->create([
            'partner_id' => $partner->id,
            'name' => 'Test Prize',
            'code' => 'TEST-001',
        ]);

        CampaignDay::create([
            'date' => today(),
            'total_rewards' => 50,
            'claimed_rewards' => 1,
            'start_time' => '09:00:00',
            'end_time' => '20:00:00',
        ]);

        Reward::create([
            'user_id' => $user->id,
            'prize_id' => $prize->id,
            'reward_date' => today(),
        ]);

        Carbon::setTestNow(today()->setTime(10, 0));

        $status = $this->service->getStatus($user);

        $this->assertInstanceOf(CampaignStatusDTO::class, $status);
        $this->assertTrue($status->alreadyClaimedToday);
        $this->assertNotNull($status->todayReward);
        $this->assertEquals('Test Prize', $status->todayReward->prizeName);
        $this->assertEquals('TEST-001', $status->todayReward->prizeCode);

        Carbon::setTestNow();
    }
}
