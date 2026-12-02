<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('activities', function (Blueprint $table) {
            $table->text('image')->nullable()->change();
        });

        Schema::table('campings', function (Blueprint $table) {
            $table->string('notice', 255)->nullable()->change();
            $table->string('term', 255)->nullable()->change();
            $table->text('image')->nullable()->change();
            $table->string('camper_payment_link', 255)->nullable()->change();
            $table->dateTime('camper_payment_date')->nullable()->change();
            $table->string('servant_payment_link', 255)->nullable()->change();
            $table->dateTime('servant_payment_date')->nullable()->change();
        });

        Schema::table('events', function (Blueprint $table) {
            $table->string('payment_link', 255)->nullable()->change();
        });
    }

    public function down(): void
    {
        Schema::table('activities', function (Blueprint $table) {
            $table->text('image')->nullable(false)->change();
        });

        Schema::table('campings', function (Blueprint $table) {
            $table->string('notice', 255)->nullable(false)->change();
            $table->string('term', 255)->nullable(false)->change();
            $table->text('image')->nullable(false)->change();
            $table->string('camper_payment_link', 255)->nullable(false)->change();
            $table->dateTime('camper_payment_date')->nullable(false)->change();
            $table->string('servant_payment_link', 255)->nullable(false)->change();
            $table->dateTime('servant_payment_date')->nullable(false)->change();
        });

        Schema::table('events', function (Blueprint $table) {
            $table->string('payment_link', 255)->nullable(false)->change();
        });
    }
};
