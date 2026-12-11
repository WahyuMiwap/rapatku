<?php

namespace App\Services;

use App\Models\ActivityLog;
use App\Models\AnnualArchive;
use App\Models\Event;
use App\Models\User;
use App\Support\LocalTime;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;
use ZipArchive;

final class AnnualArchiveService
{
    public const GRACE_DAYS = 30;

    public function __construct(private readonly ArchivePdfService $pdf) {}

    /**
     * Sinkronkan notifikasi arsip untuk rapat dari tahun-tahun sebelumnya
     * yang belum masuk masa tenggang penghapusan.
     *
     * @return Collection<int, AnnualArchive>
     */
    public function notifications(): Collection
    {
        $this->syncReadyArchives();

        return AnnualArchive::query()
            ->whereIn('status', [
                AnnualArchive::STATUS_READY,
                AnnualArchive::STATUS_DOWNLOADED,
                AnnualArchive::STATUS_CONFIRMED,
            ])
            ->orderBy('year')
            ->orderBy('id')
            ->get();
    }

    /** @return Collection<int, AnnualArchive> */
    public function allArchives(): Collection
    {
        $this->syncReadyArchives();

        return AnnualArchive::query()
            ->with(['downloadedBy', 'confirmedBy'])
            ->orderByDesc('year')
            ->orderByDesc('id')
            ->get();
    }

    public function syncReadyArchives(): void
    {
        $currentYear = (int) LocalTime::now()->format('Y');
        $events = Event::query()
            ->notArchived()
            ->whereDate('event_date', '<', $currentYear . '-01-01')
            ->withCount('attendees')
            ->orderBy('event_date')
            ->orderBy('id')
            ->get()
            ->groupBy(fn (Event $event) => (int) $event->event_date->format('Y'));

        foreach ($events as $year => $yearEvents) {
            $eventIds = $yearEvents->pluck('id')->map(fn ($id) => (int) $id)->values()->all();
            $archive = AnnualArchive::query()
                ->where('year', $year)
                ->whereIn('status', [
                    AnnualArchive::STATUS_READY,
                    AnnualArchive::STATUS_DOWNLOADED,
                ])
                ->latest('id')
                ->first();

            if (! $archive) {
                $archive = new AnnualArchive([
                    'year' => $year,
                    'status' => AnnualArchive::STATUS_READY,
                ]);
            }

            $previousIds = collect($archive->event_ids ?? [])
                ->map(fn ($id) => (int) $id)
                ->sort()
                ->values()
                ->all();
            $sortedIds = collect($eventIds)->sort()->values()->all();

            if ($archive->status === AnnualArchive::STATUS_DOWNLOADED && $previousIds !== $sortedIds) {
                // Ada rapat lama baru/berubah setelah unduhan terakhir:
                // arsip wajib diunduh ulang sebelum boleh dikonfirmasi.
                $archive->status = AnnualArchive::STATUS_READY;
                $archive->downloaded_by = null;
                $archive->downloaded_at = null;
                $archive->checksum = null;
                $archive->file_size = null;
            }

            $archive->event_ids = $eventIds;
            $archive->event_count = $yearEvents->count();
            $archive->attendee_count = (int) $yearEvents->sum('attendees_count');
            $archive->save();
        }
    }

    public function archiveForYear(int $year): ?AnnualArchive
    {
        $this->syncReadyArchives();

        return AnnualArchive::query()
            ->where('year', $year)
            ->whereIn('status', [
                AnnualArchive::STATUS_READY,
                AnnualArchive::STATUS_DOWNLOADED,
                AnnualArchive::STATUS_CONFIRMED,
            ])
            ->orderByRaw("CASE WHEN status IN ('ready', 'downloaded') THEN 0 ELSE 1 END")
            ->latest('id')
            ->first();
    }

