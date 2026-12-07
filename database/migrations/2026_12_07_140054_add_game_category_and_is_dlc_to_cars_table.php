<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('cars', function (Blueprint $table) {
            $table->string('game', 16)->default('evo');
            $table->string('category', 16)->nullable();
            $table->boolean('is_dlc')->default(false);
            $table->dropUnique(['internal_name']);
            $table->unique(['game', 'internal_name']);
        });
    }

    public function down(): void
    {
        DB::table('cars')->where('game', '!=', 'evo')->delete();

        Schema::table('cars', function (Blueprint $table) {
            $table->dropUnique(['game', 'internal_name']);
            $table->unique(['internal_name']);
            $table->dropColumn(['game', 'category', 'is_dlc']);
        });
    }
};
