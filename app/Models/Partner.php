<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Partner extends Model
{
    use HasFactory;
    protected $fillable = ['code', 'url'];

    public function translations()
    {
        return $this->hasMany(PartnerTranslation::class);
    }

    public function prizes()
    {
        return $this->hasMany(Prize::class);
    }

    public function getNameAttribute()
    {
        $locale = app()->getLocale();
        $translation = $this->translations->where('locale', $locale)->first();

        if (!$translation) {
            $translation = $this->translations->where('locale', 'en')->first();
        }

        return $translation ? $translation->name : null;
    }
}
