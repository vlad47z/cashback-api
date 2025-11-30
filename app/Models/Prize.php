<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Prize extends Model
{
    use HasFactory;
    protected $fillable = ['partner_id', 'name', 'description', 'code', 'is_claimed'];

    protected $casts = [
        'is_claimed' => 'boolean',
    ];

    public function partner()
    {
        return $this->belongsTo(Partner::class);
    }

    public function reward()
    {
        return $this->hasOne(Reward::class);
    }
}
