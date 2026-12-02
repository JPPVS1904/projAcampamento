<?php

namespace Database\Seeders;

use App\Models\Camping;
use App\Models\Category;
use Carbon\Carbon;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

class CampingSeeder extends Seeder
{
    public function run(): void
    {
        // Faixas etárias alinhadas com ActivityController::getAgeRangeByCategory
        $categoriesConfig = [
            [
                'name' => 'Acampamento Mirim',
                'minimal_age' => 10,
                'maximal_age' => 12,
                'planned_man' => 15,
                'planned_woman' => 15,
                'planned_couple' => 0,
                'camper_fee' => 120.00,
                'servant_fee' => 80.00,
                'past_image' => 'https://images.unsplash.com/photo-1504280390367-361c6d9f38f4?auto=format&fit=crop&w=1200&q=80',
                'future_image' => 'https://images.unsplash.com/photo-1523987355523-c7b5b0dd90a7?auto=format&fit=crop&w=1200&q=80',
            ],
            [
                'name' => 'FAC',
                'minimal_age' => 14,
                'maximal_age' => 17,
                'planned_man' => 20,
                'planned_woman' => 20,
                'planned_couple' => 0,
                'camper_fee' => 150.00,
                'servant_fee' => 90.00,
                'past_image' => 'https://images.unsplash.com/photo-1478131143081-80f7f84ca84d?auto=format&fit=crop&w=1200&q=80',
                'future_image' => 'https://images.unsplash.com/photo-1537225228614-56cc3556d7ed?auto=format&fit=crop&w=1200&q=80',
            ],
            [
                'name' => 'Acampamento Juvenil',
                'minimal_age' => 18,
                'maximal_age' => 24,
                'planned_man' => 20,
                'planned_woman' => 20,
                'planned_couple' => 0,
                'camper_fee' => 180.00,
                'servant_fee' => 100.00,
                'past_image' => 'https://images.unsplash.com/photo-1517824806704-9040b037703b?auto=format&fit=crop&w=1200&q=80',
                'future_image' => 'https://images.unsplash.com/photo-1496545672447-f699b503d270?auto=format&fit=crop&w=1200&q=80',
            ],
            [
                'name' => 'Acampamento Sênior',
                'minimal_age' => 25,
                'maximal_age' => 60,
                'planned_man' => 15,
                'planned_woman' => 15,
                'planned_couple' => 10,
                'camper_fee' => 220.00,
                'servant_fee' => 120.00,
                'past_image' => 'https://images.unsplash.com/photo-1510312305653-8ed496efae75?auto=format&fit=crop&w=1200&q=80',
                'future_image' => '', // Testar card sem imagem
            ],
            [
                'name' => 'Acampamento Casais',
                'minimal_age' => 0,
                'maximal_age' => 150,
                'planned_man' => 0,
                'planned_woman' => 0,
                'planned_couple' => 20,
                'camper_fee' => 260.00,
                'servant_fee' => 120.00,
                'past_image' => '', // Testar card passado sem imagem
                'future_image' => 'https://images.unsplash.com/photo-1464822759023-fed622ff2c3b?auto=format&fit=crop&w=1200&q=80',
            ],
        ];

        $categoriesByName = [];

        foreach ($categoriesConfig as $idx => $cfg) {
            $category = Category::firstOrCreate([
                'name' => $cfg['name'],
                'type' => 'Acampamento',
            ]);
            $categoriesByName[$cfg['name']] = $category;

            // 1. Acampamento Futuro (Inscrições Abertas)
            $futureStart = Carbon::now()->addDays(35 + ($idx * 15));
            $this->createCampingActivity(
                category: $category,
                name: $cfg['name'] . ' - Edição ' . $futureStart->year,
                place: 'Sítio Recanto São Miguel',
                image: $cfg['future_image'],
                startDate: $futureStart,
                durationDays: 4,
                minAge: $cfg['minimal_age'],
                maxAge: $cfg['maximal_age'],
                camperFee: $cfg['camper_fee'],
                servantFee: $cfg['servant_fee'],
                plannedMan: $cfg['planned_man'],
                plannedWoman: $cfg['planned_woman'],
                plannedCouple: $cfg['planned_couple'],
                regStart: Carbon::now()->subDays(5),
                regEnd: Carbon::now()->addDays(15),
                raffleDate: Carbon::now()->addDays(18),
                paymentDate: Carbon::now()->addDays(25),
            );

            // 2. Acampamento Passado (5 passados para testar limite de 3 cards no carrossel da landing page)
            $pastStart = Carbon::now()->subMonths(2 + $idx);
            $this->createCampingActivity(
                category: $category,
                name: $cfg['name'] . ' - ' . ($pastStart->year) . ' (Realizado)',
                place: 'Sítio Recanto São Miguel',
                image: $cfg['past_image'],
                startDate: $pastStart,
                durationDays: 4,
                minAge: $cfg['minimal_age'],
                maxAge: $cfg['maximal_age'],
                camperFee: $cfg['camper_fee'],
                servantFee: $cfg['servant_fee'],
                plannedMan: $cfg['planned_man'],
                plannedWoman: $cfg['planned_woman'],
                plannedCouple: $cfg['planned_couple'],
                regStart: $pastStart->copy()->subDays(45),
                regEnd: $pastStart->copy()->subDays(25),
                raffleDate: $pastStart->copy()->subDays(20),
                paymentDate: $pastStart->copy()->subDays(10),
            );
        }

        // 3. Acampamento Atual (Em andamento hoje — aparece no carrossel "Acampamentos Atuais")
        $facCategory = $categoriesByName['FAC'];
        $this->createCampingActivity(
            category: $facCategory,
            name: 'FAC - Acampamento em Andamento',
            place: 'Chácara Monte Sinai',
            image: 'https://images.unsplash.com/photo-1508873696983-2dfd5898f08b?auto=format&fit=crop&w=1200&q=80',
            startDate: Carbon::now()->subDay(),
            durationDays: 4,
            minAge: 14,
            maxAge: 17,
            camperFee: 150.00,
            servantFee: 90.00,
            plannedMan: 15,
            plannedWoman: 15,
            plannedCouple: 0,
            regStart: Carbon::now()->subDays(30),
            regEnd: Carbon::now()->subDays(12),
            raffleDate: Carbon::now()->subDays(10),
            paymentDate: Carbon::now()->subDays(4),
        );

        // 4. Acampamento Futuro PRONTO PARA SORTEIO HOJE (inscrições encerradas ontem e data do sorteio já chegou)
        $juvenilCategory = $categoriesByName['Acampamento Juvenil'];
        $this->createCampingActivity(
            category: $juvenilCategory,
            name: 'Acampamento Juvenil - Pronto para Sorteio',
            place: 'Sítio Recanto São Miguel',
            image: 'https://images.unsplash.com/photo-1526491109672-74740652b963?auto=format&fit=crop&w=1200&q=80',
            startDate: Carbon::now()->addDays(25),
            durationDays: 4,
            minAge: 18,
            maxAge: 24,
            camperFee: 180.00,
            servantFee: 100.00,
            plannedMan: 4,
            plannedWoman: 4,
            plannedCouple: 0,
            regStart: Carbon::now()->subDays(15),
            regEnd: Carbon::now()->subDay(),
            raffleDate: Carbon::now()->subHours(2), // Já pode sortear hoje!
            paymentDate: Carbon::now()->addDays(12),
        );

        // 4b. Acampamento Futuro EM FASE DE CONFIRMAÇÃO PÓS-SORTEIO (sorteio realizado, prazo aberto para foto/formulário/revisão)
        $seniorConfirmationCategory = $categoriesByName['Acampamento Sênior'];
        $this->createCampingActivity(
            category: $seniorConfirmationCategory,
            name: 'Acampamento Sênior - Em Fase de Confirmação',
            place: 'Sítio Recanto São Miguel',
            image: 'https://images.unsplash.com/photo-1510312305653-8ed496efae75?auto=format&fit=crop&w=1200&q=80',
            startDate: Carbon::now()->addDays(20),
            durationDays: 4,
            minAge: 25,
            maxAge: 60,
            camperFee: 220.00,
            servantFee: 120.00,
            plannedMan: 10,
            plannedWoman: 10,
            plannedCouple: 4,
            regStart: Carbon::now()->subDays(20),
            regEnd: Carbon::now()->subDays(6),
            raffleDate: Carbon::now()->subDays(4),
            paymentDate: Carbon::now()->addDays(8),
        );

        // 5. Acampamentos Desabilitados (Soft Delete — 1 passado e 1 futuro, para testar toggle admin)
        $seniorCategory = $categoriesByName['Acampamento Sênior'];
        [$disabledFutureCamping, $disabledFutureActivity] = $this->createCampingActivity(
            category: $seniorCategory,
            name: 'Acampamento Sênior - Edição Cancelada',
            place: 'Chácara Esperança',
            image: 'https://images.unsplash.com/photo-1445308394109-4ec2920981b1?auto=format&fit=crop&w=1200&q=80',
            startDate: Carbon::now()->addMonths(4),
            durationDays: 4,
            minAge: 25,
            maxAge: 60,
            camperFee: 220.00,
            servantFee: 120.00,
            plannedMan: 10,
            plannedWoman: 10,
            plannedCouple: 5,
            regStart: Carbon::now()->addMonths(2),
            regEnd: Carbon::now()->addMonths(3),
            raffleDate: Carbon::now()->addMonths(3)->addDays(2),
            paymentDate: Carbon::now()->addMonths(3)->addDays(10),
        );
        $disabledFutureCamping->delete();
        $disabledFutureActivity->delete();

        $mirimCategory = $categoriesByName['Acampamento Mirim'];
        [$disabledPastCamping, $disabledPastActivity] = $this->createCampingActivity(
            category: $mirimCategory,
            name: 'Acampamento Mirim - Arquivado',
            place: 'Sítio Recanto São Miguel',
            image: '',
            startDate: Carbon::now()->subYear(),
            durationDays: 3,
            minAge: 10,
            maxAge: 12,
            camperFee: 110.00,
            servantFee: 70.00,
            plannedMan: 12,
            plannedWoman: 12,
            plannedCouple: 0,
            regStart: Carbon::now()->subYear()->subDays(30),
            regEnd: Carbon::now()->subYear()->subDays(15),
            raffleDate: Carbon::now()->subYear()->subDays(12),
            paymentDate: Carbon::now()->subYear()->subDays(5),
        );
        $disabledPastCamping->delete();
        $disabledPastActivity->delete();
    }

