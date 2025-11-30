<?php

namespace Tests\Feature;

use App\Models\CampaignDay;
use App\Models\Partner;
use App\Models\PartnerTranslation;
use App\Models\Prize;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Redis;
use Tests\TestCase;

class CashbackTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Redis::flushall();
    }

    private function createCampaignDay(array $overrides = []): CampaignDay
    {
        return CampaignDay::create(array_merge([
            'date' => today(),
            'total_rewards' => 50,
            'claimed_rewards' => 0,
            'start_time' => '00:00:00',
            'end_time' => '23:59:59',
        ], $overrides));
    }

    private function createPartnerWithPrizes(int $prizeCount = 5): Partner
    {
        $partner = Partner::create([
            'code' => 'pt1',
            'url' => 'https://example.com',
        ]);

        PartnerTranslation::create([
            'partner_id' => $partner->id,
            'locale' => 'en',
            'name' => 'Partner Name EN',
        ]);

        PartnerTranslation::create([
            'partner_id' => $partner->id,
            'locale' => 'de',
            'name' => 'Partner Name DE',
        ]);

        for ($i = 0; $i < $prizeCount; $i++) {
            Prize::create([
                'partner_id' => $partner->id,
                'name' => "Prize $i",
                'description' => "Description $i",
                'code' => "code-$i",
                'is_claimed' => false,
            ]);
        }

        return $partner;
    }

    public function test_user_can_register()
    {
        $response = $this->postJson('/api/register', [
            'name' => 'Test User',
            'email' => 'test@example.com',
            'password' => 'password123',
            'password_confirmation' => 'password123',
        ]);

        $response->assertStatus(201)
            ->assertJsonStructure(['user', 'token']);
    }

    public function test_user_can_login()
    {
        $user = User::factory()->create([
            'email' => 'test@example.com',
            'password' => bcrypt('password123'),
        ]);

        $response = $this->postJson('/api/login', [
            'email' => 'test@example.com',
            'password' => 'password123',
        ]);

        $response->assertStatus(200)
            ->assertJsonStructure(['user', 'token']);
    }

    public function test_user_can_claim_reward_during_active_campaign()
    {
        $this->createCampaignDay();
        $this->createPartnerWithPrizes();

        $user = User::factory()->create();

        $response = $this->actingAs($user, 'sanctum')
            ->postJson('/api/play');

        $response->assertStatus(200)
            ->assertJson(['success' => true])
            ->assertJsonStructure([
                'success',
                'message',
                'reward' => [
                    'prize_name',
                    'prize_code',
                    'partner_name',
                    'partner_url',
                ],
            ]);
    }

    public function test_user_cannot_claim_reward_twice_same_day()
    {
        $this->createCampaignDay();
        $this->createPartnerWithPrizes();

        $user = User::factory()->create();

        $this->actingAs($user, 'sanctum')->postJson('/api/play');

        $response = $this->actingAs($user, 'sanctum')
            ->postJson('/api/play');

        $response->assertStatus(409)
            ->assertJson([
                'success' => false,
                'reason' => 'already_claimed',
            ]);
    }

    public function test_user_cannot_claim_outside_campaign_hours()
    {
        $this->createCampaignDay([
            'start_time' => '09:00:00',
            'end_time' => '09:01:00',
        ]);
        $this->createPartnerWithPrizes();

        $user = User::factory()->create();

        $response = $this->actingAs($user, 'sanctum')
            ->postJson('/api/play');

        $response->assertStatus(400)
            ->assertJson([
                'success' => false,
                'reason' => 'outside_hours',
            ]);
    }

    public function test_user_cannot_claim_when_no_campaign()
    {
        $this->createPartnerWithPrizes();

        $user = User::factory()->create();

        $response = $this->actingAs($user, 'sanctum')
            ->postJson('/api/play');

        $response->assertStatus(400)
            ->assertJson([
                'success' => false,
                'reason' => 'no_campaign',
            ]);
    }

    public function test_user_cannot_claim_when_all_rewards_claimed()
    {
        $this->createCampaignDay(['total_rewards' => 1]);
        $this->createPartnerWithPrizes(2);

        $user1 = User::factory()->create();
        $user2 = User::factory()->create();

        $this->actingAs($user1, 'sanctum')->postJson('/api/play');

        $response = $this->actingAs($user2, 'sanctum')
            ->postJson('/api/play');

        $response->assertStatus(410)
            ->assertJson([
                'success' => false,
                'reason' => 'no_rewards_left',
            ]);
    }

    public function test_status_endpoint_returns_campaign_info()
    {
        $this->createCampaignDay();
        $this->createPartnerWithPrizes();

        $user = User::factory()->create();

        $response = $this->actingAs($user, 'sanctum')
            ->getJson('/api/status');

        $response->assertStatus(200)
            ->assertJsonStructure([
                'campaign_active',
                'within_hours',
                'rewards_remaining',
                'already_claimed_today',
                'today_reward',
            ]);
    }

    public function test_status_shows_claimed_reward()
    {
        $this->createCampaignDay();
        $this->createPartnerWithPrizes();

        $user = User::factory()->create();

        $this->actingAs($user, 'sanctum')->postJson('/api/play');

        $response = $this->actingAs($user, 'sanctum')
            ->getJson('/api/status');

        $response->assertStatus(200)
            ->assertJson([
                'already_claimed_today' => true,
            ])
            ->assertJsonStructure([
                'today_reward' => [
                    'prize_name',
                    'prize_code',
                    'partner_name',
                    'partner_url',
                    'claimed_at',
                ],
            ]);
    }

    public function test_partner_name_localization_english()
    {
        $this->createCampaignDay();
        $this->createPartnerWithPrizes();

        $user = User::factory()->create();

        $response = $this->actingAs($user, 'sanctum')
            ->withHeader('Accept-Language', 'en')
            ->postJson('/api/play');

        $response->assertStatus(200)
            ->assertJsonPath('reward.partner_name', 'Partner Name EN');
    }

    public function test_partner_name_localization_german()
    {
        $this->createCampaignDay();
        $this->createPartnerWithPrizes();

        $user = User::factory()->create();

        $response = $this->actingAs($user, 'sanctum')
            ->withHeader('Accept-Language', 'de')
            ->postJson('/api/play');

        $response->assertStatus(200)
            ->assertJsonPath('reward.partner_name', 'Partner Name DE');
    }

    public function test_unauthenticated_user_cannot_play()
    {
        $response = $this->postJson('/api/play');

        $response->assertStatus(401);
    }

    public function test_unauthenticated_user_cannot_check_status()
    {
        $response = $this->getJson('/api/status');

        $response->assertStatus(401);
    }
}
