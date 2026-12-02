<?php

namespace Tests\Feature;

use App\Models\Event;
use App\Models\User;
use App\Services\QrTokenService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

class AutoCloseEventTest extends TestCase
{
    use RefreshDatabase;

    public function test_event_auto_closes_after_24_hours_and_purges_qr_tokens_from_cache(): void
    {
        $qrService = app(QrTokenService::class);

        $event = Event::create([
            'slug' => 'rapat-auto-close',
            'title' => 'Rapat Auto Close',
            'event_date' => now()->toDateString(),
            'is_active' => true,
        ]);

        // Saat baru dibuat, auto_close_at harus ~24 jam ke depan
        $this->assertNotNull($event->auto_close_at);
        $this->assertTrue($event->auto_close_at->isFuture());

        // Generate token saat rapat masih buka
        $token = $qrService->currentToken($event);
        $this->assertNotEmpty($token);
        $this->assertTrue($qrService->isTokenValid($event, $token));
        $this->assertTrue(Cache::has("event:{$event->id}:token_current"));

        // Simulasikan sudah lewat 24 jam
        $event->update(['auto_close_at' => now()->subMinute()]);

        // Akses form absensi publik -> harus otomatis menutup rapat & kembalikan 403
        $res = $this->get(route('absen.create', ['slug' => $event->slug, 't' => $token]));
        $res->assertStatus(403);

        $this->assertFalse($event->fresh()->is_active);
        $this->assertFalse(Cache::has("event:{$event->id}:token_current"));
        $this->assertFalse(Cache::has("event:{$event->id}:token_prev"));
        $this->assertFalse(Cache::has("event:{$event->id}:token_prev2"));
        $this->assertFalse(Cache::has("event:{$event->id}:token_at"));
        $this->assertFalse($qrService->isTokenValid($event->fresh(), $token));
    }

    public function test_manual_close_invalidates_qr_tokens_and_blocks_caching_until_reopened(): void
    {
        $admin = User::factory()->create();
        $qrService = app(QrTokenService::class);

        $event = Event::create([
            'slug' => 'rapat-manual-close',
            'title' => 'Rapat Manual Close',
            'event_date' => now()->toDateString(),
            'is_active' => true,
        ]);

        $token = $qrService->currentToken($event);
        $this->assertTrue(Cache::has("event:{$event->id}:token_current"));

        // Admin menutup absen secara manual
        $this->actingAs($admin)->patch(route('admin.events.toggle', $event));
        $event->refresh();

        $this->assertFalse($event->is_active);
        $this->assertFalse(Cache::has("event:{$event->id}:token_current"));
        $this->assertFalse($qrService->isTokenValid($event, $token));

        // Memanggil display() / currentToken() saat tutup tidak boleh menyimpan token ke cache
        $this->actingAs($admin)->get(route('admin.events.display', $event))->assertOk();
        $this->assertSame('', $qrService->currentToken($event));
        $this->assertFalse(Cache::has("event:{$event->id}:token_current"));

        // Admin membuka kembali absen -> auto_close_at direset +24 jam dan token baru bisa dibuat
        $event->update(['auto_close_at' => now()->subHour()]);
        $this->actingAs($admin)->patch(route('admin.events.toggle', $event));
        $event->refresh();

        $this->assertTrue($event->is_active);
        $this->assertTrue($event->auto_close_at->isFuture());

        $newToken = $qrService->currentToken($event);
        $this->assertNotEmpty($newToken);
        $this->assertTrue(Cache::has("event:{$event->id}:token_current"));
        $this->assertTrue($qrService->isTokenValid($event, $newToken));
    }
}

