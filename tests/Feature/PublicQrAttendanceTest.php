<?php

namespace Tests\Feature;

use App\Models\Employee;
use App\Models\Event;
use App\Services\QrTokenService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class PublicQrAttendanceTest extends TestCase
{
    use RefreshDatabase;

    private const SIGNATURE = 'data:image/png;base64,iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+aFJcAAAAASUVORK5CYII=';

    public function test_valid_qr_opens_the_form_and_grants_session_access(): void
    {
        $event = $this->createEvent();

        $this->get($this->qrUrl($event))
            ->assertOk()
            ->assertViewIs('attendance.form')
            ->assertSee($event->title)
            ->assertSessionHas('absen_ok.'.$event->slug);
    }

    public function test_invalid_qr_does_not_grant_session_access(): void
    {
        $event = $this->createEvent();
        $url = $this->qrUrl($event);

        $this->get($url.'x')
            ->assertOk()
            ->assertViewIs('attendance.expired')
            ->assertSessionMissing('absen_ok.'.$event->slug);
    }

    public function test_qr_is_rejected_after_its_cached_token_expires(): void
    {
        $event = $this->createEvent();
        $event->update(['auto_close_at' => now()->addHours(72)]);
        $url = $this->qrUrl($event);

        // The token cache retains entries for 48 hours. Carbon advances the cache clock.
        $this->travel(49)->hours(function () use ($event, $url) {
            $this->get($url)
                ->assertOk()
                ->assertViewIs('attendance.expired')
                ->assertSessionMissing('absen_ok.'.$event->slug);
        });
    }

    public function test_closed_meeting_rejects_the_form_and_submission_after_a_valid_scan(): void
    {
        $event = $this->createEvent();
        $url = $this->qrUrl($event);
        $this->get($url)->assertViewIs('attendance.form');
        $event->update(['is_active' => false]);

        $this->get($url)
            ->assertForbidden()
            ->assertViewIs('attendance.closed');

        $this->post(route('absen.store', $event->slug), $this->payload())
            ->assertForbidden()
            ->assertViewIs('attendance.closed');

        $this->assertDatabaseCount('attendees', 0);
    }

    public function test_employee_search_returns_only_matching_employee_data(): void
    {
        $event = $this->createEvent();
        $employee = Employee::create([
            'nama_lengkap' => 'Budi Santoso',
            'jabatan' => 'Analis',
            'divisi' => 'Umum',
            'jenis_kelamin' => 'L',
        ]);
        Employee::create([
            'nama_lengkap' => 'Siti Rahma',
            'jabatan' => 'Penyuluh',
            'divisi' => 'P2M',
            'jenis_kelamin' => 'P',
        ]);

        $this->get($this->qrUrl($event))
            ->assertOk()
            ->assertSessionHas('absen_ok.'.$event->slug);

        $this->getJson(route('absen.pegawai.search', ['slug' => $event->slug, 'q' => 'Santoso']))
            ->assertOk()
            ->assertExactJson([
                'employees' => [[
                    'id' => $employee->id,
                    'nama_lengkap' => 'Budi Santoso',
                    'jabatan' => 'Analis',
                    'divisi' => 'Umum',
                    'jenis_kelamin' => 'L',
                ]],
            ]);
    }

    public function test_submit_saves_attendance_and_signature_then_renders_success_page(): void
    {
        $disk = Storage::fake('local');
        $event = $this->createEvent();
        $this->get($this->qrUrl($event))->assertViewIs('attendance.form');
        $payload = $this->payload();
        $successUrl = route('absen.success', $event->slug);

        $this->post(route('absen.store', $event->slug), $payload)
            ->assertRedirect($successUrl)
            ->assertSessionMissing('absen_ok.'.$event->slug);

        $this->assertDatabaseCount('attendees', 1);
        $attendee = $event->attendees()->firstOrFail();
        $this->assertDatabaseHas('attendees', [
            'event_id' => $event->id,
            'kategori_instansi' => $payload['kategori_instansi'],
            'nama' => $payload['nama'],
            'divisi' => $payload['divisi'],
            'jabatan' => $payload['jabatan'],
            'no_telp' => '6281234567890',
            'jenis_kelamin' => $payload['jenis_kelamin'],
        ]);
        $disk->assertExists($attendee->signature_path);
        $this->assertSame(base64_decode(explode(',', self::SIGNATURE, 2)[1]), $disk->get($attendee->signature_path));

        $this->get($successUrl)
            ->assertOk()
            ->assertViewIs('attendance.success')
            ->assertSee('Kehadiran tercatat')
            ->assertSee($event->title);
    }

    public function test_empty_required_fields_fail_validation(): void
    {
        $event = $this->createEvent();
        $url = $this->qrUrl($event);
        $this->get($url)->assertViewIs('attendance.form');

        $this->from($url)->post(route('absen.store', $event->slug), ['no_telp' => '+6281234567890'])
            ->assertRedirect($url)
            ->assertSessionHasErrors(['kategori_instansi', 'nama', 'jabatan', 'jenis_kelamin', 'signature'])
            ->assertSessionDoesntHaveErrors('no_telp');

        $this->assertDatabaseCount('attendees', 0);
    }

    public function test_empty_phone_is_rejected_and_local_format_is_normalized(): void
    {
        Storage::fake('local');
        $event = $this->createEvent();
        $url = $this->qrUrl($event);
        $submitUrl = route('absen.store', $event->slug);
        $this->get($url)->assertViewIs('attendance.form');

        // Nomor kosong tetap ditolak.
        $this->from($url)->post($submitUrl, array_replace($this->payload(), ['no_telp' => '']))
            ->assertRedirect($url)
            ->assertSessionHasErrors('no_telp');

        $this->assertDatabaseCount('attendees', 0);

        // Format lokal 08xx diterima dan dinormalisasi ke kanonis 628xxx
        // (desain prefix +62 terkunci, normalisasi kanonis di normalizePhone()).
        $this->from($url)->post($submitUrl, array_replace($this->payload(), ['no_telp' => '081234567890']))
            ->assertRedirect(route('absen.success', $event->slug));

        $this->assertDatabaseHas('attendees', [
            'event_id' => $event->id,
            'no_telp' => '6281234567890',
        ]);
    }

    public function test_duplicate_phone_for_the_same_meeting_is_rejected_after_rescan(): void
    {
        $disk = Storage::fake('local');
        $event = $this->createEvent();
        $url = $this->qrUrl($event);
        $submitUrl = route('absen.store', $event->slug);
        $payload = $this->payload();

        $this->get($url)->assertViewIs('attendance.form');
        $this->post($submitUrl, $payload)->assertRedirect(route('absen.success', $event->slug));
        $originalSignature = $event->attendees()->firstOrFail()->signature_path;

        $this->get($url)->assertViewIs('attendance.form');
        $this->from($url)->post($submitUrl, array_replace($payload, ['no_telp' => '+6281234567890']))
            ->assertRedirect($url)
            ->assertSessionHasErrors(['no_telp' => 'Nomor ini sudah tercatat hadir.']);

        $this->assertDatabaseCount('attendees', 1);
        $this->assertSame([$originalSignature], $disk->allFiles());
    }

    private function createEvent(): Event
    {
        return Event::create([
            'slug' => 'rapat-koordinasi',
            'title' => 'Rapat Koordinasi',
            'event_date' => '2026-11-25',
            'tipe_rapat' => 'internal',
            'is_active' => true,
        ]);
    }

    private function qrUrl(Event $event): string
    {
        return route('absen.create', [
            'slug' => $event->slug,
            't' => app(QrTokenService::class)->currentToken($event),
        ]);
    }

    private function payload(): array
    {
        return [
            'kategori_instansi' => 'internal',
            'nama' => 'Budi Santoso',
            'divisi' => 'Umum',
            'jabatan' => 'Analis',
            'no_telp' => '+62 812-3456-7890',
            'jenis_kelamin' => 'L',
            'signature' => self::SIGNATURE,
        ];
    }
}
