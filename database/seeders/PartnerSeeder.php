<?php

namespace Database\Seeders;

use App\Models\Partner;
use App\Models\PartnerTranslation;
use Illuminate\Database\Seeder;

/**
 * Seeder for partners and their translations.
 *
 * Run this seeder only:
 * php artisan db:seed --class=PartnerSeeder
 */
class PartnerSeeder extends Seeder
{
    public function run(): void
    {
        $partnersEn = $this->parseCsv(database_path('data/partners_en.csv'));
        $partnersDe = $this->parseCsv(database_path('data/partners_de.csv'));

        $deByCode = collect($partnersDe)->keyBy('code');

        foreach ($partnersEn as $partnerData) {
            $partner = Partner::create([
                'code' => $partnerData['code'],
                'url' => $partnerData['url'],
            ]);

            PartnerTranslation::create([
                'partner_id' => $partner->id,
                'locale' => 'en',
                'name' => $partnerData['name'],
            ]);

            if (isset($deByCode[$partnerData['code']])) {
                PartnerTranslation::create([
                    'partner_id' => $partner->id,
                    'locale' => 'de',
                    'name' => $deByCode[$partnerData['code']]['name'],
                ]);
            }
        }
    }

    private function parseCsv(string $path): array
    {
        $data = [];
        if (($handle = fopen($path, 'r')) !== false) {
            $headers = fgetcsv($handle);
            $headers = array_map('trim', $headers);

            while (($row = fgetcsv($handle)) !== false) {
                $data[] = array_combine($headers, array_map('trim', $row));
            }
            fclose($handle);
        }
        return $data;
    }
}
