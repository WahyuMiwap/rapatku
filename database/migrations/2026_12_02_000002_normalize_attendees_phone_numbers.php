<?php

use App\Models\Attendee;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

return new class extends Migration
{
    /**
     * Normalisasi seluruh no_telp peserta lama ke bentuk kanonis 628xxx.
     * Jika ditemukan duplikat dalam satu event, baris dilewati tanpa dihapus dan dicatat ke log.
     */
    public function up(): void
    {
        $updatedCount = 0;
        $skippedDuplicateCount = 0;

        DB::table('attendees')
            ->orderBy('id')
            ->chunkById(200, function ($rows) use (&$updatedCount, &$skippedDuplicateCount) {
                foreach ($rows as $row) {
                    $normalized = Attendee::normalizePhone((string) $row->no_telp);

                    if ($normalized === '' || $normalized === $row->no_telp) {
                        continue;
                    }

                    $existsDuplicate = DB::table('attendees')
                        ->where('event_id', $row->event_id)
                        ->where('no_telp', $normalized)
                        ->where('id', '!=', $row->id)
                        ->exists();

                    if ($existsDuplicate) {
                        $skippedDuplicateCount++;
                        Log::warning('Normalisasi no_telp dilewati karena duplikat dalam satu event.', [
                            'attendee_id' => $row->id,
                            'event_id' => $row->event_id,
                            'old_no_telp' => $row->no_telp,
                            'normalized_no_telp' => $normalized,
                        ]);
                        continue;
                    }

                    try {
                        DB::table('attendees')
                            ->where('id', $row->id)
                            ->update(['no_telp' => $normalized]);
                        $updatedCount++;
                    } catch (QueryException $e) {
                        if ((string) $e->getCode() === '23000') {
                            $skippedDuplicateCount++;
                            Log::warning('Normalisasi no_telp dilewati karena constraint duplikat.', [
                                'attendee_id' => $row->id,
                                'event_id' => $row->event_id,
                                'old_no_telp' => $row->no_telp,
                                'normalized_no_telp' => $normalized,
                            ]);
                            continue;
                        }
                        throw $e;
                    }
                }
            });

        Log::info("Migrasi normalisasi no_telp selesai: {$updatedCount} baris diperbarui, {$skippedDuplicateCount} baris dilewati karena duplikat.");
    }

    public function down(): void
    {
        // Normalisasi format tidak di-revert karena bentuk kanonis kompatibel penuh.
    }
};

