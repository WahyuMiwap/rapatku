<?php

namespace Tests\Feature;

use App\Models\Attendee;
use App\Models\Event;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class YearlyRecapExportTest extends TestCase
{
    use RefreshDatabase;

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_reminder_banner_shows_only_on_days_1_to_7_and_suggests_previous_year_in_january(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);

        // Tanggal 3 Januari 2026 -> muncul banner dan menyarankan Tahun 2025
        Carbon::setTestNow(Carbon::create(2026, 1, 3, 9, 0, 0));
        $resJan = $this->actingAs($admin)->get(route('admin.dashboard'));
        $resJan->assertOk()
            ->assertSee('Pengingat Awal Bulan: Unduh Rekapan 1 Tahun')
            ->assertSee('Unduh Rekap 2025');

        // Tanggal 15 Maret 2026 -> di luar tgl 1-7, banner tidak muncul
        Carbon::setTestNow(Carbon::create(2026, 3, 15, 9, 0, 0));
        $resMid = $this->actingAs($admin)->get(route('admin.dashboard'));
        $resMid->assertOk()
            ->assertDontSee('Pengingat Awal Bulan: Unduh Rekapan 1 Tahun');
    }

    public function test_admin_can_dismiss_monthly_reminder_for_current_month(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        Carbon::setTestNow(Carbon::create(2026, 5, 2, 10, 0, 0));

        $this->actingAs($admin)->get(route('admin.dashboard'))
            ->assertOk()
            ->assertSee('Pengingat Awal Bulan: Unduh Rekapan 1 Tahun');

        $this->actingAs($admin)->post(route('admin.events.yearly-reminder.dismiss'))
            ->assertSessionHas('ok');

        $this->actingAs($admin)->get(route('admin.dashboard'))
            ->assertOk()
            ->assertDontSee('Pengingat Awal Bulan: Unduh Rekapan 1 Tahun');
    }

    public function test_admin_can_export_yearly_excel_for_calendar_year_and_last_12_months(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        Carbon::setTestNow(Carbon::create(2026, 6, 4, 10, 0, 0));

        $event = Event::create([
            'slug' => 'rapat-tahunan-uji',
            'title' => 'Rapat Tahunan Uji',
            'event_date' => '2026-04-10',
            'category' => 'P2M',
            'tipe_rapat' => 'internal',
            'is_active' => false,
        ]);

        Attendee::create([
            'event_id' => $event->id,
            'kategori_instansi' => 'internal',
            'nama' => 'Budi Santoso',
            'jabatan' => 'Staf',
            'divisi' => 'P2M',
            'no_telp' => '6281234567890',
            'jenis_kelamin' => 'L',
            'signature_path' => 'events/rapat-tahunan-uji/signatures/dummy.png',
        ]);

        // 1. Export per tahun kalender
        $resYear = $this->actingAs($admin)->get(route('admin.events.export-yearly', [
            'scope' => 'calendar_year',
            'year' => 2026,
        ]));
        $resYear->assertOk()
            ->assertHeader('content-type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');

        // Verifikasi nomor telepon tersimpan sebagai teks (bukan float/desimal ilmiah) pada Sheet Detail Peserta
        $tmpXlsx = tempnam(sys_get_temp_dir(), 'yearly_test_') . '.xlsx';
        file_put_contents($tmpXlsx, $resYear->streamedContent());
        $loaded = \PhpOffice\PhpSpreadsheet\IOFactory::load($tmpXlsx);
        $detailSheet = $loaded->getSheetByName('Detail Peserta');
        $this->assertNotNull($detailSheet);
        $phoneCell = $detailSheet->getCell('I5');
        $this->assertSame(\PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_STRING, $phoneCell->getDataType());
        $this->assertSame('6281234567890', (string) $phoneCell->getValue());
        @unlink($tmpXlsx);

        // Setelah download, banner bulan ini otomatis hilang & tercatat di ActivityLog
        $this->actingAs($admin)->get(route('admin.dashboard'))
            ->assertOk()
            ->assertDontSee('Pengingat Awal Bulan: Unduh Rekapan 1 Tahun');
        $this->assertDatabaseHas('activity_logs', ['activity' => 'export']);

        // 2. Export 12 bulan terakhir (rolling)
        $resRolling = $this->actingAs($admin)->get(route('admin.events.export-yearly', [
            'scope' => 'last_12_months',
        ]));
        $resRolling->assertOk()
            ->assertHeader('content-type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');

        // 3. Guest ditolak (redirect login)
        auth()->logout();
        $this->get(route('admin.events.export-yearly'))->assertRedirect(route('login'));
    }
}