    /**
     * @return array{0: Camping, 1: \App\Models\Activity}
     */
    private function createCampingActivity(
        Category $category,
        string $name,
        string $place,
        string $image,
        Carbon $startDate,
        int $durationDays,
        int $minAge,
        int $maxAge,
        float $camperFee,
        float $servantFee,
        int $plannedMan,
        int $plannedWoman,
        int $plannedCouple,
        Carbon $regStart,
        Carbon $regEnd,
        Carbon $raffleDate,
        Carbon $paymentDate,
    ): array {
        $totalVacancies = $plannedMan + $plannedWoman + ($plannedCouple * 2);
        $slug = Str::slug($name);
        $generalRegStart = $raffleDate->copy();
        $generalRegEnd = $paymentDate->copy();

        $camping = Camping::create([
            'notice' => "https://comunidadesaomiguel.org/editais/{$slug}",
            'term' => "https://comunidadesaomiguel.org/termos/{$slug}",
            'image' => $image,
            'minimal_age' => $minAge,
            'maximal_age' => $maxAge,
            'camper_fee' => $camperFee,
            'servant_fee' => $servantFee,
            'planned_man_vacancies' => $plannedMan,
            'planned_woman_vacancies' => $plannedWoman,
            'planned_couple_vacancies' => $plannedCouple,
            'raffle_man_vacancies' => $plannedMan,
            'raffle_woman_vacancies' => $plannedWoman,
            'raffle_couple_vacancies' => $plannedCouple,
            'raffle_total_vacancies' => $totalVacancies,
            'raffle_camper_subscription_start_date' => $regStart,
            'raffle_camper_subscription_end_date' => $regEnd,
            'raffle_camper_date' => $raffleDate,
            'raffle_servant_subscription_start_date' => $regStart,
            'raffle_servant_subscription_end_date' => $regEnd,
            'raffle_servant_date' => $raffleDate,
            'camper_registration_start_date' => $generalRegStart,
            'camper_registration_end_date' => $generalRegEnd,
            'camper_payment_link' => 'https://pagamentos.comunidadesaomiguel.org/campista',
            'camper_payment_date' => $paymentDate,
            'servant_registration_start_date' => $generalRegStart,
            'servant_registration_end_date' => $generalRegEnd,
            'servant_payment_link' => 'https://pagamentos.comunidadesaomiguel.org/servo',
            'servant_payment_date' => $paymentDate,
        ]);

        $activity = $camping->activity()->create([
            'name' => $name,
            'image' => $image,
            'place' => $place,
            'year' => $startDate->year,
            'start_date' => $startDate,
            'duration_days' => $durationDays,
            'total_vacancies' => $totalVacancies,
            'category_id' => $category->id,
        ]);

        return [$camping, $activity];
    }
}
