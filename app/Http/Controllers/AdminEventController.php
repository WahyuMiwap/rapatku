<?php

namespace App\Http\Controllers;

use App\Models\ActivityLog;
use App\Models\Attendee;
use App\Models\Category;
use App\Models\Event;
use App\Models\EventPhoto;
use App\Models\Signatory;
use App\Models\User;
use App\Services\AnnualArchiveService;
use App\Services\QrTokenService;
use App\Support\LocalTime;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

class AdminEventController extends Controller
{
    /** Halaman Utama Terpadu: Statistik Ringkasan (Hero) + Tabel Kelola Rapat lengkap. */
    public function dashboard(Request $request, AnnualArchiveService $annualArchives)
    {
        Event::closeExpiredEvents();
        $archiveNotifications = $annualArchives->notifications();

        $eventStats = Event::notArchived()->selectRaw("
            COUNT(*) as total_events,
            SUM(CASE WHEN is_active = 1 THEN 1 ELSE 0 END) as active_events,
            SUM(CASE WHEN is_active = 0 THEN 1 ELSE 0 END) as closed_events,
            SUM(CASE WHEN tipe_rapat = 'internal' OR tipe_rapat IS NULL THEN 1 ELSE 0 END) as total_internal,
            SUM(CASE WHEN tipe_rapat = 'eksternal' THEN 1 ELSE 0 END) as total_eksternal
        ")->first();

        $totalEvents = (int) ($eventStats->total_events ?? 0);
        $activeEvents = (int) ($eventStats->active_events ?? 0);
        $closedEvents = (int) ($eventStats->closed_events ?? 0);
        $totalInternal = (int) ($eventStats->total_internal ?? 0);
        $totalEksternal = (int) ($eventStats->total_eksternal ?? 0);
        $totalAttendees = Attendee::query()
            ->whereHas('event', fn ($query) => $query->notArchived())
            ->count();

        $q = trim((string) $request->query('q', ''));
        $status = $request->query('status', 'all');
        $tipe = $request->query('tipe', 'all');
        $escapedQ = addcslashes($q, '%_\\');

        $events = Event::notArchived()->withCount('attendees')
            ->when($tipe === 'internal', fn ($query) => $query->where(fn ($w) => $w->where('tipe_rapat', 'internal')->orWhereNull('tipe_rapat')))
            ->when($tipe === 'eksternal', fn ($query) => $query->where('tipe_rapat', 'eksternal'))
            ->when($q, fn ($query) => $query->where(function ($w) use ($escapedQ) {
                $w->where('title', 'like', "%{$escapedQ}%")
                    ->orWhere('slug', 'like', "%{$escapedQ}%")
                    ->orWhere('category', 'like', "%{$escapedQ}%");
            }))
            ->when($status === 'active', fn ($query) => $query->where('is_active', true))
            ->when($status === 'closed', fn ($query) => $query->where('is_active', false))
            ->when($status === 'upcoming', fn ($query) => $query->where('event_date', '>=', LocalTime::today()))
            ->when($status === 'done', fn ($query) => $query->where('event_date', '<', LocalTime::today()))
            ->orderByDesc('id')
            ->paginate(10)
            ->withQueryString();

        $categories = Category::getList();

        return view('admin.dashboard', compact(
            'totalEvents', 'totalAttendees', 'activeEvents', 'closedEvents',
            'totalInternal', 'totalEksternal', 'events',
            'q', 'status', 'tipe', 'categories', 'archiveNotifications'
        ));
    }

    /** Redirect ke dashboard terpadu */
    public function index(Request $request)
    {
        $request->session()->reflash();

        return redirect()->route('admin.dashboard', $request->query());
    }

    /** Rekomendasi pencarian judul rapat secara realtime (ringan, cepat, & non-blocking). */
    public function suggestions(Request $request)
    {
        $q = trim((string) $request->query('q', ''));
        if (mb_strlen($q) < 1) {
            return response()->json([
                'query' => '',
                'events' => [],
            ]);
        }

        $escapedQ = addcslashes($q, '%_\\');

        // Cari langsung pada kolom title (judul rapat)
        $events = Event::notArchived()
            ->select('id', 'uuid', 'title', 'category', 'event_date', 'is_active', 'tipe_rapat')
            ->where('title', 'like', "%{$escapedQ}%")
            ->orderByDesc('id')
            ->limit(5)
            ->get()
            ->map(function ($event) {
                return [
                    'id' => $event->id,
                    'title' => $event->title,
                    'category' => $event->category,
                    'tipe_rapat' => $event->tipe_rapat ?? 'internal',
                    'date' => $event->event_date ? $event->event_date->format('d M Y') : '',
                    'is_active' => (bool) $event->is_active,
                    'url' => route('admin.events.show', $event),
                ];
            });

        return response()->json([
            'query' => $q,
            'events' => $events,
        ]);
    }

    /** Level 3 — Detail per event: info + daftar peserta inline. */
    public function show(Request $request, Event $event)
    {
        $event->closeIfExpired();

        $stats = $event->attendees()
            ->selectRaw("
                COUNT(*) as total,
                SUM(kategori_instansi = 'internal') as internal,
                SUM(jenis_kelamin = 'L') as l_count
            ")
            ->first();

        $total = (int) ($stats->total ?? 0);
        $internal = (int) ($stats->internal ?? 0);
        $eksternal = $total - $internal;
        $lCount = (int) ($stats->l_count ?? 0);
        $pCount = $total - $lCount;
        $internalPct = $total > 0 ? (int) round($internal / $total * 100) : 0;

        $q = trim((string) $request->query('q', ''));
        $kategori = $request->query('kategori', 'all');
        $escapedQ = addcslashes($q, '%_\\');

        $attendees = $event->attendees()
            ->when(in_array($kategori, ['internal', 'eksternal']), fn ($query) => $query->where('kategori_instansi', $kategori))
            ->when($q, fn ($query) => $query->where(function ($w) use ($escapedQ) {
                $w->where('nama', 'like', "%{$escapedQ}%")
                    ->orWhere('divisi', 'like', "%{$escapedQ}%")
                    ->orWhere('nama_instansi', 'like', "%{$escapedQ}%")
                    ->orWhere('jabatan', 'like', "%{$escapedQ}%")
                    ->orWhere('no_telp', 'like', "%{$escapedQ}%");
            }))
            ->orderBy('hierarchy_rank', 'asc')
            ->orderBy('id', 'asc')
            ->paginate(50)
            ->withQueryString();

        $categories = Category::getList();

        $photos = $event->photos()->get();

        return view('admin.events.show', compact(
            'event', 'total', 'internal', 'eksternal', 'lCount', 'pCount',
            'internalPct', 'attendees', 'q', 'kategori', 'categories', 'photos'
        ));
    }


    public function store(Request $request)
    {
        $validated = $request->validate([
            'title' => ['required', 'string', 'max:150'],
            'event_date' => ['required', 'date'],
            'category' => ['nullable', 'string', 'max:100'],
            'tipe_rapat' => ['nullable', 'string', 'in:internal,eksternal'],
            'logo' => ['nullable', 'image', 'mimes:png,jpg,jpeg', 'max:3072'],
        ], [
            'logo.max' => 'Ukuran logo rapat maksimal 3 MB.',
            'logo.image' => 'File logo harus berupa gambar.',
        ]);

        $slug = Str::slug($validated['title']);
        if (Event::where('slug', $slug)->exists()) {
            $slug .= '-'.strtolower(Str::random(6));
        }

        $logoPath = null;
        if ($request->hasFile('logo')) {
            $logoPath = $request->file('logo')->store("events/{$slug}", 'public');
        }

        $event = Event::create([
            'slug' => $slug,
            'title' => $validated['title'],
            'event_date' => $validated['event_date'],
            'category' => $validated['category'] ?? null,
            'tipe_rapat' => $validated['tipe_rapat'] ?? 'internal',
            'logo_path' => $logoPath,
            'is_active' => true,
        ]);

        ActivityLog::record('create_event', "Membuat rapat baru: {$event->title}");

        return back()->with('ok', 'Rapat dibuat.');
    }

    public function toggle(Event $event, QrTokenService $qrTokenService)
    {
        $nextActive = ! $event->is_active;

        $event->update([
            'is_active' => $nextActive,
            'auto_close_at' => $nextActive ? now()->addHours(24) : $event->auto_close_at,
        ]);

        if (! $nextActive) {
            $qrTokenService->invalidateTokens($event);
        }

        $statusText = $event->is_active ? 'membuka' : 'menutup';
        ActivityLog::record('update_event', "Mengubah status absensi ({$statusText}) untuk rapat '{$event->title}'");

        return back()->with('ok', $event->is_active ? 'Absen dibuka.' : 'Absen ditutup.');
    }

    public function destroy(Event $event)
    {
        $title = $event->title;
        Storage::disk('local')->deleteDirectory("events/{$event->slug}");
        Storage::disk('public')->deleteDirectory("events/{$event->slug}");
        $event->delete();

        ActivityLog::record('delete_event', "Menghapus rapat: {$title}");

        return redirect()->route('admin.dashboard')->with('ok', 'Rapat dihapus.');
    }

    /** Upload foto dokumentasi rapat (max 5 foto per event). */
    public function storePhoto(Request $request, Event $event)
    {
        $maxPhotos = 5;
        $currentCount = $event->photos()->count();

        if ($currentCount >= $maxPhotos) {
            return back()->with('error', "Maksimal {$maxPhotos} foto per rapat.");
        }

        $request->validate([
            'photo' => ['required', 'image', 'mimes:jpg,jpeg,png,webp', 'max:3072'],
        ], [
            'photo.required' => 'Pilih berkas foto terlebih dahulu.',
            'photo.image' => 'Berkas harus berupa gambar.',
            'photo.mimes' => 'Format foto harus JPG, JPEG, PNG, atau WEBP.',
            'photo.max' => 'Ukuran foto maksimal 3 MB.',
        ]);

        $file = $request->file('photo');
        $path = $file->store("events/{$event->slug}/photos", 'public');

        $photo = $event->photos()->create([
            'path'          => $path,
            'original_name' => $file->getClientOriginalName(),
            'size'          => $file->getSize(),
            'mime_type'     => $file->getMimeType(),
            'sort_order'    => $currentCount,
        ]);

        ActivityLog::record('upload_photo', "Mengunggah foto dokumentasi '{$photo->original_name}' pada rapat '{$event->title}'");

        return back()->with('ok', 'Foto berhasil diunggah.');
    }

    /** Hapus foto dokumentasi rapat. */
    public function destroyPhoto(Event $event, EventPhoto $photo)
    {
        if ($photo->event_id !== $event->id) {
            abort(403);
        }

        $photoName = $photo->original_name;
        Storage::disk('public')->delete($photo->path);
        $photo->delete();

        ActivityLog::record('delete_photo', "Menghapus foto dokumentasi '{$photoName}' pada rapat '{$event->title}'");

        return back()->with('ok', 'Foto dokumentasi berhasil dihapus.');
    }

    /** Export CSV dengan cursor streaming O(1) memory. */
    public function export(Event $event)
    {
        $filename = "hadir-{$event->slug}.csv";

        ActivityLog::record('export', "Mengunduh daftar hadir CSV untuk rapat '{$event->title}'");

        return response()->streamDownload(function () use ($event) {
            $out = fopen('php://output', 'w');
            fputcsv($out, ['No', 'Nama', 'Jabatan', 'Divisi', 'Kategori', 'Asal Instansi / Tempat', 'No Telp', 'L/P', 'Waktu']);
            $i = 1;
            foreach ($event->attendees()->orderBy('hierarchy_rank')->orderBy('id')->cursor() as $a) {
                fputcsv($out, [
                    $i++,
                    $this->sanitizeSpreadsheet($a->nama),
                    $this->sanitizeSpreadsheet($a->jabatan),
                    $this->sanitizeSpreadsheet($a->divisi),
                    $a->kategori_instansi,
                    $this->sanitizeSpreadsheet($a->nama_instansi),
                    $this->sanitizeSpreadsheet($a->no_telp),
                    $a->jenis_kelamin,
                    LocalTime::format($a->created_at, 'Y-m-d H:i'),
                ]);
            }
            fclose($out);
        }, $filename, ['Content-Type' => 'text/csv']);
    }

    /** Rekap print formal dengan gambar TTD (bisa Print to PDF). */
    public function rekap(Event $event)
    {
        $event->load('photos');
        $signatories = Signatory::active()->orderBy('nama_lengkap')->get();
        $attendees = $event->attendees()->orderBy('hierarchy_rank')->orderBy('id')->get();

        $attendeesInternal = $attendees->where('kategori_instansi', 'internal')->values();
        $attendeesEksternal = $attendees->where('kategori_instansi', 'eksternal')->values();

        return view('admin.events.rekap', compact('event', 'attendees', 'attendeesInternal', 'attendeesEksternal', 'signatories'));
    }

    /** Simpan snapshot teks penandatangan (mengetahui & pembuat) langsung ke data laporan event */
    public function updateSignatorySnapshot(Request $request, Event $event)
    {
        $validated = $request->validate([
            'nama_mengetahui' => ['nullable', 'string', 'max:150'],
            'jabatan_mengetahui' => ['nullable', 'string', 'max:150'],
            'nip_mengetahui' => ['nullable', 'string', 'max:100'],
            'nama_pembuat' => ['nullable', 'string', 'max:150'],
            'jabatan_pembuat' => ['nullable', 'string', 'max:150'],
            'nip_pembuat' => ['nullable', 'string', 'max:100'],
            'nama_penandatangan' => ['nullable', 'string', 'max:150'],
            'jabatan_penandatangan' => ['nullable', 'string', 'max:150'],
            'nip_penandatangan' => ['nullable', 'string', 'max:100'],
        ]);

        $updateData = [];

        if ($request->has('nama_mengetahui')) {
            $updateData['nama_mengetahui'] = $validated['nama_mengetahui'] ?? null;
        } elseif ($request->has('nama_penandatangan')) {
            $updateData['nama_mengetahui'] = $validated['nama_penandatangan'] ?? null;
        }

        if ($request->has('jabatan_mengetahui')) {
            $updateData['jabatan_mengetahui'] = $validated['jabatan_mengetahui'] ?? null;
        } elseif ($request->has('jabatan_penandatangan')) {
            $updateData['jabatan_mengetahui'] = $validated['jabatan_penandatangan'] ?? null;
        }

        if ($request->has('nip_mengetahui')) {
            $updateData['nip_mengetahui'] = $validated['nip_mengetahui'] ?? null;
        } elseif ($request->has('nip_penandatangan')) {
            $updateData['nip_mengetahui'] = $validated['nip_penandatangan'] ?? null;
        }

        if ($request->has('nama_pembuat')) {
            $updateData['nama_pembuat'] = $validated['nama_pembuat'] ?? null;
        }
        if ($request->has('jabatan_pembuat')) {
            $updateData['jabatan_pembuat'] = $validated['jabatan_pembuat'] ?? null;
        }
        if ($request->has('nip_pembuat')) {
            $updateData['nip_pembuat'] = $validated['nip_pembuat'] ?? null;
        }

        if (isset($updateData['nama_mengetahui'])) {
            $updateData['nama_penandatangan'] = $updateData['nama_mengetahui'];
            $updateData['jabatan_penandatangan'] = $updateData['jabatan_mengetahui'] ?? null;
            $updateData['nip_penandatangan'] = $updateData['nip_mengetahui'] ?? null;
        }

        $event->update($updateData);

        ActivityLog::record('update_event', "Memperbarui penandatangan laporan pada rapat '{$event->title}'");

        if ($request->wantsJson() || $request->ajax()) {
            return response()->json([
                'ok' => true,
                'message' => 'Penandatangan laporan berhasil disimpan.',
                'event' => $event->only([
                    'nama_mengetahui', 'jabatan_mengetahui', 'nip_mengetahui',
                    'nama_pembuat', 'jabatan_pembuat', 'nip_pembuat',
                    'nama_penandatangan', 'jabatan_penandatangan', 'nip_penandatangan'
                ]),
            ]);
        }

        return back()->with('ok', 'Penandatangan laporan berhasil disimpan.');
    }

    /** Export kehadiran ke format .xlsx menggunakan PhpSpreadsheet dengan opsi gambar tanda tangan. */
    public function exportExcel(Request $request, Event $event)
    {
        ini_set('memory_limit', '512M');
        set_time_limit(180);

        $mode = $request->query('mode', 'with_drawings');
        $includeDrawings = ($mode !== 'data_only');

        $rows = $event->attendees()->orderBy('hierarchy_rank')->orderBy('id')->get();

        $spreadsheet = new \PhpOffice\PhpSpreadsheet\Spreadsheet();
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->setTitle('Daftar Hadir');

        // Judul laporan
        $sheet->mergeCells('A1:H1');
        $sheet->setCellValue('A1', 'DAFTAR HADIR — ' . strtoupper($event->title));
        $sheet->getStyle('A1')->getFont()->setBold(true)->setSize(13)->setColor(
            (new \PhpOffice\PhpSpreadsheet\Style\Color('FF0F2F5B'))
        );
        $sheet->getStyle('A1')->getAlignment()->setHorizontal(
            \PhpOffice\PhpSpreadsheet\Style\Alignment::HORIZONTAL_CENTER
        );

        $sheet->mergeCells('A2:H2');
        $sheet->setCellValue('A2', $event->event_date->format('d M Y') . ($event->category ? ' · ' . $event->category : '') . ' · Total: ' . $rows->count() . ' hadir' . (!$includeDrawings ? ' (Format Data)' : ''));
        $sheet->getStyle('A2')->getAlignment()->setHorizontal(
            \PhpOffice\PhpSpreadsheet\Style\Alignment::HORIZONTAL_CENTER
        );
        $sheet->getStyle('A2')->getFont()->setSize(10)->setColor(
            (new \PhpOffice\PhpSpreadsheet\Style\Color('FF666666'))
        );

        // Header kolom
        $headers = ['No', 'Nama', 'L/P', 'Kategori', 'Divisi / Asal Instansi / Tempat', 'No. Telp', 'Waktu', $includeDrawings ? 'Tanda Tangan' : 'Status TTD'];
        $cols = ['A', 'B', 'C', 'D', 'E', 'F', 'G', 'H'];
        $headerRow = 4;
        $sheet->getRowDimension($headerRow)->setRowHeight(26);

        foreach ($headers as $idx => $h) {
            $cell = $cols[$idx] . $headerRow;
            $sheet->setCellValue($cell, $h);
            $sheet->getStyle($cell)->getFont()->setBold(true)->setColor(
                (new \PhpOffice\PhpSpreadsheet\Style\Color('FFFFFFFF'))
            );
            $sheet->getStyle($cell)->getFill()
                ->setFillType(\PhpOffice\PhpSpreadsheet\Style\Fill::FILL_SOLID)
                ->getStartColor()->setARGB('FF0F2F5B');
            $sheet->getStyle($cell)->getAlignment()
                ->setHorizontal(\PhpOffice\PhpSpreadsheet\Style\Alignment::HORIZONTAL_CENTER)
                ->setVertical(\PhpOffice\PhpSpreadsheet\Style\Alignment::VERTICAL_CENTER);
            $sheet->getStyle($cell)->getBorders()->getBottom()
                ->setBorderStyle(\PhpOffice\PhpSpreadsheet\Style\Border::BORDER_THIN)
                ->getColor()->setARGB('FF174A9E');
        }

        // Data baris
        $rowHeight = $includeDrawings ? 44 : 24;
        foreach ($rows as $i => $a) {
            $r = $headerRow + 1 + $i;
            $sheet->getRowDimension($r)->setRowHeight($rowHeight);

            $sheet->setCellValue('A' . $r, $i + 1);
            $sheet->setCellValue('B' . $r, $this->sanitizeSpreadsheet($a->nama));
            $sheet->setCellValue('C' . $r, $a->jenis_kelamin);
            $sheet->setCellValue('D' . $r, ucfirst($a->kategori_instansi));
            $instansiText = $a->kategori_instansi === 'internal'
                ? ('BNN Kota Surabaya' . ($a->jabatan ? ' - ' . $a->jabatan : '') . ($a->divisi ? ' (' . $a->divisi . ')' : ''))
                : ($a->nama_instansi . ($a->jabatan ? ' (' . $a->jabatan . ')' : ''));
            $sheet->setCellValue('E' . $r, $this->sanitizeSpreadsheet($instansiText));
            $sheet->setCellValue('F' . $r, $this->sanitizeSpreadsheet($a->no_telp));
            $sheet->setCellValue('G' . $r, LocalTime::format($a->created_at, 'd/m/Y H:i'));

            if ($includeDrawings) {
                // Masukkan gambar tanda tangan jika ada
                if ($a->signature_path && Storage::disk('local')->exists($a->signature_path)) {
                    $sigPath = Storage::disk('local')->path($a->signature_path);
                    if (file_exists($sigPath)) {
                        $drawing = new \PhpOffice\PhpSpreadsheet\Worksheet\Drawing();
                        $drawing->setName('Tanda Tangan');
                        $drawing->setDescription('TTD ' . $a->nama);
                        $drawing->setPath($sigPath);
                        $drawing->setCoordinates('H' . $r);
                        $drawing->setHeight(36);
                        $drawing->setOffsetX(15);
                        $drawing->setOffsetY(4);
                        $drawing->setWorksheet($sheet);
                    } else {
                        $sheet->setCellValue('H' . $r, '-');
                    }
                } else {
                    $sheet->setCellValue('H' . $r, '-');
                }
            } else {
                $sheet->setCellValue('H' . $r, $a->signature_path ? 'Ada (Terarsip)' : '-');
            }

            // Perataan teks (Vertical Center untuk semua sel)
            $sheet->getStyle("A{$r}:H{$r}")->getAlignment()
                ->setVertical(\PhpOffice\PhpSpreadsheet\Style\Alignment::VERTICAL_CENTER);
            $sheet->getStyle("A{$r}")->getAlignment()->setHorizontal(\PhpOffice\PhpSpreadsheet\Style\Alignment::HORIZONTAL_CENTER);
            $sheet->getStyle("C{$r}")->getAlignment()->setHorizontal(\PhpOffice\PhpSpreadsheet\Style\Alignment::HORIZONTAL_CENTER);
            $sheet->getStyle("D{$r}")->getAlignment()->setHorizontal(\PhpOffice\PhpSpreadsheet\Style\Alignment::HORIZONTAL_CENTER);
            $sheet->getStyle("F{$r}")->getAlignment()->setHorizontal(\PhpOffice\PhpSpreadsheet\Style\Alignment::HORIZONTAL_CENTER);
            $sheet->getStyle("G{$r}:H{$r}")->getAlignment()->setHorizontal(\PhpOffice\PhpSpreadsheet\Style\Alignment::HORIZONTAL_CENTER);

            // Zebra stripe
            if ($i % 2 === 0) {
                $sheet->getStyle("A{$r}:H{$r}")->getFill()
                    ->setFillType(\PhpOffice\PhpSpreadsheet\Style\Fill::FILL_SOLID)
                    ->getStartColor()->setARGB('FFF6F8FC');
            }

            // Border bawah tiap baris
            $sheet->getStyle("A{$r}:H{$r}")->getBorders()->getBottom()
                ->setBorderStyle(\PhpOffice\PhpSpreadsheet\Style\Border::BORDER_THIN)
                ->getColor()->setARGB('FFE6ECF5');
        }

        // Auto-width kolom
        foreach ($cols as $col) {
            $sheet->getColumnDimension($col)->setAutoSize(true);
        }
        $sheet->getColumnDimension('B')->setWidth(28);
        $sheet->getColumnDimension('E')->setWidth(26);
        $sheet->getColumnDimension('H')->setWidth($includeDrawings ? 18 : 16);

        $suffix = $includeDrawings ? '' : '-data';
        $filename = 'hadir-' . $event->slug . $suffix . '-' . LocalTime::now()->format('Ymd') . '.xlsx';
        $writer = new \PhpOffice\PhpSpreadsheet\Writer\Xlsx($spreadsheet);

        $modeLabel = $includeDrawings ? 'Excel bergambar TTD' : 'Excel data saja';
        ActivityLog::record('export', "Mengunduh rekap {$modeLabel} untuk rapat '{$event->title}'");

        return response()->streamDownload(function () use ($writer) {
            $writer->save('php://output');
        }, $filename, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'Cache-Control' => 'no-cache',
        ]);
    }

    /**
     * Unduh seluruh file tanda tangan digital peserta sebagai arsip ZIP.
     * Khusus admin terautentikasi (privat, bukan link publik).
     */
    public function exportSignaturesZip(Event $event)
    {
        ini_set('memory_limit', '512M');
        set_time_limit(180);

        if (! class_exists(\ZipArchive::class)) {
            return back()->with('error', 'Ekstensi PHP ZipArchive tidak aktif pada server.');
        }

        $zip = new \ZipArchive();
        $tempFile = tempnam(sys_get_temp_dir(), 'sig_zip_');

        if ($zip->open($tempFile, \ZipArchive::CREATE | \ZipArchive::OVERWRITE) !== true) {
            return back()->with('error', 'Gagal membuat arsip ZIP tanda tangan.');
        }

        $usedNames = [];
        $addedCount = 0;

        foreach ($event->attendees()->whereNotNull('signature_path')->cursor() as $a) {
            if (!$a->signature_path || !Storage::disk('local')->exists($a->signature_path)) {
                continue;
            }

            $rawName = trim((string) $a->nama);
            $safeName = preg_replace('/[^\w\-]/', '_', $rawName);
            $safeName = trim(preg_replace('/_+/', '_', $safeName), '_') ?: 'peserta';
            $phone = preg_replace('/\D/', '', (string) $a->no_telp) ?: 'notelp';
            $baseFilename = "{$safeName}_{$phone}.png";

            $filename = $baseFilename;
            $idx = 1;
            while (isset($usedNames[strtolower($filename)])) {
                $filename = "{$safeName}_{$phone}_" . ($idx++) . ".png";
            }
            $usedNames[strtolower($filename)] = true;

            $fullSigPath = Storage::disk('local')->path($a->signature_path);
            if (file_exists($fullSigPath)) {
                $zip->addFile($fullSigPath, $filename);
                $addedCount++;
            }
        }

        $zip->close();

        if ($addedCount === 0) {
            @unlink($tempFile);
            return back()->with('error', 'Tidak ada file tanda tangan yang dapat diarsipkan.');
        }

        $downloadFilename = "ttd-{$event->slug}-" . LocalTime::now()->format('Ymd') . ".zip";

        ActivityLog::record('export', "Mengunduh arsip ZIP {$addedCount} tanda tangan untuk rapat '{$event->title}'");

        return response()->download($tempFile, $downloadFilename, [
            'Content-Type' => 'application/zip',
        ])->deleteFileAfterSend(true);
    }

    /** Halaman Pengaturan sistem & akun */
    public function settings()
    {
        $user = auth()->user();
        $categories = Category::orderBy('name')->get();
        $signatories = Signatory::orderByDesc('is_active')
            ->orderBy('nama_lengkap')
            ->paginate(6)
            ->withQueryString()
            ->fragment('penandatangan');
        $users = $user->isSuperAdmin() ? User::orderBy('role', 'desc')->orderBy('name')->get() : collect();

        $loginBg = null;
        try {
            $files = Storage::disk('public')->files('settings');
            foreach ($files as $file) {
                if (str_starts_with(basename($file), 'login_bg.')) {
                    $fullPath = Storage::disk('public')->path($file);
                    $mtime = file_exists($fullPath) ? filemtime($fullPath) : time();
                    $loginBg = '/storage/' . ltrim($file, '/') . '?v=' . $mtime;
                    break;
                }
            }
        } catch (\Throwable $e) {}

        return view('admin.settings', compact('user', 'categories', 'loginBg', 'signatories', 'users'));
    }

    public function storeCategory(Request $request)
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:100', 'unique:categories,name'],
        ], [
            'name.required' => 'Nama kategori / bidang wajib diisi.',
            'name.unique' => 'Kategori ini sudah ada dalam daftar.',
        ]);

        $category = Category::create([
            'name' => trim($validated['name']),
        ]);

        ActivityLog::record('create_category', "Menambahkan kategori rapat: {$category->name}");

        return back()->with('ok', 'Kategori baru berhasil ditambahkan.');
    }

    public function updateCategory(Request $request, Category $category)
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:100', Rule::unique('categories', 'name')->ignore($category->id)],
        ], [
            'name.required' => 'Nama kategori / bidang wajib diisi.',
            'name.unique' => 'Kategori ini sudah ada dalam daftar.',
        ]);

        $oldName = $category->name;
        $category->update([
            'name' => trim($validated['name']),
        ]);

        ActivityLog::record('update_category', "Memperbarui kategori rapat: {$oldName} -> {$category->name}");

        return back()->with('ok', 'Kategori berhasil diperbarui.');
    }

    public function destroyCategory(Category $category)
    {
        $name = $category->name;
        $category->delete();

        ActivityLog::record('delete_category', "Menghapus kategori rapat: {$name}");

        return back()->with('ok', 'Kategori berhasil dihapus.');
    }

    public function storeSignatory(Request $request)
    {
        $validated = $request->validate([
            'nama_lengkap' => ['required', 'string', 'max:150'],
            'jabatan' => ['required', 'string', 'max:150'],
            'jenis_identitas' => ['required', 'in:NIP,NRP'],
            'nomor_identitas' => ['required', 'string', 'max:100'],
        ], [
            'nama_lengkap.required' => 'Nama lengkap penandatangan wajib diisi.',
            'jabatan.required' => 'Jabatan penandatangan wajib diisi.',
            'jenis_identitas.required' => 'Pilih jenis identitas (NIP/NRP).',
            'nomor_identitas.required' => 'Nomor identitas (NIP/NRP) wajib diisi.',
        ]);

        $signatory = Signatory::create([
            'nama_lengkap' => trim($validated['nama_lengkap']),
            'jabatan' => trim($validated['jabatan']),
            'jenis_identitas' => $validated['jenis_identitas'],
            'nomor_identitas' => trim($validated['nomor_identitas']),
            'is_active' => true,
        ]);

        ActivityLog::record('create_signatory', "Menambahkan penandatangan: {$signatory->nama_lengkap} ({$signatory->jabatan})");

        return redirect()->to(route('admin.settings.index') . '#penandatangan')->with('ok', 'Data penandatangan baru berhasil ditambahkan.');
    }

    public function updateSignatory(Request $request, Signatory $signatory)
    {
        $validated = $request->validate([
            'nama_lengkap' => ['required', 'string', 'max:150'],
            'jabatan' => ['required', 'string', 'max:150'],
            'jenis_identitas' => ['required', 'in:NIP,NRP'],
            'nomor_identitas' => ['required', 'string', 'max:100'],
            'is_active' => ['nullable'],
        ], [
            'nama_lengkap.required' => 'Nama lengkap penandatangan wajib diisi.',
            'jabatan.required' => 'Jabatan penandatangan wajib diisi.',
            'jenis_identitas.required' => 'Pilih jenis identitas (NIP/NRP).',
            'nomor_identitas.required' => 'Nomor identitas (NIP/NRP) wajib diisi.',
        ]);

        $signatory->update([
            'nama_lengkap' => trim($validated['nama_lengkap']),
            'jabatan' => trim($validated['jabatan']),
            'jenis_identitas' => $validated['jenis_identitas'],
            'nomor_identitas' => trim($validated['nomor_identitas']),
            'is_active' => $request->has('is_active') ? (bool) $request->input('is_active') : $signatory->is_active,
        ]);

        ActivityLog::record('update_signatory', "Memperbarui penandatangan: {$signatory->nama_lengkap} ({$signatory->jabatan})");

        return redirect()->to(route('admin.settings.index') . '#penandatangan')->with('ok', 'Data penandatangan berhasil diperbarui.');
    }

    public function toggleSignatory(Signatory $signatory)
    {
        $signatory->update([
            'is_active' => !$signatory->is_active,
        ]);

        $statusText = $signatory->is_active ? 'diaktifkan' : 'dinonaktifkan';
        ActivityLog::record('update_signatory', "Mengubah status penandatangan {$signatory->nama_lengkap} menjadi {$statusText}");

        return redirect()->to(route('admin.settings.index') . '#penandatangan')->with('ok', "Status penandatangan berhasil {$statusText}.");
    }

    public function destroySignatory(Signatory $signatory)
    {
        $name = $signatory->nama_lengkap;
        $signatory->delete(); // Soft delete

        ActivityLog::record('delete_signatory', "Menghapus penandatangan: {$name}");

        return redirect()->to(route('admin.settings.index') . '#penandatangan')->with('ok', 'Data penandatangan berhasil dihapus.');
    }

    public function updatePassword(Request $request)
    {
        $validated = $request->validate([
            'current_password' => ['required', 'current_password'],
            'password' => ['required', 'string', 'confirmed', Password::min(8)->letters()->numbers()],
        ], [
            'current_password.current_password' => 'Password saat ini tidak cocok.',
            'password.confirmed' => 'Konfirmasi password baru tidak cocok.',
            'password.required' => 'Password baru wajib diisi.',
            'password.min' => 'Password minimal 8 karakter.',
            'password.letters' => 'Password harus mengandung minimal satu huruf.',
            'password.numbers' => 'Password harus mengandung minimal satu angka.',
        ]);

        $request->user()->update([
            'password' => $validated['password'],
        ]);

        ActivityLog::record('change_password', 'Memperbarui password akun admin');

        return back()->with('ok', 'Password berhasil diperbarui.');
    }

    public function updateProfile(Request $request)
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'email' => ['required', 'email', 'max:150', Rule::unique('users')->ignore($request->user()->id)],
        ]);

        $request->user()->update($validated);

        ActivityLog::record('update_settings', "Memperbarui profil admin: {$request->user()->name} ({$request->user()->email})");

        return back()->with('ok', 'Profil berhasil disimpan.');
    }

    public function updateLoginBackground(Request $request)
    {
        $request->validate([
            'login_bg' => ['required', 'image', 'mimes:jpeg,png,jpg,webp', 'max:3072'],
        ], [
            'login_bg.required' => 'Pilih file gambar terlebih dahulu.',
            'login_bg.image' => 'File harus berupa gambar.',
            'login_bg.mimes' => 'Format gambar harus JPEG, PNG, JPG, atau WEBP.',
            'login_bg.max' => 'Ukuran gambar maksimal 3 MB.',
        ]);

        // Hapus background lama jika ada
        $files = Storage::disk('public')->files('settings');
        foreach ($files as $f) {
            if (str_starts_with(basename($f), 'login_bg.')) {
                Storage::disk('public')->delete($f);
            }
        }

        $ext = $request->file('login_bg')->extension() ?: 'jpg';
        $request->file('login_bg')->storeAs('settings', 'login_bg.' . $ext, 'public');

        return back()->with('ok', 'Background halaman login berhasil diperbarui.');
    }

    public function destroyLoginBackground()
    {
        $files = Storage::disk('public')->files('settings');
        foreach ($files as $f) {
            if (str_starts_with(basename($f), 'login_bg.')) {
                Storage::disk('public')->delete($f);
            }
        }

        return back()->with('ok', 'Background halaman login dikembalikan ke tema biru bawaan.');
    }

    public function updateLogo(Request $request)
    {
        $request->validate([
            'app_logo' => ['required', 'image', 'mimes:jpeg,png,jpg,webp', 'max:3072'],
        ], [
            'app_logo.required' => 'Pilih file logo terlebih dahulu.',
            'app_logo.image' => 'File harus berupa gambar.',
            'app_logo.mimes' => 'Format logo harus PNG, JPG, JPEG, atau WEBP.',
            'app_logo.max' => 'Ukuran logo maksimal 3 MB.',
        ]);

        // Hapus logo lama jika ada
        $files = Storage::disk('public')->files('settings');
        foreach ($files as $f) {
            if (str_starts_with(basename($f), 'app_logo.')) {
                Storage::disk('public')->delete($f);
            }
        }

        $uploaded = $request->file('app_logo');
        $ext = 'png';
        $targetRelative = 'settings/app_logo.' . $ext;
        $savedWithGd = false;

        if (extension_loaded('gd')) {
            try {
                $raw = file_get_contents($uploaded->getRealPath());
                $src = @imagecreatefromstring($raw);
                if ($src) {
                    $w = imagesx($src);
                    $h = imagesy($src);
                    $max = 320;
                    if ($w > $max || $h > $max) {
                        $ratio = min($max / $w, $max / $h);
                        $nw = (int)round($w * $ratio);
                        $nh = (int)round($h * $ratio);
                    } else {
                        $nw = $w;
                        $nh = $h;
                    }

                    $dst = imagecreatetruecolor($nw, $nh);
                    imagealphablending($dst, false);
                    imagesavealpha($dst, true);
                    $transparent = imagecolorallocatealpha($dst, 255, 255, 255, 127);
                    imagefilledrectangle($dst, 0, 0, $nw, $nh, $transparent);
                    imagecopyresampled($dst, $src, 0, 0, 0, 0, $nw, $nh, $w, $h);

                    ob_start();
                    imagepng($dst, null, 9);
                    $optimizedData = ob_get_clean();

                    Storage::disk('public')->put($targetRelative, $optimizedData);
                    $savedWithGd = true;
                }
            } catch (\Throwable $e) {
                $savedWithGd = false;
            }
        }

        if (!$savedWithGd) {
            $ext = $uploaded->extension() ?: 'png';
            $uploaded->storeAs('settings', 'app_logo.' . $ext, 'public');
        }

        return redirect()->to(route('admin.settings.index') . '#logo')->with('ok', 'Logo aplikasi berhasil diperbarui.');
    }

    public function destroyLogo()
    {
        $files = Storage::disk('public')->files('settings');
        foreach ($files as $f) {
            if (str_starts_with(basename($f), 'app_logo.')) {
                Storage::disk('public')->delete($f);
            }
        }

        return redirect()->to(route('admin.settings.index') . '#logo')->with('ok', 'Logo aplikasi dikembalikan ke logo bawaan.');
    }

    public function manifest()
    {
        $logoUrl = asset('images/logo-bnn.png');
        try {
            $files = Storage::disk('public')->files('settings');
            foreach ($files as $file) {
                if (str_starts_with(basename($file), 'app_logo.')) {
                    $logoUrl = Storage::disk('public')->url($file);
                    break;
                }
            }
        } catch (\Throwable $e) {}

        return response()->json([
            'name' => 'Rapatku - Presensi & Rekap BNN',
            'short_name' => 'Rapatku',
            'start_url' => '/',
            'display' => 'standalone',
            'background_color' => '#0F2F5B',
            'theme_color' => '#0F2F5B',
            'icons' => [
                [
                    'src' => $logoUrl,
                    'sizes' => '192x192',
                    'type' => 'image/png',
                    'purpose' => 'any maskable'
                ],
                [
                    'src' => $logoUrl,
                    'sizes' => '512x512',
                    'type' => 'image/png',
                    'purpose' => 'any maskable'
                ]
            ]
        ]);
    }

    /**
     * Netralkan formula injection (CSV/Excel Formula Injection).
     * Jika karakter pertama adalah =, +, -, @, tab, atau CR, beri awalan apostrof (').
     */
    protected function sanitizeSpreadsheet(?string $value): string
    {
        if ($value === null || $value === '') {
            return '';
        }

        if (in_array($value[0], ['=', '+', '-', '@', "\t", "\r"], true)) {
            return "'" . $value;
        }

        return $value;
    }
}
