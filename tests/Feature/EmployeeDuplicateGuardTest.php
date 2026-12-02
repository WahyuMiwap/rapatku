<?php

namespace Tests\Feature;

use App\Models\Employee;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class EmployeeDuplicateGuardTest extends TestCase
{
    use RefreshDatabase;

    private function admin(): User
    {
        return User::factory()->create();
    }

    private function payload(array $overrides = []): array
    {
        return array_merge([
            'nama_lengkap' => 'Budi Santoso, S.Sos.',
            'jabatan' => 'Katim P2M',
            'divisi' => 'P2M',
            'jenis_kelamin' => 'L',
        ], $overrides);
    }

    public function test_duplicate_insert_is_blocked_by_unique_constraint(): void
    {
        $admin = $this->admin();

        $this->actingAs($admin)->post(route('admin.employees.store'), $this->payload())
            ->assertSessionHas('ok');
        $this->assertSame(1, Employee::count());

        // Request kedua (semisal double-tap lolos dari guard client) harus ditolak
        $res = $this->actingAs($admin)->post(route('admin.employees.store'), $this->payload());

        $res->assertSessionHasErrors('nama_lengkap');
        $this->assertSame(1, Employee::count(), 'Baris kembar tidak boleh masuk');
    }

    public function test_same_name_different_division_is_allowed(): void
    {
        $admin = $this->admin();

        $this->actingAs($admin)->post(route('admin.employees.store'), $this->payload());
        $this->actingAs($admin)->post(route('admin.employees.store'), $this->payload([
            'divisi' => 'Rehabilitasi',
        ]));

        $this->assertSame(2, Employee::count());
    }

    public function test_edit_that_collides_with_another_employee_is_blocked(): void
    {
        $admin = $this->admin();

        $this->actingAs($admin)->post(route('admin.employees.store'), $this->payload());
        $this->actingAs($admin)->post(route('admin.employees.store'), $this->payload([
            'jabatan' => 'Katim Rehabilitasi',
            'divisi' => 'Rehabilitasi',
        ]));

        $second = Employee::where('divisi', 'Rehabilitasi')->first();

        // Ubah pegawai kedua agar identik dengan pegawai pertama -> harus ditolak
        $res = $this->actingAs($admin)->put(route('admin.employees.update', $second), $this->payload());

        $res->assertSessionHasErrors('nama_lengkap');
        $this->assertSame('Katim Rehabilitasi', $second->fresh()->jabatan);
        $this->assertSame(2, Employee::count());
    }

    public function test_edit_own_data_without_collision_still_succeeds(): void
    {
        $admin = $this->admin();

        $this->actingAs($admin)->post(route('admin.employees.store'), $this->payload());
        $emp = Employee::first();

        $res = $this->actingAs($admin)->put(route('admin.employees.update', $emp), $this->payload([
            'jabatan' => 'Kepala BNN Kota Surabaya',
        ]));

        $res->assertSessionHas('ok');
        $this->assertSame('Kepala BNN Kota Surabaya', $emp->fresh()->jabatan);
    }

    public function test_unique_constraint_exists_in_schema(): void
    {
        $indexes = collect(\Illuminate\Support\Facades\Schema::getIndexes('employees'));

        $unique = $indexes->first(fn ($i) => $i['name'] === 'employees_identity_unique');

        $this->assertNotNull($unique, 'Unique constraint employees_identity_unique harus ada');
        $this->assertTrue($unique['unique']);
        $this->assertSame(
            ['nama_lengkap', 'jabatan', 'divisi'],
            array_values($unique['columns'])
        );
    }

    public function test_add_form_is_protected_against_double_submit(): void
    {
        $res = $this->actingAs($this->admin())->get(route('admin.employees.index'));

        $res->assertOk()
            ->assertSee("handleSingleSubmit(this, 'Menyimpan...')", false)
            ->assertSee('function handleSingleSubmit', false)
            // Form yang punya data-confirm TIDAK boleh dipasangi guard ini,
            // karena onsubmit berjalan sebelum modal konfirmasi -> tombol mati saat Batal
            ->assertSee('onsubmit="return handleSingleSubmit', false);
    }

    public function test_row_delete_form_still_has_confirmation(): void
    {
        $this->actingAs($this->admin())->post(route('admin.employees.store'), $this->payload());

        $res = $this->actingAs($this->admin())->get(route('admin.employees.index'));

        $res->assertOk()->assertSee('data-confirm="Hapus pegawai', false);
    }
}
