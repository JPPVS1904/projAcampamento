<?php

namespace App\Console\Commands;

use App\Services\CoupleCancellationService;
use Illuminate\Console\Command;

class ResolveExpiredCoupleCancellations extends Command
{
    protected $signature = 'subscriptions:resolve-couple-cancellations';

    protected $description = 'Converte automaticamente inscrições de casal sem resposta após a data fim da inscrição para a categoria do respectivo gênero.';

    public function handle(CoupleCancellationService $service): int
    {
        $resolved = $service->resolveExpiredConfirmations();
        $this->info("Inscrições atualizadas automaticamente: {$resolved}");

        return self::SUCCESS;
    }
}
