<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('weeks', function (Blueprint $table) {
            $table->string('category', 20)->nullable()->after('track_id');
        });

        Schema::table('proposals', function (Blueprint $table) {
            $table->string('category', 20)->nullable()->after('track_id');
        });

        Schema::table('server_default_configs', function (Blueprint $table) {
            $table->string('category', 20)->nullable()->after('track_id');
        });
    }

    public function down(): void
    {
        Schema::table('server_default_configs', function (Blueprint $table) {
            $table->dropColumn('category');
        });

        Schema::table('proposals', function (Blueprint $table) {
            $table->dropColumn('category');
        });

        Schema::table('weeks', function (Blueprint $table) {
            $table->dropColumn('category');
        });
    }
};
