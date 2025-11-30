<?php

namespace Database\Seeders;

use App\Models\Partner;
use App\Models\Prize;
use Illuminate\Database\Seeder;

/**
 * Seeder for prizes from CSV data.
 *
 * Run this seeder only:
 * php artisan db:seed --class=PrizeSeeder
 */
class PrizeSeeder extends Seeder
{
    public function run(): void
    {
        $prizes = $this->parseCsv(database_path('data/prizes_en.csv'));
        $partnersByCode = Partner::all()->keyBy('code');

        foreach ($prizes as $prizeData) {
            $partner = $partnersByCode[$prizeData['partner_code']] ?? null;

            if ($partner) {
                Prize::create([
                    'partner_id' => $partner->id,
                    'name' => $prizeData['name'],
                    'description' => $prizeData['description'],
                    'code' => $prizeData['code'] . '-' . $prizeData['id'],
                    'is_claimed' => false,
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
