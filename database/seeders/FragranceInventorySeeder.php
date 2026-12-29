<?php

namespace Database\Seeders;

use App\Models\Aroma;
use App\Models\Branch;
use App\Models\FragranceBottle;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * Inventario de fragancias tomado de "EXCEL ADRIAN NUEVO.xlsx" (Hoja4).
 * Cada número es un frasco, en el lugar de su columna: Centro, Pizeta Walmart (antes "Pizeta al súper"), Al súper, Viejos, Nuevos.
 * El Excel no trae los gramos: los frascos se crean con 0 g y se capturan en Inventario de fragancias.
 * Las fragancias que no existían se dan de alta con su clave y nombre (sin la marca).
 *
 * Solo carga la sucursal si todavía no tiene frascos (no duplica).
 */
class FragranceInventorySeeder extends Seeder
{
    private const COLUMNS = ['centro', 'pizeta_super', 'super', 'viejos', 'nuevos'];

    public function run(): void
    {
        $branch = Branch::query()->where('slug', 'matriz')->first()
            ?? Branch::query()->where('is_active', true)->orderBy('id')->first();

        if (! $branch) {
            $this->command?->warn('No hay sucursal para cargar el inventario de fragancias.');

            return;
        }

        if (FragranceBottle::query()->where('branch_id', $branch->id)->exists()) {
            $this->command?->info("La sucursal {$branch->name} ya tiene frascos; no se cargó nada.");

            return;
        }

        /** @var array<int, array{0: string, 1: string, 2: array<int, int>}> $rows */
        $rows = json_decode(file_get_contents(database_path('seeders/data/inventario-fragancias.json')), true);

        DB::transaction(function () use ($rows, $branch) {
            $created = 0;
            $bottles = 0;
            $now = now();

            foreach ($rows as [$code, $fullName, $counts]) {
                $code = strtoupper(trim($code));

                $aroma = Aroma::query()->where('code', $code)->first();

                if (! $aroma) {
                    $aroma = Aroma::create([
                        'code' => $code,
                        'name' => $this->shortName($fullName),
                        'gender' => str_starts_with($code, 'MF') ? 'MF' : $code[0],
                        'is_active' => true,
                    ]);
                    $created++;
                }

                $insert = [];

                foreach (self::COLUMNS as $i => $location) {
                    for ($n = 0; $n < (int) ($counts[$i] ?? 0); $n++) {
                        $insert[] = [
                            'branch_id' => $branch->id,
                            'aroma_id' => $aroma->id,
                            'location' => $location,
                            'grams' => 0,
                            'created_at' => $now,
                            'updated_at' => $now,
                        ];
                    }
                }

                if ($insert) {
                    FragranceBottle::insert($insert);
                    $bottles += count($insert);
                }
            }

            $this->command?->info("Inventario de fragancias en {$branch->name}: {$bottles} frascos, {$created} fragancias nuevas.");
        });
    }

    /** "POISON- CHRISTIAN DIOR" → "POISON"; sin guion se deja igual. */
    private function shortName(string $name): string
    {
        $name = trim(preg_replace('/\s+/', ' ', $name));
        $short = trim(preg_replace('/\s*-\s*[^-]*$/u', '', $name));

        return $short !== '' ? $short : $name;
    }
}
