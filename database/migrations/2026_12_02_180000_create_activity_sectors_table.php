<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('activity_sectors', function (Blueprint $table) {
            $table->id();
            $table->foreignId('activity_id')->constrained('activities')->cascadeOnDelete();
            $table->foreignId('sector_id')->constrained('sectors')->cascadeOnDelete();
            $table->integer('base_vacancies')->default(0);
            $table->integer('raffle_vacancies')->default(0);
            $table->timestamps();

            $table->unique(['activity_id', 'sector_id']);
        });

        // Preenche automaticamente vagas por atividade para acampamentos já existentes no banco
        if (Schema::hasTable('activities') && Schema::hasTable('categories_sectors')) {
            $now = now();
            $rows = DB::table('activities')
                ->join('categories_sectors', 'activities.category_id', '=', 'categories_sectors.category_id')
                ->where('activities.activitable_type', 'App\\Models\\Camping')
                ->select(
                    'activities.id as activity_id',
                    'categories_sectors.sector_id',
                    'categories_sectors.base_vacancies',
                    'categories_sectors.raffle_vacancies'
                )
                ->get();

            foreach ($rows as $row) {
                DB::table('activity_sectors')->insertOrIgnore([
                    'activity_id' => $row->activity_id,
                    'sector_id' => $row->sector_id,
                    'base_vacancies' => (int) $row->base_vacancies,
                    'raffle_vacancies' => (int) $row->raffle_vacancies,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            }
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('activity_sectors');
    }
};
