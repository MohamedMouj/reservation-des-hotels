<?php

namespace Database\Seeders;

use App\Models\Hotel;
use App\Models\Ville;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class VilleSeeder extends Seeder
{
    public function run(): void
    {
        $villes = [
            ['nom' => 'Agadir', 'slug' => 'agadir', 'monument_celebre' => 'Kasbah d’Agadir Oufella', 'image_path' => 'images/cities/agadir.jpg'],
            ['nom' => 'Casablanca', 'slug' => 'casablanca', 'monument_celebre' => 'Mosquée Hassan II', 'image_path' => 'images/cities/casablanca.jpg'],
            ['nom' => 'Chefchaouen', 'slug' => 'chefchaouen', 'monument_celebre' => 'Médina bleue de Chefchaouen', 'image_path' => 'images/cities/chefchaouen.jpg'],
            ['nom' => 'Dakhla', 'slug' => 'dakhla', 'monument_celebre' => 'Lagune de Dakhla', 'image_path' => 'images/cities/dakhla.jpg'],
            ['nom' => 'El Jadida', 'slug' => 'el-jadida', 'monument_celebre' => 'Citerne portugaise d’El Jadida', 'image_path' => 'images/cities/el-jadida.jpg'],
            ['nom' => 'Essaouira', 'slug' => 'essaouira', 'monument_celebre' => 'Skala de la Ville d’Essaouira', 'image_path' => 'images/cities/essaouira.jpg'],
            ['nom' => 'Fès', 'slug' => 'fes', 'monument_celebre' => 'Médina de Fès el-Bali', 'image_path' => 'images/cities/fes.jpg'],
            ['nom' => 'Ifrane', 'slug' => 'ifrane', 'monument_celebre' => 'Pierre du Lion d’Ifrane', 'image_path' => 'images/cities/ifrane.jpg'],
            ['nom' => 'Marrakech', 'slug' => 'marrakech', 'monument_celebre' => 'Place Jemaa el-Fnaa à Marrakech', 'image_path' => 'images/cities/marrakech.jpg'],
            ['nom' => 'Meknès', 'slug' => 'meknes', 'monument_celebre' => 'Bab Mansour à Meknès', 'image_path' => 'images/cities/meknes.jpg'],
            ['nom' => 'Ouarzazate', 'slug' => 'ouarzazate', 'monument_celebre' => 'Kasbah de Taourirt à Ouarzazate', 'image_path' => 'images/cities/ouarzazate.jpg'],
            ['nom' => 'Rabat', 'slug' => 'rabat', 'monument_celebre' => 'Kasbah des Oudayas à Rabat', 'image_path' => 'images/cities/rabat.jpg'],
            ['nom' => 'Tanger', 'slug' => 'tanger', 'monument_celebre' => 'Kasbah de Tanger', 'image_path' => 'images/cities/tanger.jpg'],
            ['nom' => 'Taroudant', 'slug' => 'taroudant', 'monument_celebre' => 'Remparts historiques de Taroudant', 'image_path' => 'images/cities/taroudant.jpg'],
            ['nom' => 'Tétouan', 'slug' => 'tetouan', 'monument_celebre' => 'Médina de Tétouan', 'image_path' => 'images/cities/tetouan.jpg'],
        ];

        foreach ($villes as $ville) {
            Ville::firstOrCreate(
                ['slug' => $ville['slug']],
                $ville
            );
        }

        $villeIdsByName = Ville::query()
            ->get(['id', 'nom'])
            ->mapWithKeys(fn (Ville $ville) => [
                mb_strtolower(trim($ville->nom), 'UTF-8') => $ville->id,
            ])
            ->all();
        $villeIdsByName['casa'] = $villeIdsByName['casablanca'];

        DB::table('hotels')
            ->select(['id', 'ville', 'ville_id'])
            ->orderBy('id')
            ->chunkById(100, function ($hotels) use ($villeIdsByName): void {
                foreach ($hotels as $hotel) {
                    if ($hotel->ville_id !== null) {
                        continue;
                    }

                    $nomVille = mb_strtolower(trim((string) $hotel->ville), 'UTF-8');
                    $villeId = $villeIdsByName[$nomVille] ?? null;

                    if ($villeId === null) {
                        Log::warning('Unmapped hotel city left unchanged during city seeding.', [
                            'hotel_id' => $hotel->id,
                            'ville' => $hotel->ville,
                        ]);
                        continue;
                    }

                    DB::table('hotels')
                        ->where('id', $hotel->id)
                        ->whereNull('ville_id')
                        ->update(['ville_id' => $villeId]);
                }
            });
    }
}
