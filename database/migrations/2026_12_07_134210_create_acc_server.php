<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::table('servers')->insertOrIgnore([
            'slug' => 'acc',
            'name' => 'FastGrid ACC',
            'game' => 'acc',
            'driver' => 'acc_agent',
            'base_url' => 'http://acc-server:8090',
            'credentials_ref' => 'acc',
            'ingame_prefix' => 'FastGrid',
            'max_players' => 30,
            'planning_paused' => true,
            'is_active' => false,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public function down(): void
    {
        DB::table('servers')->where('slug', 'acc')->delete();
    }
};
