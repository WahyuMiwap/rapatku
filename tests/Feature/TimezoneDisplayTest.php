<?php

namespace Tests\Feature;

use App\Models\Attendee;
use App\Models\Event;
use App\Models\User;
use App\Support\LocalTime;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class TimezoneDisplayTest extends TestCase
{
    use RefreshDatabase;

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    public function test_utc_timestamp_is_displayed_as_wib(): void
    {
        $timestamp = Carbon::parse('2026-12-11 03:15:00', 'UTC');

        $this->assertSame('Asia/Jakarta', LocalTime::timezone());
        $this->assertSame('11/12 10:15', LocalTime::format($timestamp, 'd/m H:i'));
        $this->assertSame('03:15', $timestamp->format('H:i'));
    }

    public function test_attendance_time_is_wib_on_detail_page_and_csv_export(): void
    {
        $admin = User::factory()->create();
        $event = Event::create([
            'slug' => 'rapat-timezone-test',
            'title' => 'Rapat Timezone Test',
            'event_date' => '2026-12-11',
            'is_active' => true,
        ]);

        $attendee = new Attendee([
            'event_id' => $event->id,
            'kategori_instansi' => 'internal',
            'nama' => 'Peserta Timezone',
            'jabatan' => 'Staf',
            'divisi' => 'Umum',
            'no_telp' => '6281234567890',
            'jenis_kelamin' => 'L',
            'signature_path' => 'events/test/dummy.png',
        ]);
        $attendee->timestamps = false;
        $attendee->created_at = Carbon::parse('2026-12-11 03:15:00', 'UTC');
        $attendee->updated_at = $attendee->created_at;
        $attendee->save();

        $this->actingAs($admin)
            ->get(route('admin.events.show', $event))
            ->assertOk()
            ->assertSee('11/12 10:15')
            ->assertDontSee('11/12 03:15');

        $csv = $this->actingAs($admin)
            ->get(route('admin.events.export', $event))
            ->assertOk()
            ->streamedContent();

        $this->assertStringContainsString('2026-12-11 10:15', $csv);
        $this->assertStringNotContainsString('2026-12-11 03:15', $csv);
    }

    public function test_dashboard_date_status_uses_jakarta_date(): void
    {
        // 18:30 UTC = 01:30 WIB keesokan harinya.
        Carbon::setTestNow(Carbon::parse('2026-12-10 18:30:00', 'UTC'));

        $admin = User::factory()->create();
        Event::create([
            'slug' => 'rapat-kemarin-wib',
            'title' => 'Rapat Kemarin WIB',
            'event_date' => '2026-12-10',
            'is_active' => true,
        ]);
        Event::create([
            'slug' => 'rapat-hari-ini-wib',
            'title' => 'Rapat Hari Ini WIB',
            'event_date' => '2026-12-11',
            'is_active' => true,
        ]);

        $this->actingAs($admin)
            ->get(route('admin.dashboard', ['status' => 'done']))
            ->assertOk()
            ->assertSee('Rapat Kemarin WIB')
            ->assertDontSee('Rapat Hari Ini WIB');

        $this->actingAs($admin)
            ->get(route('admin.dashboard', ['status' => 'upcoming']))
            ->assertOk()
            ->assertSee('Rapat Hari Ini WIB')
            ->assertDontSee('Rapat Kemarin WIB');
    }
}
