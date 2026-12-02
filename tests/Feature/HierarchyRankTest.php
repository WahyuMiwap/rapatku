<?php

namespace Tests\Feature;

use App\Models\Attendee;
use App\Models\Event;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class HierarchyRankTest extends TestCase
{
    use RefreshDatabase;

    public function test_attendee_hierarchy_rank_ordering_in_show(): void
    {
        $admin = User::factory()->create();

        $event = Event::create([
            'slug' => 'rapat-uji-hierarki',
            'title' => 'Rapat Uji Hierarki Pangkat',
            'event_date' => now()->toDateString(),
            'is_active' => true,
            'tipe_rapat' => 'eksternal',
        ]);

        // Buat 5 peserta dalam urutan acak
        // 1. Eksternal
        $eksternal = Attendee::create([
            'event_id' => $event->id,
            'kategori_instansi' => 'eksternal',
            'nama' => 'Drs. Hendro Wibowo',
            'nama_instansi' => 'Dinas Kesehatan Kota Surabaya',
            'jabatan' => 'Kepala Dinas Kesehatan',
            'no_telp' => '081200000001',
            'jenis_kelamin' => 'L',
            'signature_path' => 'events/test/sig1.png',
        ]);

        // 2. Kasubbag Umum (Internal Rank 2)
        $kasubbag = Attendee::create([
            'event_id' => $event->id,
            'kategori_instansi' => 'internal',
            'nama' => 'Rina Setyawati, S.AP.',
            'divisi' => 'Sub Bagian Umum',
            'jabatan' => 'Kasubbag Umum',
            'no_telp' => '081200000002',
            'jenis_kelamin' => 'P',
            'signature_path' => 'events/test/sig2.png',
        ]);

        // 3. Kepala BNN (Internal Rank 1)
        $kepala = Attendee::create([
            'event_id' => $event->id,
            'kategori_instansi' => 'internal',
            'nama' => 'Kombes Pol. Heru Prasetyo, S.I.K.',
            'divisi' => 'Pimpinan',
            'jabatan' => 'Kepala BNN Kota Surabaya',
            'no_telp' => '081200000003',
            'jenis_kelamin' => 'L',
            'signature_path' => 'events/test/sig3.png',
        ]);

        // 4. Jabatan tak dikenal / kosong (Rank 999)
        $unknown = Attendee::create([
            'event_id' => $event->id,
            'kategori_instansi' => 'internal',
            'nama' => 'Peserta Anonim',
            'divisi' => 'Umum',
            'jabatan' => '-',
            'no_telp' => '081200000004',
            'jenis_kelamin' => 'L',
            'signature_path' => 'events/test/sig4.png',
        ]);

        // 5. Pegawai Biasa (Internal Rank 3)
        $pegawaiBiasa = Attendee::create([
            'event_id' => $event->id,
            'kategori_instansi' => 'internal',
            'nama' => 'Moch. Roano Ardiansyah',
            'divisi' => 'Pencegahan & Dayamas',
            'jabatan' => 'Staf Pelaksana P2M',
            'no_telp' => '081200000005',
            'jenis_kelamin' => 'L',
            'signature_path' => 'events/test/sig5.png',
        ]);

        // Verifikasi perhitungan rank di database
        $this->assertEquals(Attendee::RANK_KEPALA, $kepala->fresh()->hierarchy_rank);
        $this->assertEquals(Attendee::RANK_KASUBBAG, $kasubbag->fresh()->hierarchy_rank);
        $this->assertEquals(Attendee::RANK_INTERNAL, $pegawaiBiasa->fresh()->hierarchy_rank);
        $this->assertEquals(Attendee::RANK_EKSTERNAL, $eksternal->fresh()->hierarchy_rank);
        $this->assertEquals(Attendee::RANK_UNKNOWN, $unknown->fresh()->hierarchy_rank);

        // Akses halaman show
        $res = $this->actingAs($admin)->get(route('admin.events.show', $event));
        $res->assertOk();

        // Urutan peserta harus: Kepala -> Kasubbag -> Pegawai Biasa -> Eksternal -> Tak Dikenal
        /** @var \Illuminate\Pagination\LengthAwarePaginator $pagedAttendees */
        $pagedAttendees = $res->viewData('attendees');
        $items = $pagedAttendees->items();

        $this->assertCount(5, $items);
        $this->assertEquals($kepala->id, $items[0]->id, 'Index 0 harus Kepala BNN (Rank 1)');
        $this->assertEquals($kasubbag->id, $items[1]->id, 'Index 1 harus Kasubbag Umum (Rank 2)');
        $this->assertEquals($pegawaiBiasa->id, $items[2]->id, 'Index 2 harus Pegawai Biasa (Rank 3)');
        $this->assertEquals($eksternal->id, $items[3]->id, 'Index 3 harus Peserta Eksternal (Rank 4)');
        $this->assertEquals($unknown->id, $items[4]->id, 'Index 4 harus Jabatan Tak Dikenal (Rank 999)');
    }

    public function test_updating_attendee_jabatan_recalculates_hierarchy_rank(): void
    {
        $admin = User::factory()->create();

        $event = Event::create([
            'slug' => 'rapat-update-rank',
            'title' => 'Rapat Update Rank',
            'event_date' => now()->toDateString(),
            'is_active' => true,
        ]);

        $attendee = Attendee::create([
            'event_id' => $event->id,
            'kategori_instansi' => 'internal',
            'nama' => 'Ahmad Santoso',
            'divisi' => 'P2M',
            'jabatan' => 'Staf Pelaksana',
            'no_telp' => '081299990001',
            'jenis_kelamin' => 'L',
            'signature_path' => 'events/test/sig.png',
        ]);

        $this->assertEquals(Attendee::RANK_INTERNAL, $attendee->hierarchy_rank);

        // Update jabatan menjadi Kepala BNN
        $this->actingAs($admin)->put(route('admin.attendees.update', $attendee), [
            'kategori_instansi' => 'internal',
            'nama' => 'Ahmad Santoso',
            'jabatan' => 'Kepala BNN Kota Surabaya',
            'divisi' => 'Pimpinan',
            'no_telp' => '+6281299990001',
            'jenis_kelamin' => 'L',
        ]);

        $this->assertEquals(Attendee::RANK_KEPALA, $attendee->fresh()->hierarchy_rank);
    }
}

