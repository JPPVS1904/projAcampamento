<?php

namespace Database\Seeders;

use App\Models\Category;
use App\Models\Sector;
use Illuminate\Database\Seeder;

class SectorSeeder extends Seeder
{
    public function run(): void
    {
        $sectorsConfig = [
            ['name' => 'Cozinha', 'place' => 'Interno', 'base' => 12, 'raffle' => 4],
            ['name' => 'Liturgia e Intercessão', 'place' => 'Interno', 'base' => 8, 'raffle' => 3],
            ['name' => 'Música', 'place' => 'Interno', 'base' => 6, 'raffle' => 3],
            ['name' => 'Animação', 'place' => 'Interno', 'base' => 8, 'raffle' => 4],
            ['name' => 'Secretaria', 'place' => 'Interno', 'base' => 4, 'raffle' => 2],
            ['name' => 'Segurança', 'place' => 'Externo', 'base' => 6, 'raffle' => 3],
            ['name' => 'Acolhida', 'place' => 'Externo', 'base' => 6, 'raffle' => 3],
            ['name' => 'Manutenção e Limpeza', 'place' => 'Externo', 'base' => 8, 'raffle' => 4],
        ];

        $createdSectors = [];
        foreach ($sectorsConfig as $cfg) {
            $sector = Sector::create([
                'name' => $cfg['name'],
                'place' => $cfg['place'],
            ]);
            $createdSectors[] = ['model' => $sector, 'base' => $cfg['base'], 'raffle' => $cfg['raffle']];
        }

        // Vincula setores apenas às categorias do tipo Acampamento (categories_sectors)
        $campingCategories = Category::where('type', 'Acampamento')->get();
        foreach ($campingCategories as $category) {
            foreach ($createdSectors as $entry) {
                $category->sectors()->attach($entry['model']->id, [
                    'base_vacancies' => $entry['base'],
                    'raffle_vacancies' => $entry['raffle'],
                ]);
            }
        }
    }
}
