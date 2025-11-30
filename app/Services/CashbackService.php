<?php

namespace App\Services;

use App\DTOs\CampaignStatusDTO;
use App\DTOs\ClaimResultDTO;
use App\DTOs\RewardDTO;
use App\Models\CampaignDay;
use App\Models\Prize;
use App\Models\Reward;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Redis;

class CashbackService
{
    private const REDIS_KEY_PREFIX = 'cashback:day:';

    public function attemptClaim(User $user): ClaimResultDTO
    {
        $today = today();
        $campaignDay = CampaignDay::where('date', $today)->first();

        if (!$campaignDay) {
            Log::info('Claim attempt failed: no campaign', ['user_id' => $user->id]);
            return ClaimResultDTO::failure('no_campaign', 'No active campaign today.');
        }

        if (!$campaignDay->isActive()) {
            Log::info('Claim attempt failed: outside hours', ['user_id' => $user->id]);
            return ClaimResultDTO::failure('outside_hours', 'Campaign is only active between 09:00 and 20:00.');
        }

        if ($user->hasClaimedRewardToday()) {
            Log::info('Claim attempt failed: already claimed', ['user_id' => $user->id]);
            return ClaimResultDTO::failure('already_claimed', 'You have already claimed a reward today.');
        }

        $redisKey = self::REDIS_KEY_PREFIX . $today->format('Y-m-d');

        $this->initializeRedisCounter($redisKey, $campaignDay);

        $remainingRewards = Redis::decr($redisKey);

        if ($remainingRewards < 0) {
            Redis::incr($redisKey);
            Log::info('Claim attempt failed: no rewards left', ['user_id' => $user->id]);
            return ClaimResultDTO::failure('no_rewards_left', 'All rewards for today have been claimed.');
        }

        try {
            $prize = $this->claimPrize($user, $campaignDay);

            Log::info('Reward claimed successfully', [
                'user_id' => $user->id,
                'prize_id' => $prize->id,
                'prize_code' => $prize->code,
                'partner_id' => $prize->partner_id,
                'remaining_rewards' => $remainingRewards,
            ]);

            $rewardDTO = new RewardDTO(
                prizeName: $prize->name,
                prizeCode: $prize->code,
                partnerName: $prize->partner->name,
                partnerUrl: $prize->partner->url,
            );

            return ClaimResultDTO::success($rewardDTO);
        } catch (\Exception $e) {
            Redis::incr($redisKey);

            Log::error('Claim failed with exception', [
                'user_id' => $user->id,
                'error' => $e->getMessage(),
            ]);

            return ClaimResultDTO::failure('claim_failed', 'Failed to claim reward. Please try again.');
        }
    }

    private function initializeRedisCounter(string $redisKey, CampaignDay $campaignDay): void
    {
        $lockKey = $redisKey . ':lock';
        $lock = Redis::set($lockKey, '1', 'NX', 'EX', 10);

        if ($lock) {
            $exists = Redis::exists($redisKey);

            if (!$exists) {
                $remaining = $campaignDay->total_rewards - $campaignDay->claimed_rewards;
                Redis::set($redisKey, $remaining);
                Redis::expireat($redisKey, $campaignDay->date->endOfDay()->timestamp + 3600);
            }

            Redis::del($lockKey);
        }
    }

    private function claimPrize(User $user, CampaignDay $campaignDay): Prize
    {
        return DB::transaction(function () use ($user, $campaignDay) {
            $prize = Prize::where('is_claimed', false)
                ->lockForUpdate()
                ->first();

            if (!$prize) {
                throw new \Exception('No prizes available');
            }

            $prize->is_claimed = true;
            $prize->save();

            Reward::create([
                'user_id' => $user->id,
                'prize_id' => $prize->id,
                'reward_date' => today(),
            ]);

            $campaignDay->increment('claimed_rewards');

            return $prize->load('partner.translations');
        });
    }

    public function getStatus(User $user): CampaignStatusDTO
    {
        $today = today();
        $campaignDay = CampaignDay::where('date', $today)->first();

        $todayReward = $user->rewards()
            ->with('prize.partner.translations')
            ->where('reward_date', $today)
            ->first();

        $campaignActive = false;
        $withinHours = false;
        $rewardsRemaining = 0;

        if ($campaignDay) {
            $redisKey = self::REDIS_KEY_PREFIX . $today->format('Y-m-d');
            $remaining = Redis::get($redisKey);

            $campaignActive = true;
            $withinHours = $campaignDay->isActive();
            $rewardsRemaining = $remaining !== null
                ? (int) $remaining
                : ($campaignDay->total_rewards - $campaignDay->claimed_rewards);
        }

        $todayRewardDTO = null;
        if ($todayReward) {
            $todayRewardDTO = new RewardDTO(
                prizeName: $todayReward->prize->name,
                prizeCode: $todayReward->prize->code,
                partnerName: $todayReward->prize->partner->name,
                partnerUrl: $todayReward->prize->partner->url,
                claimedAt: $todayReward->created_at->toIso8601String(),
            );
        }

        return new CampaignStatusDTO(
            campaignActive: $campaignActive,
            withinHours: $withinHours,
            rewardsRemaining: $rewardsRemaining,
            alreadyClaimedToday: $todayReward !== null,
            todayReward: $todayRewardDTO,
        );
    }
}
