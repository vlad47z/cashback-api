<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class StatusResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $data = $this->resource;

        return [
            'campaign_active' => $data['campaign_active'],
            'within_hours' => $data['within_hours'],
            'rewards_remaining' => $data['rewards_remaining'],
            'already_claimed_today' => $data['already_claimed_today'],
            'today_reward' => $data['today_reward'],
        ];
    }
}
