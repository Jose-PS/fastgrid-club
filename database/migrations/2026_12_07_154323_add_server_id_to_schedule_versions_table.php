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
        Schema::table('schedule_versions', function (Blueprint $table) {
            $table->foreignId('server_id')->nullable()->after('id')->constrained()->cascadeOnDelete();
        });

        $mainId = DB::table('servers')->where('slug', 'main')->value('id');

        if ($mainId !== null) {
            DB::table('schedule_versions')->whereNull('server_id')->update(['server_id' => $mainId]);
        }

        // Without a 'main' server (fresh database) the seeded default schedule has no owner.
        DB::table('schedule_versions')->whereNull('server_id')->delete();

        Schema::table('schedule_versions', function (Blueprint $table) {
            $table->foreignId('server_id')->nullable(false)->change();
            $table->index(['server_id', 'effective_from']);
        });
    }

    public function down(): void
    {
        Schema::table('schedule_versions', function (Blueprint $table) {
            $table->dropIndex(['server_id', 'effective_from']);
            $table->dropConstrainedForeignId('server_id');
        });
    }
};
