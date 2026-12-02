<?php

use App\Models\Attendee;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        if (! Schema::hasColumn('attendees', 'hierarchy_rank')) {
            Schema::table('attendees', function (Blueprint $table) {
                $table->unsignedSmallInteger('hierarchy_rank')->default(999)->after('jabatan')->index();
            });
        }

        // Backfill data peserta lama dengan chunkById untuk keamanan memori
        DB::table('attendees')->orderBy('id')->chunk(200, function ($rows) {
            foreach ($rows as $row) {
                $rank = Attendee::computeHierarchyRank($row);
                DB::table('attendees')->where('id', $row->id)->update(['hierarchy_rank' => $rank]);
            }
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('attendees', function (Blueprint $table) {
            $table->dropIndex(['hierarchy_rank']);
            $table->dropColumn('hierarchy_rank');
        });
    }
};
