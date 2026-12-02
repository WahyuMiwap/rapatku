<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('events', function (Blueprint $table) {
            $table->timestamp('auto_close_at')->nullable()->after('is_active')->index();
        });

        // Backfill auto_close_at = created_at + 24 jam untuk event aktif yang sudah ada
        DB::table('events')
            ->where('is_active', true)
            ->orderBy('id')
            ->chunkById(200, function ($rows) {
                foreach ($rows as $row) {
                    $base = $row->created_at ? Carbon::parse($row->created_at) : now();
                    DB::table('events')
                        ->where('id', $row->id)
                        ->update(['auto_close_at' => $base->copy()->addHours(24)]);
                }
            });
    }

    public function down(): void
    {
        Schema::table('events', function (Blueprint $table) {
            $table->dropIndex(['auto_close_at']);
            $table->dropColumn('auto_close_at');
        });
    }
};

