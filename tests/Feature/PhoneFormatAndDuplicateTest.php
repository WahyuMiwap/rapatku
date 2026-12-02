<?php

namespace Tests\Feature;

use App\Models\Event;
use App\Services\QrTokenService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class PhoneFormatAndDuplicateTest extends TestCase
{
    use RefreshDatabase;

    private const SIGNATURE = 'data:image/png;base64,iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==';

    public function test_cross_format_phone_numbers_are_detected_as_duplicate_in_same_event(): void
    {
        Storage::fake('local');

        $event = Event::create([
            'slug' => 'rapat-cross-format-phone',
            'title' => 'Rapat Cross Format Phone',
            'event_date' => now()->toDateString(),
            'is_active' => true,
            'tipe_rapat' => 'internal',
        ]);

        // 1. Peserta absen dengan format 08xx
        $res1 = $this->withSession([
            'absen_ok.' . $event->slug => time(),
        ])->post(route('absen.store', $event->slug), [
            'kategori_instansi' => 'internal',
            'nama' => 'Peserta Pertama',
            'divisi' => 'Umum',
            'jabatan' => 'Staf',
            'no_telp' => '0813-5884-5236',
            'jenis_kelamin' => 'L',
            'signature' => self::SIGNATURE,
        ]);

        $res1->assertRedirect(route('absen.success', $event->slug));
        $this->assertDatabaseHas('attendees', [
            'event_id' => $event->id,
            'no_telp' => '6281358845236',
        ]);

        // 2. Absen lagi di event yang sama dengan format +62xx -> ditolak sebagai duplikat
        $res2 = $this->withSession([
            'absen_ok.' . $event->slug => time(),
        ])->post(route('absen.store', $event->slug), [
            'kategori_instansi' => 'internal',
            'nama' => 'Peserta Kedua',
            'divisi' => 'Umum',
            'jabatan' => 'Staf',
            'no_telp' => '+62 813 5884 5236',
            'jenis_kelamin' => 'P',
            'signature' => self::SIGNATURE,
        ]);

        $res2->assertSessionHasErrors([
            'no_telp' => 'Nomor ini sudah tercatat hadir.',
        ]);
        $this->assertDatabaseCount('attendees', 1);
    }

    public function test_short_or_non_mobile_phone_numbers_are_rejected_with_friendly_message(): void
    {
        Storage::fake('local');

        $event = Event::create([
            'slug' => 'rapat-invalid-phone',
            'title' => 'Rapat Invalid Phone',
            'event_date' => now()->toDateString(),
            'is_active' => true,
            'tipe_rapat' => 'internal',
        ]);

        $invalidPhones = [
            '8123456',         // terlalu pendek (628123456 = 9 digit)
            '71234567890',     // tidak diawali 8 setelah 62
            '02112345678',     // nomor telepon rumah, bukan 08xx
        ];

        foreach ($invalidPhones as $phone) {
            $res = $this->withSession([
                'absen_ok.' . $event->slug => time(),
            ])->post(route('absen.store', $event->slug), [
                'kategori_instansi' => 'internal',
                'nama' => 'Peserta Uji',
                'divisi' => 'Umum',
                'jabatan' => 'Staf',
                'no_telp' => $phone,
                'jenis_kelamin' => 'L',
                'signature' => self::SIGNATURE,
            ]);

            $res->assertSessionHasErrors([
                'no_telp' => 'Nomor HP/WA tidak valid, periksa kembali digitnya.',
            ]);
        }

        $this->assertDatabaseCount('attendees', 0);
    }

    public function test_attendance_form_renders_locked_plus_62_prefix(): void
    {
        $event = Event::create([
            'slug' => 'rapat-form-prefix',
            'title' => 'Rapat Form Prefix',
            'event_date' => now()->toDateString(),
            'is_active' => true,
            'tipe_rapat' => 'internal',
        ]);

        $token = app(QrTokenService::class)->currentToken($event);
        $res = $this->get(route('absen.create', ['slug' => $event->slug, 't' => $token]));

        $res->assertOk()
            ->assertSee('>+62</span>', false)
            ->assertSee('placeholder="813-xxxx-xxxx"', false)
            ->assertSee('autocomplete="tel-national"', false);
    }
}

