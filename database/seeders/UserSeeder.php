<?php

namespace Database\Seeders;

use App\Models\Address;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class UserSeeder extends Seeder
{
    public function run(): void
    {
        $password = Hash::make('password');

        // Contas fixas por perfil e faixa etária (ActivityController: Mirim 10-12, FAC 14-17, Juvenil 18-24, Sênior 25-60, Casais sem limite)
        $fixedUsers = [
            [
                'cpf' => '00000000001',
                'name' => 'Administrador Principal',
                'birthday' => Carbon::now()->subYears(35)->format('Y-m-d'),
                'sex' => 'M',
                'phone' => '66999000001',
                'email' => 'admin@teste.com',
                'is_counselor' => false,
                'is_admin' => true,
                'theme' => 'light',
                'marital_status_id' => 2, // Casado
            ],
            [
                'cpf' => '00000000002',
                'name' => 'Conselheira Ana Paula',
                'birthday' => Carbon::now()->subYears(32)->format('Y-m-d'),
                'sex' => 'F',
                'phone' => '66999000002',
                'email' => 'conselheiro@teste.com',
                'is_counselor' => true,
                'is_admin' => false,
                'theme' => 'dark',
                'marital_status_id' => 1, // Solteiro
            ],
            [
                'cpf' => '11111111111',
                'name' => 'Lucas Mirim',
                'birthday' => Carbon::now()->subYears(11)->format('Y-m-d'),
                'sex' => 'M',
                'phone' => '66999000011',
                'email' => 'mirim@teste.com',
                'is_counselor' => false,
                'is_admin' => false,
                'theme' => 'light',
                'marital_status_id' => 1,
            ],
            [
                'cpf' => '22222222222',
                'name' => 'Mariana FAC',
                'birthday' => Carbon::now()->subYears(16)->format('Y-m-d'),
                'sex' => 'F',
                'phone' => '66999000022',
                'email' => 'fac@teste.com',
                'is_counselor' => false,
                'is_admin' => false,
                'theme' => 'light',
                'marital_status_id' => 1,
            ],
            [
                'cpf' => '33333333333',
                'name' => 'Gabriel Juvenil',
                'birthday' => Carbon::now()->subYears(20)->format('Y-m-d'),
                'sex' => 'M',
                'phone' => '66999000033',
                'email' => 'juvenil@teste.com',
                'is_counselor' => false,
                'is_admin' => false,
                'theme' => 'dark',
                'marital_status_id' => 1,
            ],
            [
                'cpf' => '44444444444',
                'name' => 'Patrícia Sênior',
                'birthday' => Carbon::now()->subYears(34)->format('Y-m-d'),
                'sex' => 'F',
                'phone' => '66999000044',
                'email' => 'senior@teste.com',
                'is_counselor' => false,
                'is_admin' => false,
                'theme' => 'light',
                'marital_status_id' => 1,
            ],
            [
                'cpf' => '55555555555',
                'name' => 'Carlos Casais',
                'birthday' => Carbon::now()->subYears(40)->format('Y-m-d'),
                'sex' => 'M',
                'phone' => '66999000055',
                'email' => 'casais@teste.com',
                'is_counselor' => false,
                'is_admin' => false,
                'theme' => 'dark',
                'marital_status_id' => 2, // Casado
            ],
            [
                'cpf' => '55555555556',
                'name' => 'Juliana Casais',
                'birthday' => Carbon::now()->subYears(38)->format('Y-m-d'),
                'sex' => 'F',
                'phone' => '66999000056',
                'email' => 'conjuge_casais@teste.com',
                'is_counselor' => false,
                'is_admin' => false,
                'theme' => 'light',
                'marital_status_id' => 2, // Casado
            ],
            // Segundo casal fixo para testar convite de casal pendente
            [
                'cpf' => '66666666665',
                'name' => 'Ricardo Ferreira',
                'birthday' => Carbon::now()->subYears(36)->format('Y-m-d'),
                'sex' => 'M',
                'phone' => '66999000065',
                'email' => 'ricardo.casal@teste.com',
                'is_counselor' => false,
                'is_admin' => false,
                'theme' => 'light',
                'marital_status_id' => 2,
            ],
            [
                'cpf' => '66666666666',
                'name' => 'Fernanda Ferreira',
                'birthday' => Carbon::now()->subYears(33)->format('Y-m-d'),
                'sex' => 'F',
                'phone' => '66999000066',
                'email' => 'fernanda.casal@teste.com',
                'is_counselor' => false,
                'is_admin' => false,
                'theme' => 'light',
                'marital_status_id' => 2,
            ],
        ];

        $createdUsers = collect();

        foreach ($fixedUsers as $data) {
            $user = User::create(array_merge($data, [
                'photo' => '',
                'password' => $password,
            ]));
            $createdUsers->push($user);
        }

        // Usuários sintéticos distribuídos por faixa etária coerente com todas as categorias
        $ageGroups = [
            // Mirim: 10-12 anos (8 usuários)
            ['count' => 8, 'minAge' => 10, 'maxAge' => 12, 'marital' => [1]],
            // FAC: 14-17 anos (10 usuários)
            ['count' => 10, 'minAge' => 14, 'maxAge' => 17, 'marital' => [1, 3]],
            // Juvenil: 18-24 anos (16 usuários — massa rica para testar sorteio)
            ['count' => 16, 'minAge' => 18, 'maxAge' => 24, 'marital' => [1, 3]],
            // Sênior solteiros/outros: 25-58 anos (10 usuários)
            ['count' => 10, 'minAge' => 25, 'maxAge' => 58, 'marital' => [1, 3, 5, 6]],
            // Casados: 26-55 anos (6 usuários — 3M + 3F)
            ['count' => 6, 'minAge' => 26, 'maxAge' => 55, 'marital' => [2]],
        ];

        foreach ($ageGroups as $group) {
            for ($i = 0; $i < $group['count']; $i++) {
                $age = rand($group['minAge'], $group['maxAge']);
                $sex = $i % 2 === 0 ? 'M' : 'F';
                $maritalId = $group['marital'][array_rand($group['marital'])];

                $user = User::factory()->create([
                    'birthday' => Carbon::now()->subYears($age)->subDays(rand(1, 300))->format('Y-m-d'),
                    'sex' => $sex,
                    'marital_status_id' => $maritalId,
                    'is_admin' => false,
                    'is_counselor' => false,
                ]);
                $createdUsers->push($user);
            }
        }

        // Cria endereços realistas para todos os usuários (tabela addresses)
        $streets = [
            'Av. Mato Grosso',
            'Av. Porto Alegre',
            'Rua Piracicaba',
            'Rua Londrina',
            'Av. Cuiabá',
            'Rua Blumenau',
            'Rua Curitiba',
            'Av. Dom Aquino',
        ];
        $neighborhoods = [
            'Primavera II',
            'Centro',
            'Jardim Riva',
            'Parque Eldorado',
            'Jardim das Américas',
            'Castelândia',
            'Buritis',
        ];

        foreach ($createdUsers as $idx => $user) {
            Address::create([
                'street' => $streets[$idx % count($streets)],
                'number' => (string) (100 + ($idx * 17) % 900),
                'neighborhood' => $neighborhoods[$idx % count($neighborhoods)],
                'city' => 'Primavera do Leste',
                'cep' => '78850000',
                'user_id' => $user->id,
            ]);
        }
    }
}
