<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class RewardResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'prize_name' => $this->prize->name,
            'prize_code' => $this->prize->code,
            'partner_name' => $this->prize->partner->name,
            'partner_url' => $this->prize->partner->url,
            'claimed_at' => $this->created_at,
        ];
    }
}
