<?php

namespace Tests\Feature;

use App\Models\Attendee;
use App\Models\Employee;
use App\Models\Event;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class SecurityAndConsistencyTest extends TestCase
{
    use RefreshDatabase;

    public function test_search_employee_requires_valid_absen_session(): void
    {
        $event = Event::create([
            'slug' => 'rapat-search-guard',
            'title' => 'Rapat Search Guard',
            'event_date' => now()->toDateString(),
            'is_active' => true,
        ]);

        Employee::create([
            'nama_lengkap' => 'Ahmad Fauzi',
            'jabatan' => 'Katim',
            'divisi' => 'Brantas',
            'jenis_kelamin' => 'L',
            'is_active' => true,
        ]);

        // 1. Tanpa sesi absen_ok -> 403
        $resNoSession = $this->getJson(route('absen.pegawai.search', ['slug' => $event->slug, 'q' => 'Ahmad']));
        $resNoSession->assertStatus(403)
            ->assertJson(['employees' => []]);

        // 2. Sesi kedaluwarsa -> 403
        $resExpired = $this->withSession([
            'absen_ok.' . $event->slug => time() - 3600,
        ])->getJson(route('absen.pegawai.search', ['slug' => $event->slug, 'q' => 'Ahmad']));
        $resExpired->assertStatus(403)
            ->assertJson(['employees' => []]);

        // 3. Sesi sah -> 200 dan mengembalikan data
        $resValid = $this->withSession([
            'absen_ok.' . $event->slug => time(),
        ])->getJson(route('absen.pegawai.search', ['slug' => $event->slug, 'q' => 'Ahmad']));
        $resValid->assertOk()
            ->assertJsonCount(1, 'employees');
    }

    public function test_search_employee_escapes_sql_wildcards(): void
    {
        $event = Event::create([
            'slug' => 'rapat-wildcard-test',
            'title' => 'Rapat Wildcard Test',
            'event_date' => now()->toDateString(),
            'is_active' => true,
        ]);

        Employee::create([
            'nama_lengkap' => 'Budi Santoso',
            'jabatan' => 'Staf',
            'divisi' => 'Umum',
            'jenis_kelamin' => 'L',
            'is_active' => true,
        ]);

        // Karakter % tidak boleh bertindak sebagai wildcard yang mengembalikan semua pegawai
        $resPercent = $this->withSession([
            'absen_ok.' . $event->slug => time(),
        ])->getJson(route('absen.pegawai.search', ['slug' => $event->slug, 'q' => '%']));
        $resPercent->assertOk()->assertJsonCount(0, 'employees');

        // Karakter _ tidak boleh bertindak sebagai wildcard satu karakter
        $resUnderscore = $this->withSession([
            'absen_ok.' . $event->slug => time(),
        ])->getJson(route('absen.pegawai.search', ['slug' => $event->slug, 'q' => 'B_di']));
        $resUnderscore->assertOk()->assertJsonCount(0, 'employees');
    }

    public function test_rekap_and_csv_export_follow_hierarchy_rank_order(): void
    {
        $admin = User::factory()->create();

        $event = Event::create([
            'slug' => 'rapat-rekap-csv-order',
            'title' => 'Rapat Rekap CSV Order',
            'event_date' => now()->toDateString(),
            'is_active' => true,
            'tipe_rapat' => 'eksternal',
        ]);

        // Buat peserta dalam urutan terbalik dari hierarki
        $unknown = Attendee::create([
            'event_id' => $event->id,
            'kategori_instansi' => 'internal',
            'nama' => 'Peserta Unknown',
            'divisi' => 'Umum',
            'jabatan' => '-',
            'no_telp' => '081200000011',
            'jenis_kelamin' => 'L',
            'signature_path' => 'events/test/s1.png',
        ]);

        $eksternal = Attendee::create([
            'event_id' => $event->id,
            'kategori_instansi' => 'eksternal',
            'nama' => 'Tamu Eksternal',
            'nama_instansi' => 'Pemkot Surabaya',
            'jabatan' => 'Kabid',
            'no_telp' => '081200000012',
            'jenis_kelamin' => 'L',
            'signature_path' => 'events/test/s2.png',
        ]);

        $staf = Attendee::create([
            'event_id' => $event->id,
            'kategori_instansi' => 'internal',
            'nama' => 'Staf Biasa',
            'divisi' => 'P2M',
            'jabatan' => 'Staf Pelaksana',
            'no_telp' => '081200000013',
            'jenis_kelamin' => 'P',
            'signature_path' => 'events/test/s3.png',
        ]);

        $kasubbag = Attendee::create([
            'event_id' => $event->id,
            'kategori_instansi' => 'internal',
            'nama' => 'Pejabat Kasubbag',
            'divisi' => 'Sub Bagian Umum',
            'jabatan' => 'Kasubbag Umum',
            'no_telp' => '081200000014',
            'jenis_kelamin' => 'P',
            'signature_path' => 'events/test/s4.png',
        ]);

        $kepala = Attendee::create([
            'event_id' => $event->id,
            'kategori_instansi' => 'internal',
            'nama' => 'Pimpinan Kepala',
            'divisi' => 'Pimpinan',
            'jabatan' => 'Kepala BNN Kota Surabaya',
            'no_telp' => '081200000015',
            'jenis_kelamin' => 'L',
            'signature_path' => 'events/test/s5.png',
        ]);

        // 1. Cek urutan di rekap()
        $resRekap = $this->actingAs($admin)->get(route('admin.events.rekap', $event));
        $resRekap->assertOk();
        $rekapAttendees = $resRekap->viewData('attendees')->values();
        $this->assertEquals([
            $kepala->id,
            $kasubbag->id,
            $staf->id,
            $eksternal->id,
            $unknown->id,
        ], $rekapAttendees->pluck('id')->all());

        // 2. Cek urutan di export() CSV
        $resCsv = $this->actingAs($admin)->get(route('admin.events.export', $event));
        $resCsv->assertOk();
        $csvContent = $resCsv->streamedContent();
        $lines = array_values(array_filter(explode("\n", trim($csvContent))));
        $this->assertCount(6, $lines); // 1 header + 5 peserta
        $this->assertStringContainsString('Pimpinan Kepala', $lines[1]);
        $this->assertStringContainsString('Pejabat Kasubbag', $lines[2]);
        $this->assertStringContainsString('Staf Biasa', $lines[3]);
        $this->assertStringContainsString('Tamu Eksternal', $lines[4]);
        $this->assertStringContainsString('Peserta Unknown', $lines[5]);
        $this->assertDatabaseHas('activity_logs', ['activity' => 'export']);
    }

    public function test_toggle_event_records_activity_log(): void
    {
        $admin = User::factory()->create();

        $event = Event::create([
            'slug' => 'rapat-toggle-log',
            'title' => 'Rapat Toggle Log',
            'event_date' => now()->toDateString(),
            'is_active' => true,
        ]);

        $res = $this->actingAs($admin)->patch(route('admin.events.toggle', $event));
        $res->assertSessionHas('ok');
        $this->assertFalse($event->fresh()->is_active);
        $this->assertDatabaseHas('activity_logs', [
            'activity' => 'update_event',
        ]);
    }

    public function test_store_attendance_ignores_tampered_employee_id(): void
    {
        Storage::fake('local');

        $event = Event::create([
            'slug' => 'rapat-tamper-emp',
            'title' => 'Rapat Tamper Employee ID',
            'event_date' => now()->toDateString(),
            'is_active' => true,
            'tipe_rapat' => 'internal',
        ]);

        $employee = Employee::create([
            'nama_lengkap' => 'Pegawai Asli',
            'jabatan' => 'Staf',
            'divisi' => 'Umum',
            'jenis_kelamin' => 'L',
            'is_active' => true,
        ]);

        $pngBase64 = 'data:image/png;base64,iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==';

        $res = $this->withSession([
            'absen_ok.' . $event->slug => time(),
        ])->post(route('absen.store', $event->slug), [
            'employee_id' => $employee->id,
            'kategori_instansi' => 'internal',
            'nama' => 'Orang Lain',
            'divisi' => 'P2M',
            'jabatan' => 'Staf',
            'no_telp' => '+6281234567891',
            'jenis_kelamin' => 'L',
            'signature' => $pngBase64,
        ]);

        $res->assertRedirect(route('absen.success', $event->slug));
        $this->assertDatabaseHas('attendees', [
            'event_id' => $event->id,
            'nama' => 'Orang Lain',
            'no_telp' => '6281234567891',
            'employee_id' => null,
        ]);
    }

    public function test_phone_formats_are_normalized_to_canonical_62(): void
    {
        Storage::fake('local');

        $event = Event::create([
            'slug' => 'rapat-phone-rule',
            'title' => 'Rapat Phone Rule',
            'event_date' => now()->toDateString(),
            'is_active' => true,
            'tipe_rapat' => 'internal',
        ]);

        $pngBase64 = 'data:image/png;base64,iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==';

        // 1. Awalan 0 (format lokal) diterima dan dinormalisasi ke 62...
        $resZero = $this->withSession([
            'absen_ok.' . $event->slug => time(),
        ])->post(route('absen.store', $event->slug), [
            'kategori_instansi' => 'internal',
            'nama' => 'Peserta Nol',
            'divisi' => 'P2M',
            'jabatan' => 'Staf',
            'no_telp' => '081234567890',
            'jenis_kelamin' => 'L',
            'signature' => $pngBase64,
        ]);
        $resZero->assertRedirect(route('absen.success', $event->slug));
        $this->assertDatabaseHas('attendees', [
            'event_id' => $event->id,
            'nama' => 'Peserta Nol',
            'no_telp' => '6281234567890',
        ]);

        // 2. Awalan 62 tanpa '+' juga diterima sebagai format kanonis yang sama
        $resNoPlus = $this->withSession([
            'absen_ok.' . $event->slug => time(),
        ])->post(route('absen.store', $event->slug), [
            'kategori_instansi' => 'internal',
            'nama' => 'Peserta Tanpa Plus',
            'divisi' => 'P2M',
            'jabatan' => 'Staf',
            'no_telp' => '6281234567891',
            'jenis_kelamin' => 'L',
            'signature' => $pngBase64,
        ]);
        $resNoPlus->assertRedirect(route('absen.success', $event->slug));
        $this->assertDatabaseHas('attendees', [
            'event_id' => $event->id,
            'nama' => 'Peserta Tanpa Plus',
            'no_telp' => '6281234567891',
        ]);

        // 3. Awalan +62 diterima dan dinormalisasi ke 62...
        $resValid = $this->withSession([
            'absen_ok.' . $event->slug => time(),
        ])->post(route('absen.store', $event->slug), [
            'kategori_instansi' => 'internal',
            'nama' => 'Peserta Valid',
            'divisi' => 'P2M',
            'jabatan' => 'Staf',
            'no_telp' => '+6281234567892',
            'jenis_kelamin' => 'L',
            'signature' => $pngBase64,
        ]);
        $resValid->assertRedirect(route('absen.success', $event->slug));
        $this->assertDatabaseHas('attendees', [
            'event_id' => $event->id,
            'nama' => 'Peserta Valid',
            'no_telp' => '6281234567892',
        ]);
    }

    public function test_security_headers_are_present(): void
    {
        $res = $this->get(route('login'));
        $res->assertOk()
            ->assertHeader('X-Frame-Options', 'SAMEORIGIN')
            ->assertHeader('X-Content-Type-Options', 'nosniff')
            ->assertHeader('Referrer-Policy', 'strict-origin-when-cross-origin');
    }
}

