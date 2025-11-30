<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class PartnerTranslation extends Model
{
    protected $fillable = ['partner_id', 'locale', 'name'];

    public function partner()
    {
        return $this->belongsTo(Partner::class);
    }
}
