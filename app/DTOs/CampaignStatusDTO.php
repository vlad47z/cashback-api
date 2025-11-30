<?php

namespace App\DTOs;

/**
 * Data Transfer Object for campaign status.
 */
readonly class CampaignStatusDTO
{
    public function __construct(
        public bool $campaignActive,
        public bool $withinHours,
        public int $rewardsRemaining,
        public bool $alreadyClaimedToday,
        public ?RewardDTO $todayReward = null,
    ) {}

    public function toArray(): array
    {
        return [
            'campaign_active' => $this->campaignActive,
            'within_hours' => $this->withinHours,
            'rewards_remaining' => $this->rewardsRemaining,
            'already_claimed_today' => $this->alreadyClaimedToday,
            'today_reward' => $this->todayReward?->toArray(),
        ];
    }
}
