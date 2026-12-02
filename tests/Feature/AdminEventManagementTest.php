<?php

namespace Tests\Feature;

use App\Models\Event;
use App\Models\EventPhoto;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class AdminEventManagementTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->actingAs(User::factory()->create(['role' => 'admin']));
    }

    public function test_admin_can_create_an_event(): void
    {
        $data = [
            'title' => 'Rapat Koordinasi',
            'event_date' => now()->toDateString(),
            'category' => 'Umum',
            'tipe_rapat' => 'eksternal',
        ];
        $dashboard = route('admin.dashboard');

        $this->from($dashboard)->post(route('admin.events.store'), $data)
            ->assertRedirect($dashboard)
            ->assertSessionHas('ok', 'Rapat dibuat.');

        $this->assertDatabaseHas('events', [
            'title' => $data['title'],
            'category' => $data['category'],
            'tipe_rapat' => $data['tipe_rapat'],
            'slug' => 'rapat-koordinasi',
            'is_active' => true,
        ]);
        $event = Event::where('slug', 'rapat-koordinasi')->firstOrFail();
        $this->assertSame($data['event_date'], $event->event_date->toDateString());
    }

    public function test_admin_cannot_create_an_event_without_required_fields(): void
    {
        $dashboard = route('admin.dashboard');

        $this->from($dashboard)->post(route('admin.events.store'), [
            'title' => '',
            'event_date' => '',
        ])
            ->assertRedirect($dashboard)
            ->assertSessionHasErrors(['title', 'event_date']);

        $this->assertDatabaseCount('events', 0);
    }

    public function test_admin_can_close_and_reopen_an_event(): void
    {
        $event = $this->createEvent();
        $dashboard = route('admin.dashboard');
        $toggle = route('admin.events.toggle', $event);

        $this->from($dashboard)->patch($toggle)
            ->assertRedirect($dashboard)
            ->assertSessionHas('ok', 'Absen ditutup.');
        $this->assertDatabaseHas('events', ['id' => $event->id, 'is_active' => false]);

        $this->from($dashboard)->patch($toggle)
            ->assertRedirect($dashboard)
            ->assertSessionHas('ok', 'Absen dibuka.');
        $this->assertDatabaseHas('events', ['id' => $event->id, 'is_active' => true]);
    }

    public function test_admin_can_update_an_event_signatory_snapshot(): void
    {
        $event = $this->createEvent();
        $event->update(['nama_mengetahui' => 'Pejabat Lama']);
        $signatories = [
            'nama_mengetahui' => 'Dewi Lestari',
            'jabatan_mengetahui' => 'Kepala Kantor',
            'nip_mengetahui' => '198001012010012001',
            'nama_pembuat' => 'Rina Pratiwi',
            'jabatan_pembuat' => 'Staf Umum',
            'nip_pembuat' => '199001012020012002',
        ];

        $this->postJson(route('admin.events.signatory.update', $event), $signatories)
            ->assertOk()
            ->assertJson(['ok' => true, 'event' => $signatories]);

        $this->assertDatabaseHas('events', ['id' => $event->id] + $signatories);
    }

    public function test_admin_can_upload_a_documentation_photo(): void
    {
        Storage::fake('public');
        $event = $this->createEvent();
        $detail = route('admin.events.show', $event);
        $file = UploadedFile::fake()->image('doc.jpg');

        $this->from($detail)->post(route('admin.events.photos.store', $event), ['photo' => $file])
            ->assertRedirect($detail)
            ->assertSessionHas('ok', 'Foto berhasil diunggah.');

        $path = "events/{$event->slug}/photos/{$file->hashName()}";
        Storage::disk('public')->assertExists($path);
        $this->assertDatabaseHas('event_photos', [
            'event_id' => $event->id,
            'path' => $path,
            'original_name' => 'doc.jpg',
            'mime_type' => 'image/jpeg',
        ]);
    }

    public function test_admin_cannot_upload_an_oversized_documentation_photo(): void
    {
        Storage::fake('public');
        $event = $this->createEvent();
        $detail = route('admin.events.show', $event);
        $file = UploadedFile::fake()->image('doc.jpg')->size(3073);

        $this->from($detail)->post(route('admin.events.photos.store', $event), ['photo' => $file])
            ->assertRedirect($detail)
            ->assertSessionHasErrors(['photo' => 'Ukuran foto maksimal 3 MB.']);

        $this->assertDatabaseCount('event_photos', 0);
        Storage::disk('public')->assertDirectoryEmpty("events/{$event->slug}/photos");
    }

    public function test_admin_can_delete_a_documentation_photo(): void
    {
        Storage::fake('public');
        $event = $this->createEvent();
        $photo = $this->createPhoto($event);
        $detail = route('admin.events.show', $event);

        Storage::disk('public')->assertExists($photo->path);

        $this->from($detail)->delete(route('admin.events.photos.destroy', [$event, $photo]))
            ->assertRedirect($detail)
            ->assertSessionHas('ok', 'Foto dokumentasi berhasil dihapus.');

        $this->assertDatabaseMissing('event_photos', ['id' => $photo->id]);
        Storage::disk('public')->assertMissing($photo->path);
    }

    public function test_admin_can_delete_an_event_and_its_documentation_photo(): void
    {
        Storage::fake('local');
        Storage::fake('public');
        $event = $this->createEvent();
        $photo = $this->createPhoto($event);

        Storage::disk('public')->assertExists($photo->path);

        $this->delete(route('admin.events.destroy', $event))
            ->assertRedirect(route('admin.dashboard'))
            ->assertSessionHas('ok', 'Rapat dihapus.');

        $this->assertDatabaseMissing('events', ['id' => $event->id]);
        $this->assertDatabaseMissing('event_photos', ['id' => $photo->id]);
        Storage::disk('public')->assertMissing($photo->path);
    }

    public function test_admin_can_view_an_event_attendance_recap(): void
    {
        $event = $this->createEvent();
        $attendee = $event->attendees()->create([
            'kategori_instansi' => 'internal',
            'nama' => 'Budi Santoso',
            'jabatan' => 'Staf Umum',
            'divisi' => 'Umum',
            'no_telp' => '081234567890',
            'jenis_kelamin' => 'L',
            'signature_path' => "events/{$event->slug}/signatures/budi.png",
        ]);

        $this->get(route('admin.events.rekap', $event))
            ->assertOk()
            ->assertViewIs('admin.events.rekap')
            ->assertSeeText($event->title)
            ->assertSeeText($attendee->nama);
    }

    private function createEvent(): Event
    {
        return Event::create([
            'slug' => 'rapat-koordinasi',
            'title' => 'Rapat Koordinasi',
            'event_date' => now()->toDateString(),
            'is_active' => true,
        ]);
    }

    private function createPhoto(Event $event): EventPhoto
    {
        $file = UploadedFile::fake()->image('doc.jpg');

        return $event->photos()->create([
            'path' => $file->store("events/{$event->slug}/photos", 'public'),
            'original_name' => $file->getClientOriginalName(),
            'mime_type' => $file->getMimeType(),
            'size' => $file->getSize(),
        ]);
    }
}
