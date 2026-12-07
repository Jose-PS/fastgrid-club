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
        Schema::table('tracks', function (Blueprint $table) {
            $table->string('game', 16)->default('evo');
            $table->boolean('is_dlc')->default(false);
            $table->string('mode', 16)->nullable()->change();
            $table->dropUnique(['mode', 'token']);
            $table->unique(['game', 'mode', 'token'])->nullsNotDistinct();
        });
    }

    public function down(): void
    {
        DB::table('tracks')->where('game', '!=', 'evo')->delete();

        Schema::table('tracks', function (Blueprint $table) {
            $table->dropUnique(['game', 'mode', 'token']);
            $table->unique(['mode', 'token']);
            $table->string('mode', 16)->nullable(false)->change();
            $table->dropColumn(['game', 'is_dlc']);
        });
    }
};
