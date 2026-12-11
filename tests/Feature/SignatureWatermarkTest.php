<?php

namespace Tests\Feature;

use App\Models\ActivityLog;
use App\Models\Attendee;
use App\Models\Event;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class SignatureWatermarkTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private Event $event;

    private Attendee $attendee;

    private string $originalPng;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');
        $this->admin = User::factory()->create([
            'email' => 'admin@rapatku.local',
            'role' => 'superadmin',
        ]);
        $this->event = Event::create([
            'slug' => 'rapat-watermark-test',
            'title' => 'Rapat Watermark Test',
            'event_date' => '2026-12-11',
            'is_active' => true,
        ]);

        $this->originalPng = $this->makeSignaturePng();
        Storage::disk('local')->put('events/test/signatures/peserta.png', $this->originalPng);

        $this->attendee = Attendee::create([
            'event_id' => $this->event->id,
            'kategori_instansi' => 'internal',
            'nama' => 'Peserta Watermark',
            'jabatan' => 'Staf',
            'divisi' => 'Umum',
            'no_telp' => '6281234567890',
            'jenis_kelamin' => 'L',
            'signature_path' => 'events/test/signatures/peserta.png',
        ]);
    }

    public function test_signature_preview_is_watermarked_png_with_no_store_headers(): void
    {
        $response = $this->actingAs($this->admin)
            ->get(route('admin.attendees.signature', $this->attendee));

        $response->assertOk()
            ->assertHeader('content-type', 'image/png')
            ->assertHeader('x-content-type-options', 'nosniff');

        $this->assertStringContainsString(
            'no-store',
            (string) $response->headers->get('cache-control')
        );
        $this->assertNotSame($this->originalPng, $response->getContent());
        $this->assertStringStartsWith("\x89PNG\r\n\x1a\n", $response->getContent());

        $image = imagecreatefromstring($response->getContent());
        $this->assertNotFalse($image);
        $this->assertSame(640, imagesx($image));
        $this->assertSame(240, imagesy($image));

        // File asli di storage tidak ikut berubah untuk ekspor resmi.
        $this->assertSame(
            $this->originalPng,
            Storage::disk('local')->get('events/test/signatures/peserta.png')
        );
    }

    public function test_opening_signature_preview_is_recorded_in_activity_log(): void
    {
        $this->actingAs($this->admin)
            ->get(route('admin.attendees.signature', [$this->attendee, 'preview' => 1]))
            ->assertOk();

        $this->assertDatabaseHas('activity_logs', [
            'user_id' => $this->admin->id,
            'activity' => 'view_signature',
        ]);
        $this->assertSame(
            'Lihat Tanda Tangan',
            ActivityLog::where('activity', 'view_signature')->firstOrFail()->activity_label
        );
    }

    public function test_event_detail_uses_watermark_preview_modal(): void
    {
        $this->actingAs($this->admin)
            ->get(route('admin.events.show', $this->event))
            ->assertOk()
            ->assertSee('modalPreviewSignature')
            ->assertSee('Pratinjau Tanda Tangan')
            ->assertSee('Watermark sedang')
            ->assertDontSee('Lihat Tanda Tangan Penuh');
    }

    public function test_guest_cannot_access_signature_preview(): void
    {
        $this->get(route('admin.attendees.signature', $this->attendee))
            ->assertRedirect(route('login'));
    }

    private function makeSignaturePng(): string
    {
        $image = imagecreatetruecolor(640, 240);
        $white = imagecolorallocate($image, 255, 255, 255);
        $black = imagecolorallocate($image, 17, 24, 39);

        imagefilledrectangle($image, 0, 0, 640, 240, $white);
        imagesetthickness($image, 5);
        imageline($image, 80, 160, 190, 70, $black);
        imageline($image, 190, 70, 270, 150, $black);
        imageline($image, 270, 150, 390, 65, $black);
        imageline($image, 390, 65, 540, 145, $black);

        ob_start();
        imagepng($image);
        $png = ob_get_clean();

        $this->assertIsString($png);

        return $png;
    }
}
