<?php

namespace Tests\Feature;

use App\Models\AnnualArchive;
use App\Models\Attendee;
use App\Models\Event;
use App\Models\EventPhoto;
use App\Models\User;
use App\Services\AnnualArchiveService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;
use ZipArchive;

class AnnualArchiveTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private Event $oldEvent;

    private Event $currentEvent;

    private Attendee $attendee;

    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow('2026-12-11 07:00:00');
        Storage::fake('local');
        Storage::fake('public');

        $this->admin = User::factory()->create([
            'email' => 'admin@rapatku.local',
            'role' => 'superadmin',
        ]);

        $this->oldEvent = Event::create([
            'slug' => 'rapat-lama-2025',
            'title' => 'Rapat Lama 2025',
            'event_date' => '2025-06-15',
            'category' => 'Umum',
            'tipe_rapat' => 'internal',
            'is_active' => false,
            'nama_penandatangan' => 'Penandatangan Contoh',
            'jabatan_penandatangan' => 'Kepala',
            'nip_penandatangan' => '123456',
        ]);
        $this->currentEvent = Event::create([
            'slug' => 'rapat-baru-2026',
            'title' => 'Rapat Baru 2026',
            'event_date' => '2026-06-15',
            'category' => 'Umum',
            'tipe_rapat' => 'internal',
            'is_active' => false,
        ]);

        Storage::disk('local')->put(
            'events/rapat-lama-2025/signatures/peserta.png',
            $this->makePng(320, 120)
        );
        Storage::disk('public')->put(
            'events/rapat-lama-2025/photos/dokumentasi.png',
            $this->makePng(640, 400)
        );

        $this->attendee = Attendee::create([
            'event_id' => $this->oldEvent->id,
            'kategori_instansi' => 'internal',
            'nama' => 'Peserta Lama',
            'jabatan' => 'Staf',
            'divisi' => 'Umum',
            'no_telp' => '6281234567890',
            'jenis_kelamin' => 'L',
            'signature_path' => 'events/rapat-lama-2025/signatures/peserta.png',
        ]);

        EventPhoto::create([
            'event_id' => $this->oldEvent->id,
            'path' => 'events/rapat-lama-2025/photos/dokumentasi.png',
            'original_name' => 'dokumentasi.png',
            'size' => 1234,
            'mime_type' => 'image/png',
            'sort_order' => 1,
        ]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    public function test_dashboard_shows_previous_year_archive_notification(): void
    {
        $this->actingAs($this->admin)
            ->get(route('admin.dashboard'))
            ->assertOk()
            ->assertSee('Notifikasi Arsip Tahunan')
            ->assertSee('Arsip 2025 siap diunduh')
            ->assertSee('Rapat Lama 2025')
            ->assertSee('Rapat Baru 2026');

        $this->assertDatabaseHas('annual_archives', [
            'year' => 2025,
            'status' => AnnualArchive::STATUS_READY,
            'event_count' => 1,
            'attendee_count' => 1,
        ]);
        $this->assertDatabaseMissing('annual_archives', ['year' => 2026]);
    }

    public function test_archive_zip_embeds_signatures_in_pdf_without_separate_image_files(): void
    {
        $response = $this->actingAs($this->admin)
            ->get(route('admin.archives.download', 2025));

        $response->assertOk();
        $zipPath = $response->baseResponse->getFile()->getPathname();
        $zip = new ZipArchive;
        $this->assertTrue($zip->open($zipPath));

        $names = [];
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $names[] = $zip->getNameIndex($i);
        }

        $pdfName = collect($names)->first(fn (string $name) => str_ends_with($name, 'rekap-daftar-hadir.pdf'));
        $csvName = collect($names)->first(fn (string $name) => str_ends_with($name, 'data-peserta.csv'));

        $this->assertNotNull($pdfName);
        $this->assertNotNull($csvName);
        $this->assertContains('manifest-arsip.json', $names);
        $this->assertContains('BACA-SAYA.txt', $names);

        foreach ($names as $name) {
            $this->assertDoesNotMatchRegularExpression('/\.(png|jpe?g|webp)$/i', $name);
        }

        $pdf = $zip->getFromName($pdfName);
        $this->assertStringStartsWith('%PDF-', $pdf);
        $this->assertStringContainsString('/Subtype /Image', $pdf);
        $this->assertStringContainsString('Peserta Lama', $zip->getFromName($csvName));
        $zip->close();

        $archive = AnnualArchive::where('year', 2025)->firstOrFail();
        $this->assertSame(AnnualArchive::STATUS_DOWNLOADED, $archive->status);
        $this->assertNotEmpty($archive->checksum);
        $this->assertDatabaseHas('activity_logs', [
            'user_id' => $this->admin->id,
            'activity' => 'archive_download',
        ]);
    }

    public function test_archive_must_be_downloaded_and_confirmed_before_grace_period(): void
    {
        $this->actingAs($this->admin)
            ->post(route('admin.archives.confirm', 2025), [
                'archive_checked' => '1',
                'confirmation_year' => 2025,
            ])
            ->assertSessionHas('error');

        $this->assertNull($this->oldEvent->fresh()->archived_at);

        $this->actingAs($this->admin)
            ->get(route('admin.archives.download', 2025))
            ->assertOk();

        $this->actingAs($this->admin)
            ->post(route('admin.archives.confirm', 2025), [
                'archive_checked' => '1',
                'confirmation_year' => 2024,
            ])
            ->assertSessionHasErrors('confirmation_year');

        $this->actingAs($this->admin)
            ->post(route('admin.archives.confirm', 2025), [
                'archive_checked' => '1',
                'confirmation_year' => 2025,
            ])
            ->assertSessionHas('ok');

        $this->assertNotNull($this->oldEvent->fresh()->archived_at);
        $this->assertDatabaseHas('annual_archives', [
            'year' => 2025,
            'status' => AnnualArchive::STATUS_CONFIRMED,
        ]);

        $this->actingAs($this->admin)
            ->get(route('admin.dashboard'))
            ->assertOk()
            ->assertSee('dalam masa tenggang penghapusan')
            ->assertDontSee('Rapat Lama 2025')
            ->assertSee('Rapat Baru 2026');
    }

    public function test_confirmed_archive_can_be_restored_during_grace_period(): void
    {
        $this->downloadAndConfirm();

        $this->actingAs($this->admin)
            ->post(route('admin.archives.restore', 2025))
            ->assertSessionHas('ok');

        $this->assertNull($this->oldEvent->fresh()->archived_at);
        $this->assertDatabaseHas('annual_archives', [
            'year' => 2025,
            'status' => AnnualArchive::STATUS_DOWNLOADED,
            'purge_after' => null,
        ]);
    }

    public function test_archive_is_permanently_deleted_after_grace_period(): void
    {
        $this->downloadAndConfirm();
        Carbon::setTestNow(now()->addDays(AnnualArchiveService::GRACE_DAYS + 1));

        $purged = app(AnnualArchiveService::class)->purgeDue();

        $this->assertSame(1, $purged);
        $this->assertDatabaseMissing('events', ['id' => $this->oldEvent->id]);
        $this->assertDatabaseMissing('attendees', ['id' => $this->attendee->id]);
        $this->assertDatabaseHas('events', ['id' => $this->currentEvent->id]);
        $this->assertDatabaseHas('annual_archives', [
            'year' => 2025,
            'status' => AnnualArchive::STATUS_PURGED,
        ]);
        Storage::disk('local')->assertMissing('events/rapat-lama-2025/signatures/peserta.png');
        Storage::disk('public')->assertMissing('events/rapat-lama-2025/photos/dokumentasi.png');
    }

    public function test_guest_cannot_access_annual_archives(): void
    {
        $this->get(route('admin.archives.index'))
            ->assertRedirect(route('login'));
    }

    private function downloadAndConfirm(): void
    {
        $this->actingAs($this->admin)
            ->get(route('admin.archives.download', 2025))
            ->assertOk();

        $this->actingAs($this->admin)
            ->post(route('admin.archives.confirm', 2025), [
                'archive_checked' => '1',
                'confirmation_year' => 2025,
            ])
            ->assertSessionHas('ok');
    }

    private function makePng(int $width, int $height): string
    {
        $image = imagecreatetruecolor($width, $height);
        $white = imagecolorallocate($image, 255, 255, 255);
        $black = imagecolorallocate($image, 17, 24, 39);
        imagefilledrectangle($image, 0, 0, $width, $height, $white);
        imagesetthickness($image, 4);
        imageline($image, 20, $height - 20, (int) ($width / 2), 20, $black);
        imageline($image, (int) ($width / 2), 20, $width - 20, $height - 20, $black);

        ob_start();
        imagepng($image);
        $png = ob_get_clean();
        $this->assertIsString($png);

        return $png;
    }
}
