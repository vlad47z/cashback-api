<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class CampaignDay extends Model
{
    protected $fillable = ['date', 'total_rewards', 'claimed_rewards', 'start_time', 'end_time'];

    protected $casts = [
        'date' => 'date',
        'start_time' => 'datetime:H:i:s',
        'end_time' => 'datetime:H:i:s',
    ];

    public function isActive(): bool
    {
        $now = now();
        $currentTime = $now->format('H:i:s');

        return $this->date->isToday()
            && $currentTime >= $this->start_time->format('H:i:s')
            && $currentTime <= $this->end_time->format('H:i:s');
    }

    public function hasRewardsAvailable(): bool
    {
        return $this->claimed_rewards < $this->total_rewards;
    }
}
