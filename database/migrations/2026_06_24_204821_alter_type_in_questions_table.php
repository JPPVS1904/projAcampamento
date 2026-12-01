<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up()
    {
        if (DB::getDriverName() === 'sqlite') {
            Schema::table('questions', function (Blueprint $table) {
                $table->string('type', 50)->change();
            });
            return;
        }

        // Change enum to string. Since altering ENUM can be tricky in some MySQL versions with Doctrine,
        // we use a raw statement.
        DB::statement("ALTER TABLE questions MODIFY COLUMN type VARCHAR(50)");
    }

    public function down()
    {
        if (DB::getDriverName() === 'sqlite') {
            Schema::table('questions', function (Blueprint $table) {
                $table->string('type', 50)->change();
            });
            return;
        }

        DB::statement("ALTER TABLE questions MODIFY COLUMN type ENUM('Aberta', 'Fechada')");
    }
};
