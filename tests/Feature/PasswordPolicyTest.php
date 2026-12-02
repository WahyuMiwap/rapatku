<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class PasswordPolicyTest extends TestCase
{
    use RefreshDatabase;

    public function test_password_requires_at_least_8_chars_letters_and_numbers(): void
    {
        $superadmin = User::factory()->create(['role' => 'superadmin']);

        // 1. Password kurang dari 8 karakter
        $resShort = $this->actingAs($superadmin)->post(route('admin.settings.users.store'), [
            'name' => 'Admin Baru',
            'email' => 'adminbaru@bnn.go.id',
            'role' => 'admin',
            'password' => 'Pass1',
            'password_confirmation' => 'Pass1',
        ]);
        $resShort->assertSessionHasErrors(['password']);

        // 2. Password 8+ karakter tapi hanya huruf tanpa angka
        $resNoNumber = $this->actingAs($superadmin)->post(route('admin.settings.users.store'), [
            'name' => 'Admin Baru',
            'email' => 'adminbaru@bnn.go.id',
            'role' => 'admin',
            'password' => 'PasswordSaja',
            'password_confirmation' => 'PasswordSaja',
        ]);
        $resNoNumber->assertSessionHasErrors(['password']);

        // 3. Password 8+ karakter tapi hanya angka tanpa huruf
        $resNoLetter = $this->actingAs($superadmin)->post(route('admin.settings.users.store'), [
            'name' => 'Admin Baru',
            'email' => 'adminbaru@bnn.go.id',
            'role' => 'admin',
            'password' => '12345678',
            'password_confirmation' => '12345678',
        ]);
        $resNoLetter->assertSessionHasErrors(['password']);

        // 4. Password valid (8+ karakter, ada huruf dan angka)
        $resValid = $this->actingAs($superadmin)->post(route('admin.settings.users.store'), [
            'name' => 'Admin Baru',
            'email' => 'adminbaru@bnn.go.id',
            'role' => 'admin',
            'password' => 'RahasiaBnn2026',
            'password_confirmation' => 'RahasiaBnn2026',
        ]);
        $resValid->assertSessionHas('ok');
        $this->assertDatabaseHas('users', ['email' => 'adminbaru@bnn.go.id']);
    }

    public function test_user_can_update_own_password_with_valid_policy(): void
    {
        $user = User::factory()->create([
            'password' => Hash::make('Lama1234'),
        ]);

        $res = $this->actingAs($user)->post(route('admin.settings.password'), [
            'current_password' => 'Lama1234',
            'password' => 'BaruPass2026',
            'password_confirmation' => 'BaruPass2026',
        ]);

        $res->assertSessionHas('ok');
        $this->assertTrue(Hash::check('BaruPass2026', $user->fresh()->password));
    }
}