    /**
     * Buat ZIP arsip tahunan. Isinya PDF rekap (TTD dan foto tertanam),
     * CSV peserta, metadata rapat, dan manifest. Tidak ada file gambar
     * tanda tangan/foto yang berdiri sendiri.
     *
     * @return array{path: string, filename: string, archive: AnnualArchive}
     */
    public function generateDownload(int $year, User $user): array
    {
        if (! class_exists(ZipArchive::class)) {
            throw new RuntimeException('Ekstensi PHP ZipArchive belum aktif pada server.');
        }
        if (! extension_loaded('gd')) {
            throw new RuntimeException('Ekstensi PHP GD belum aktif, PDF arsip belum dapat dibuat.');
        }

        $archive = $this->archiveForYear($year);
        if (! $archive || ! in_array($archive->status, [
            AnnualArchive::STATUS_READY,
            AnnualArchive::STATUS_DOWNLOADED,
        ], true)) {
            throw new RuntimeException("Arsip tahun {$year} tidak tersedia untuk diunduh.");
        }

        $events = Event::query()
            ->notArchived()
            ->whereIn('id', $archive->event_ids ?? [])
            ->with([
                'attendees' => fn ($query) => $query
                    ->orderBy('hierarchy_rank')
                    ->orderBy('id'),
                'photos',
            ])
            ->orderBy('event_date')
            ->orderBy('id')
            ->get();

        if ($events->isEmpty()) {
            throw new RuntimeException("Tidak ada data rapat tahun {$year} yang dapat diarsipkan.");
        }

        $directory = storage_path('app/private/annual-archives');
        if (! is_dir($directory) && ! mkdir($directory, 0775, true) && ! is_dir($directory)) {
            throw new RuntimeException('Folder sementara arsip tidak dapat dibuat.');
        }

        $filename = "Arsip-Rapatku-{$year}.zip";
        $path = $directory . DIRECTORY_SEPARATOR
            . "arsip-{$year}-" . Str::lower(Str::random(12)) . '.zip';

        $zip = new ZipArchive;
        if ($zip->open($path, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            throw new RuntimeException('File ZIP arsip tidak dapat dibuat.');
        }

        $manifestFiles = [];
        $manifestEvents = [];

        foreach ($events as $event) {
            $folder = $event->event_date->format('Y-m-d')
                . '_' . Str::slug($event->title)
                . '_' . $event->id;

            $pdf = $this->pdf->render($event, $event->attendees, $event->photos);
            $pdfName = "{$folder}/rekap-daftar-hadir.pdf";
            $zip->addFromString($pdfName, $pdf);
            $manifestFiles[] = $this->manifestFile($pdfName, $pdf);

            $csv = $this->attendeeCsv($event);
            $csvName = "{$folder}/data-peserta.csv";
            $zip->addFromString($csvName, $csv);
            $manifestFiles[] = $this->manifestFile($csvName, $csv);

            $metadata = json_encode([
                'id' => $event->id,
                'uuid' => $event->uuid,
                'judul' => $event->title,
                'tanggal' => $event->event_date->format('Y-m-d'),
                'kategori' => $event->category,
                'tipe_rapat' => $event->tipe_rapat,
                'jumlah_peserta' => $event->attendees->count(),
                'jumlah_foto_dokumentasi' => $event->photos->count(),
                'penandatangan' => [
                    'mengetahui' => [
                        'nama' => $event->nama_mengetahui,
                        'jabatan' => $event->jabatan_mengetahui,
                        'nip_nrp' => $event->nip_mengetahui,
                    ],
                    'pembuat' => [
                        'nama' => $event->nama_pembuat,
                        'jabatan' => $event->jabatan_pembuat,
                        'nip_nrp' => $event->nip_pembuat,
                    ],
                    'penandatangan' => [
                        'nama' => $event->nama_penandatangan,
                        'jabatan' => $event->jabatan_penandatangan,
                        'nip_nrp' => $event->nip_penandatangan,
                    ],
                ],
                'catatan' => 'Tanda tangan peserta tertanam di rekap-daftar-hadir.pdf; tidak disertakan sebagai file gambar terpisah.',
            ], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            $metadataName = "{$folder}/metadata-rapat.json";
            $zip->addFromString($metadataName, $metadata . "\n");
            $manifestFiles[] = $this->manifestFile($metadataName, $metadata . "\n");

            $manifestEvents[] = [
                'id' => $event->id,
                'judul' => $event->title,
                'tanggal' => $event->event_date->format('Y-m-d'),
                'jumlah_peserta' => $event->attendees->count(),
                'folder' => $folder,
            ];
        }

        $manifest = json_encode([
            'aplikasi' => 'Rapatku BNN Kota Surabaya',
            'tahun_arsip' => $year,
            'dibuat_pada_wib' => LocalTime::now()->format('Y-m-d H:i:s'),
            'dibuat_oleh' => $user->email,
            'jumlah_rapat' => $events->count(),
            'jumlah_peserta' => $events->sum(fn (Event $event) => $event->attendees->count()),
            'catatan_tanda_tangan' => 'Tanda tangan hanya tertanam di PDF rekap dan tidak disertakan sebagai file gambar terpisah.',
            'rapat' => $manifestEvents,
            'berkas' => $manifestFiles,
        ], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        $zip->addFromString('manifest-arsip.json', $manifest . "\n");
        $zip->addFromString(
            'BACA-SAYA.txt',
            "ARSIP RAPATKU TAHUN {$year}\n\n"
            . "Setiap folder rapat berisi PDF rekap daftar hadir, CSV data peserta, dan metadata rapat.\n"
            . "Tanda tangan peserta sudah tertanam di PDF dan tidak disertakan sebagai file gambar terpisah.\n"
            . "Periksa kelengkapan arsip ini sebelum mengonfirmasi penghapusan data lama di Rapatku.\n"
        );
        $zip->close();

        $archive->update([
            'status' => AnnualArchive::STATUS_DOWNLOADED,
            'event_ids' => $events->pluck('id')->map(fn ($id) => (int) $id)->values()->all(),
            'event_count' => $events->count(),
            'attendee_count' => $events->sum(fn (Event $event) => $event->attendees->count()),
            'checksum' => hash_file('sha256', $path),
            'file_size' => filesize($path),
            'downloaded_by' => $user->id,
            'downloaded_at' => now(),
        ]);

        ActivityLog::record(
            'archive_download',
            "Mengunduh arsip tahunan {$year} ({$archive->event_count} rapat, {$archive->attendee_count} peserta)"
        );

        return [
            'path' => $path,
            'filename' => $filename,
            'archive' => $archive->fresh(),
        ];
    }

    public function confirm(int $year, User $user): AnnualArchive
    {
        $archive = $this->archiveForYear($year);
        if (! $archive || $archive->status !== AnnualArchive::STATUS_DOWNLOADED) {
            throw new RuntimeException('Arsip harus diunduh terlebih dahulu sebelum dikonfirmasi.');
        }

        DB::transaction(function () use ($archive, $user) {
            Event::query()
                ->whereIn('id', $archive->event_ids ?? [])
                ->whereNull('archived_at')
                ->update([
                    'archived_at' => now(),
                    'is_active' => false,
                ]);

            $archive->update([
                'status' => AnnualArchive::STATUS_CONFIRMED,
                'confirmed_by' => $user->id,
                'confirmed_at' => now(),
                'purge_after' => now()->addDays(self::GRACE_DAYS),
            ]);
        });

        ActivityLog::record(
            'archive_confirm',
            "Mengonfirmasi arsip tahunan {$year}; data masuk masa tenggang " . self::GRACE_DAYS . ' hari sebelum dihapus permanen'
        );

        return $archive->fresh();
    }

    public function restore(int $year, User $user): AnnualArchive
    {
        $archive = AnnualArchive::query()
            ->where('year', $year)
            ->where('status', AnnualArchive::STATUS_CONFIRMED)
            ->latest('id')
            ->first();

        if (! $archive) {
            throw new RuntimeException("Arsip tahun {$year} tidak sedang dalam masa tenggang.");
        }

        DB::transaction(function () use ($archive) {
            Event::query()
                ->whereIn('id', $archive->event_ids ?? [])
                ->update(['archived_at' => null]);

            $archive->update([
                'status' => AnnualArchive::STATUS_DOWNLOADED,
                'confirmed_by' => null,
                'confirmed_at' => null,
                'purge_after' => null,
            ]);
        });

        ActivityLog::record(
            'archive_restore',
            "Memulihkan data arsip tahunan {$year} dari masa tenggang penghapusan"
        );

        return $archive->fresh();
    }

    public function purgeDue(): int
    {
        $archives = AnnualArchive::query()
            ->where('status', AnnualArchive::STATUS_CONFIRMED)
            ->whereNotNull('purge_after')
            ->where('purge_after', '<=', now())
            ->get();

        foreach ($archives as $archive) {
            $events = Event::query()
                ->whereIn('id', $archive->event_ids ?? [])
                ->get();

            foreach ($events as $event) {
                Storage::disk('local')->deleteDirectory("events/{$event->slug}");
                Storage::disk('public')->deleteDirectory("events/{$event->slug}");
                $event->delete();
            }

            $archive->update([
                'status' => AnnualArchive::STATUS_PURGED,
                'purged_at' => now(),
            ]);

            ActivityLog::record(
                'archive_purge',
                "Menghapus permanen data arsip tahunan {$archive->year} setelah masa tenggang "
                    . self::GRACE_DAYS . ' hari',
                null,
                null
            );
        }

        return $archives->count();
    }

    private function attendeeCsv(Event $event): string
    {
        $handle = fopen('php://temp', 'r+');
        fwrite($handle, "\xEF\xBB\xBF");
        fputcsv($handle, [
            'No',
            'Nama',
            'Kategori',
            'Divisi / Instansi',
            'Jabatan',
            'No. Telp',
            'Jenis Kelamin',
            'Waktu Hadir (WIB)',
            'Status Tanda Tangan',
        ]);

        foreach ($event->attendees->values() as $index => $attendee) {
            fputcsv($handle, [
                $index + 1,
                $attendee->nama,
                $attendee->kategori_instansi,
                $attendee->kategori_instansi === 'internal'
                    ? $attendee->divisi
                    : $attendee->nama_instansi,
                $attendee->jabatan,
                $attendee->no_telp,
                $attendee->jenis_kelamin,
                LocalTime::format($attendee->created_at, 'Y-m-d H:i:s'),
                $attendee->signature_path ? 'Ada di PDF rekap' : '-',
            ]);
        }

        rewind($handle);
        $csv = stream_get_contents($handle);
        fclose($handle);

        return $csv === false ? '' : $csv;
    }

    /** @return array{path: string, ukuran_byte: int, sha256: string} */
    private function manifestFile(string $path, string $contents): array
    {
        return [
            'path' => $path,
            'ukuran_byte' => strlen($contents),
            'sha256' => hash('sha256', $contents),
        ];
    }
}
