<?php

namespace Database\Factories;

use App\Models\Partner;
use App\Models\PartnerTranslation;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Partner>
 */
class PartnerFactory extends Factory
{
    protected $model = Partner::class;

    public function definition(): array
    {
        return [
            'code' => fake()->unique()->lexify('PARTNER-????'),
            'url' => fake()->url(),
        ];
    }

    public function configure(): static
    {
        return $this->afterCreating(function (Partner $partner) {
            PartnerTranslation::create([
                'partner_id' => $partner->id,
                'locale' => 'en',
                'name' => fake()->company(),
            ]);
        });
    }

    public function withName(string $name): static
    {
        return $this->afterCreating(function (Partner $partner) use ($name) {
            $partner->translations()->delete();
            PartnerTranslation::create([
                'partner_id' => $partner->id,
                'locale' => 'en',
                'name' => $name,
            ]);
        });
    }
}
