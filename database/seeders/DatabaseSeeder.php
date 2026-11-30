<?php

namespace Database\Seeders;

use App\Models\MaritalStatus;
use App\Models\SelectionMethod;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    public function run(): void
    {
        $now = now();

        // IDs fixos respeitando as regras do sistema (ID 2 = Casado usado em RaffleController)
        MaritalStatus::insert([
            ['title' => 'Solteiro', 'created_at' => $now, 'updated_at' => $now],
            ['title' => 'Casado', 'created_at' => $now, 'updated_at' => $now],
            ['title' => 'Namorando', 'created_at' => $now, 'updated_at' => $now],
            ['title' => 'União estável', 'created_at' => $now, 'updated_at' => $now],
            ['title' => 'Viúvo', 'created_at' => $now, 'updated_at' => $now],
            ['title' => 'Divorciado', 'created_at' => $now, 'updated_at' => $now],
        ]);

        // ID 1 = Sorteio (referenciado em RaffleController e SubscriptionController)
        SelectionMethod::insert([
            [
                'method' => 'Sorteio',
                'description' => 'Selecionado por meio de sorteio',
                'type' => 'Acampamento',
                'created_at' => $now,
                'updated_at' => $now,
            ],
            [
                'method' => 'Indicação',
                'description' => 'Indicado por um conselheiro',
                'type' => 'Acampamento',
                'created_at' => $now,
                'updated_at' => $now,
            ],
            [
                'method' => 'Sorteio de Remanescentes',
                'description' => 'Selecionado por meio de sorteio de vagas remanescentes',
                'type' => 'Acampamento',
                'created_at' => $now,
                'updated_at' => $now,
            ],
            [
                'method' => 'Inscrição Direta',
                'description' => 'Participação confirmada por inscrição direta em evento',
                'type' => 'Evento',
                'created_at' => $now,
                'updated_at' => $now,
            ],
        ]);

        $this->call([
            UserSeeder::class,
            CampingSeeder::class,
            EventSeeder::class,
            SectorSeeder::class,
            QuestionSeeder::class,
            SubscriptionSeeder::class,
            ProductSeeder::class,
        ]);
    }
}
