<?php

namespace Tests\Feature;

use App\Models\Attendee;
use App\Models\Employee;
use App\Models\Event;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AdminEmployeeBulkDeleteTest extends TestCase
{
    use RefreshDatabase;

    private function admin(): User
    {
        return User::factory()->create();
    }

    private function makeEmployee(string $name): Employee
    {
        return Employee::create([
            'nama_lengkap' => $name,
            'jabatan' => 'Staf',
            'divisi' => 'P2M',
            'jenis_kelamin' => 'L',
            'is_active' => true,
        ]);
    }

    public function test_bulk_delete_removes_only_selected_employees(): void
    {
        $admin = $this->admin();
        $a = $this->makeEmployee('Pegawai Satu');
        $b = $this->makeEmployee('Pegawai Dua');
        $c = $this->makeEmployee('Pegawai Tiga');

        $res = $this->actingAs($admin)->delete(route('admin.employees.bulkDestroy'), [
            'ids' => [$a->id, $c->id],
        ]);

        $res->assertSessionHas('ok');
        $this->assertDatabaseMissing('employees', ['id' => $a->id]);
        $this->assertDatabaseMissing('employees', ['id' => $c->id]);
        $this->assertDatabaseHas('employees', ['id' => $b->id]);
    }

    public function test_bulk_delete_requires_at_least_one_id(): void
    {
        $admin = $this->admin();
        $this->makeEmployee('Pegawai Aman');

        $res = $this->actingAs($admin)
            ->delete(route('admin.employees.bulkDestroy'), ['ids' => []])
            ->assertSessionHasErrors('ids');

        $this->assertSame(1, Employee::count());
    }

    public function test_bulk_delete_rejects_ids_that_do_not_exist(): void
    {
        $admin = $this->admin();
        $real = $this->makeEmployee('Pegawai Nyata');

        $this->actingAs($admin)
            ->delete(route('admin.employees.bulkDestroy'), ['ids' => [$real->id, 999999]])
            ->assertSessionHasErrors('ids.1');

        $this->assertDatabaseHas('employees', ['id' => $real->id]);
    }

    public function test_bulk_delete_keeps_attendance_history_intact(): void
    {
        $admin = $this->admin();
        $emp = $this->makeEmployee('Pegawai Bersejarah');

        $event = Event::create([
            'slug' => 'rapat-bulk-delete-test',
            'title' => 'Rapat Bulk Delete Test',
            'event_date' => now()->toDateString(),
            'is_active' => true,
        ]);

        $attendee = Attendee::create([
            'event_id' => $event->id,
            'employee_id' => $emp->id,
            'kategori_instansi' => 'internal',
            'nama' => 'Pegawai Bersejarah',
            'divisi' => 'P2M',
            'no_telp' => '081234567890',
            'jenis_kelamin' => 'L',
            'signature_path' => 'events/test/sig.png',
        ]);

        $this->actingAs($admin)
            ->delete(route('admin.employees.bulkDestroy'), ['ids' => [$emp->id]])
            ->assertSessionHas('ok');

        $this->assertDatabaseMissing('employees', ['id' => $emp->id]);

        // Riwayat presensi tetap ada, hanya tautan employee yang dinolkan
        $this->assertDatabaseHas('attendees', ['id' => $attendee->id, 'nama' => 'Pegawai Bersejarah']);
        $this->assertNull($attendee->fresh()->employee_id);
    }

    public function test_bulk_delete_writes_single_activity_log(): void
    {
        $admin = $this->admin();
        $a = $this->makeEmployee('Log Satu');
        $b = $this->makeEmployee('Log Dua');

        $before = \App\Models\ActivityLog::count();

        $this->actingAs($admin)
            ->delete(route('admin.employees.bulkDestroy'), ['ids' => [$a->id, $b->id]]);

        $this->assertSame($before + 1, \App\Models\ActivityLog::count());
    }

    public function test_bulk_delete_route_is_registered_before_wildcard(): void
    {
        // /employees/bulk harus match route bulk, bukan tertangkap {employee}
        $this->assertSame(
            'admin.employees.bulkDestroy',
            app('router')->getRoutes()->match(
                \Illuminate\Http\Request::create('/admin/employees/bulk', 'DELETE')
            )->getName()
        );
    }

    public function test_index_page_renders_bulk_ui_and_row_delete_forms(): void
    {
        $admin = $this->admin();
        $emp = $this->makeEmployee('Budi Santoso, S.Sos.');

        $res = $this->actingAs($admin)->get(route('admin.employees.index'));

        $res->assertOk()
            ->assertSee('formBulkHapus', false)
            ->assertSee('emp-check', false)
            ->assertSee('chkAllEmployee', false)
            ->assertSee('Hapus Terpilih')
            // Form hapus per baris lama harus tetap utuh (action-nya tetap URL employee)
            ->assertSee("admin/employees/{$emp->id}", false)
            // Bulk bar default tersembunyi, agar tampilan awal tidak berubah
            ->assertSee('class="hidden"', false);
    }
}
