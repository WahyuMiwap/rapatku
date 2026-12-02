<?php

namespace Tests\Feature;

use App\Models\Attendee;
use App\Models\Event;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ExcelAndZipExportTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
    }

    public function test_admin_can_export_excel_with_drawings(): void
    {
        $admin = User::factory()->create();
        $event = Event::create([
            'slug' => 'rapat-export-test',
            'title' => 'Rapat Export Test',
            'event_date' => now()->toDateString(),
            'is_active' => true,
        ]);

        $sigPath = "events/{$event->slug}/signatures/test1.png";
        // 1x1 transparent PNG
        $png = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==');
        Storage::disk('local')->put($sigPath, $png);

        Attendee::create([
            'event_id' => $event->id,
            'kategori_instansi' => 'internal',
            'nama' => 'Budi Santoso',
            'jabatan' => 'Penyidik',
            'divisi' => 'Pemberantasan',
            'no_telp' => '081234567890',
            'jenis_kelamin' => 'L',
            'signature_path' => $sigPath,
        ]);

        $res = $this->actingAs($admin)->get(route('admin.events.export-excel', $event));
        $res->assertOk();
        $res->assertHeader('content-type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
    }

    public function test_admin_can_export_excel_data_only(): void
    {
        $admin = User::factory()->create();
        $event = Event::create([
            'slug' => 'rapat-export-data-only',
            'title' => 'Rapat Export Data Only',
            'event_date' => now()->toDateString(),
            'is_active' => true,
        ]);

        Attendee::create([
            'event_id' => $event->id,
            'kategori_instansi' => 'internal',
            'nama' => 'Siti Rahmawati',
            'jabatan' => 'Dokter',
            'divisi' => 'Rehabilitasi',
            'no_telp' => '081298765432',
            'jenis_kelamin' => 'P',
            'signature_path' => 'events/test/dummy.png',
        ]);

        $res = $this->actingAs($admin)->get(route('admin.events.export-excel', [$event, 'mode' => 'data_only']));
        $res->assertOk();
        $res->assertHeader('content-type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
    }

    public function test_admin_can_export_signatures_zip(): void
    {
        $admin = User::factory()->create();
        $event = Event::create([
            'slug' => 'rapat-export-zip',
            'title' => 'Rapat Export Zip',
            'event_date' => now()->toDateString(),
            'is_active' => true,
        ]);

        $sigPath = "events/{$event->slug}/signatures/test_zip.png";
        $png = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==');
        Storage::disk('local')->put($sigPath, $png);

        Attendee::create([
            'event_id' => $event->id,
            'kategori_instansi' => 'internal',
            'nama' => 'Ahmad Fauzi, S.H.',
            'jabatan' => 'Katim Brantas',
            'divisi' => 'Pemberantasan',
            'no_telp' => '081211112222',
            'jenis_kelamin' => 'L',
            'signature_path' => $sigPath,
        ]);

        // Unduh ZIP oleh admin
        $res = $this->actingAs($admin)->get(route('admin.events.export-signatures-zip', $event));
        $res->assertOk();
        $res->assertHeader('content-type', 'application/zip');

        // Pastikan tamu / unauthenticated tidak bisa mengunduh ZIP tanda tangan
        auth()->logout();
        $guestRes = $this->get(route('admin.events.export-signatures-zip', $event));
        $guestRes->assertRedirect(route('login'));
    }
}

