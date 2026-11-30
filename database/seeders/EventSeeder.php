<?php

namespace Database\Seeders;

use App\Models\Category;
use App\Models\Event;
use Carbon\Carbon;
use Illuminate\Database\Seeder;

class EventSeeder extends Seeder
{
    public function run(): void
    {
        $eventCategory = Category::firstOrCreate([
            'name' => 'Evento',
            'type' => 'Evento',
        ]);

        // 1. Eventos Passados (4 eventos para testar o limite de no máximo 3 cards no carrossel da landing page)
        $pastEvents = [
            [
                'name' => 'Noite de Louvor e Adoração',
                'place' => 'Paróquia São Miguel Arcanjo',
                'image' => 'https://images.unsplash.com/photo-1511671782779-c97d3d27a1d4?auto=format&fit=crop&w=1200&q=80',
                'start_date' => Carbon::now()->subMonths(1)->subDays(10),
                'duration_days' => 1,
                'total_vacancies' => 0,
                'minimal_age' => 0,
                'ticket_price' => 0,
            ],
            [
                'name' => 'Festa de São Miguel Arcanjo',
                'place' => 'Salão Paroquial Primavera II',
                'image' => 'https://images.unsplash.com/photo-1519750157634-b6d493a0f77c?auto=format&fit=crop&w=1200&q=80',
                'start_date' => Carbon::now()->subMonths(2)->subDays(5),
                'duration_days' => 3,
                'total_vacancies' => 400,
                'minimal_age' => 0,
                'ticket_price' => 35,
            ],
            [
                'name' => 'Encontro de Famílias na Fé',
                'place' => 'Centro Comunitário São Miguel',
                'image' => 'https://images.unsplash.com/photo-1529156069898-49953e39b3ac?auto=format&fit=crop&w=1200&q=80',
                'start_date' => Carbon::now()->subMonths(4),
                'duration_days' => 2,
                'total_vacancies' => 150,
                'minimal_age' => 0,
                'ticket_price' => 25,
            ],
            [
                'name' => 'Retiro de Pentecostes',
                'place' => 'Sítio Recanto São Miguel',
                'image' => '', // Testar card passado sem imagem
                'start_date' => Carbon::now()->subMonths(6),
                'duration_days' => 2,
                'total_vacancies' => 120,
                'minimal_age' => 14,
                'ticket_price' => 40,
            ],
        ];

        foreach ($pastEvents as $item) {
            $this->createEventActivity($eventCategory, $item);
        }

        // 2. Evento Atual (Em andamento hoje — aparece no carrossel "Eventos Atuais")
        $this->createEventActivity($eventCategory, [
            'name' => 'Cerco de Jericó - Semana de Oração',
            'place' => 'Igreja Matriz São Miguel',
            'image' => 'https://images.unsplash.com/photo-1438232992991-995b7058bbb3?auto=format&fit=crop&w=1200&q=80',
            'start_date' => Carbon::now()->subDay(),
            'duration_days' => 7,
            'total_vacancies' => 0, // Vagas ilimitadas
            'minimal_age' => 0,
            'ticket_price' => 0,
        ]);

        // 3. Eventos Futuros (Abertos para inscrição — pagos e gratuitos, com e sem imagem)
        $futureEvents = [
            [
                'name' => 'Festival Católico de Música',
                'place' => 'Arena Comunitária Primavera',
                'image' => 'https://images.unsplash.com/photo-1470229722913-7c0e2dbbafd3?auto=format&fit=crop&w=1200&q=80',
                'start_date' => Carbon::now()->addDays(20),
                'duration_days' => 2,
                'total_vacancies' => 300,
                'minimal_age' => 12,
                'ticket_price' => 45,
            ],
            [
                'name' => 'Noite da Pizza da Comunidade',
                'place' => 'Salão Paroquial Primavera II',
                'image' => 'https://images.unsplash.com/photo-1513104890138-7c749659a591?auto=format&fit=crop&w=1200&q=80',
                'start_date' => Carbon::now()->addDays(40),
                'duration_days' => 1,
                'total_vacancies' => 200,
                'minimal_age' => 0,
                'ticket_price' => 60,
            ],
            [
                'name' => 'Vigília de Jovens - Sentinela da Manhã',
                'place' => 'Capela São Miguel Arcanjo',
                'image' => '', // Testar card futuro sem imagem
                'start_date' => Carbon::now()->addDays(55),
                'duration_days' => 1,
                'total_vacancies' => 0, // Vagas ilimitadas
                'minimal_age' => 14,
                'ticket_price' => 0,
            ],
        ];

        foreach ($futureEvents as $item) {
            $this->createEventActivity($eventCategory, $item);
        }

        // 4. Evento Desabilitado (Soft Delete — para testar toggle admin)
        [$disabledEvent, $disabledActivity] = $this->createEventActivity($eventCategory, [
            'name' => 'Bazar Beneficente - Adiado',
            'place' => 'Salão Paroquial Primavera II',
            'image' => '',
            'start_date' => Carbon::now()->addDays(75),
            'duration_days' => 1,
            'total_vacancies' => 100,
            'minimal_age' => 0,
            'ticket_price' => 0,
        ]);
        $disabledEvent->delete();
        $disabledActivity->delete();
    }

    /**
     * @param array<string, mixed> $data
     * @return array{0: Event, 1: \App\Models\Activity}
     */
    private function createEventActivity(Category $category, array $data): array
    {
        $ticketPrice = (int) ($data['ticket_price'] ?? 0);
        $isPaid = $ticketPrice > 0;
        $startDate = $data['start_date'];

        $event = Event::create([
            'minimal_age' => (int) ($data['minimal_age'] ?? 0),
            'is_paid_festival' => $isPaid,
            'ticket_price' => $ticketPrice,
            'sale_start_date' => $startDate->copy()->subDays(30),
            'payment_link' => $isPaid ? 'https://pagamentos.comunidadesaomiguel.org/evento' : '',
        ]);

        $activity = $event->activity()->create([
            'name' => $data['name'],
            'image' => $data['image'] ?? '',
            'place' => $data['place'],
            'year' => $startDate->year,
            'start_date' => $startDate,
            'duration_days' => (int) ($data['duration_days'] ?? 1),
            'total_vacancies' => (int) ($data['total_vacancies'] ?? 0),
            'category_id' => $category->id,
        ]);

        return [$event, $activity];
    }
}
