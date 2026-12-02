<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Signatory;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class AuthAndAuthorizationTest extends TestCase
{
    use RefreshDatabase;

    public function test_guest_is_redirected_to_login_from_admin_pages(): void
    {
        $this->get(route('admin.dashboard'))->assertRedirectToRoute('login');
        $this->get(route('admin.settings.index'))->assertRedirectToRoute('login');
        $this->assertGuest();
    }

    public function test_admin_can_log_in_with_valid_credentials(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);

        $this->post(route('login.post'), [
            'email' => $admin->email,
            'password' => 'password',
        ])->assertRedirectToRoute('admin.dashboard');

        $this->assertAuthenticated();
        $this->assertAuthenticatedAs($admin);
        $this->get(route('admin.dashboard'))->assertOk();
    }

    public function test_admin_cannot_log_in_with_an_incorrect_password(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);

        $this->from(route('login'))->post(route('login.post'), [
            'email' => $admin->email,
            'password' => 'incorrect-password',
        ])->assertRedirectToRoute('login')->assertSessionHasErrors('email');

        $this->assertGuest();
    }

    public function test_login_is_throttled_after_five_failed_attempts(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $this->freezeTime();

        for ($attempt = 0; $attempt < 5; $attempt++) {
            $this->postJson(route('login.post'), [
                'email' => $admin->email,
                'password' => 'incorrect-password',
            ])->assertUnprocessable();
        }

        $this->postJson(route('login.post'), [
            'email' => $admin->email,
            'password' => 'password',
        ])->assertTooManyRequests()->assertHeader('Retry-After', '60');

        $this->assertGuest();
    }

    public function test_logout_invalidates_the_session(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $this->actingAs($admin)->withSession(['test_session_value' => 'before logout']);
        $session = $this->app['session.store'];
        $sessionId = $session->getId();
        $csrfToken = $session->token();

        $this->post(route('logout'))
            ->assertRedirectToRoute('login')
            ->assertSessionMissing('test_session_value');

        $this->assertGuest();
        $this->assertNotSame($sessionId, $session->getId());
        $this->assertNotSame($csrfToken, $session->token());
        $this->get(route('admin.dashboard'))->assertRedirectToRoute('login');
    }

    #[DataProvider('superadminRoutes')]
    public function test_superadmin_routes_enforce_role_access(string $method, string $routeName, ?string $redirect = null): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $superadmin = User::factory()->create(['role' => 'superadmin']);
        $category = Category::create(['name' => 'Kategori Awal']);
        $signatoryData = [
            'nama_lengkap' => 'Budi Santoso',
            'jabatan' => 'Kepala Bagian',
            'jenis_identitas' => 'NIP',
            'nomor_identitas' => '123456789',
        ];
        $signatory = Signatory::create($signatoryData + ['is_active' => true]);
        $passwordData = ['password' => 'AdminBaru123', 'password_confirmation' => 'AdminBaru123'];
        $userData = ['name' => 'Admin Baru', 'email' => 'admin-baru@example.test', 'role' => 'admin'];

        $parameters = match ($routeName) {
            'admin.settings.users.update', 'admin.settings.users.password', 'admin.settings.users.destroy' => ['user' => $admin],
            'admin.settings.categories.update', 'admin.settings.categories.destroy' => ['category' => $category],
            'admin.settings.signatories.update', 'admin.settings.signatories.toggle', 'admin.settings.signatories.destroy' => ['signatory' => $signatory],
            default => [],
        };

        Storage::fake('public');
        $png = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+A5kEAAAAASUVORK5CYII=');
        $data = match ($routeName) {
            'admin.settings.users.store' => $userData + $passwordData,
            'admin.settings.users.update' => $userData,
            'admin.settings.users.password' => $passwordData,
            'admin.settings.categories.store', 'admin.settings.categories.update' => ['name' => 'Kategori Baru'],
            'admin.settings.signatories.store', 'admin.settings.signatories.update' => ['nama_lengkap' => 'Siti Aminah'] + $signatoryData,
            default => [],
        };
        $files = match ($routeName) {
            'admin.settings.login-background.update' => ['login_bg' => UploadedFile::fake()->createWithContent('background.png', $png)],
            'admin.settings.logo.update' => ['app_logo' => UploadedFile::fake()->createWithContent('logo.png', $png)],
            default => [],
        };

        $url = route($routeName, $parameters);
        $settingsUrl = route('admin.settings.index');

        $this->actingAs($admin)->from($settingsUrl)->call($method, $url, $data, files: $files)->assertForbidden();

        $response = $this->actingAs($superadmin)->from($settingsUrl)->call($method, $url, $data, files: $files);

        if ($redirect === null) {
            $response->assertOk();

            return;
        }

        $redirectUrl = $redirect === 'logs' ? route('admin.logs.index') : $settingsUrl.$redirect;
        $response->assertRedirect($redirectUrl)->assertSessionHas('ok');
    }

    public static function superadminRoutes(): array
    {
        return [
            'create user' => ['POST', 'admin.settings.users.store', '#users'],
            'update user' => ['PUT', 'admin.settings.users.update', '#users'],
            'reset user password' => ['PUT', 'admin.settings.users.password', '#users'],
            'delete user' => ['DELETE', 'admin.settings.users.destroy', '#users'],
            'create category' => ['POST', 'admin.settings.categories.store', ''],
            'update category' => ['PUT', 'admin.settings.categories.update', ''],
            'delete category' => ['DELETE', 'admin.settings.categories.destroy', ''],
            'create signatory' => ['POST', 'admin.settings.signatories.store', '#penandatangan'],
            'update signatory' => ['PUT', 'admin.settings.signatories.update', '#penandatangan'],
            'toggle signatory' => ['PATCH', 'admin.settings.signatories.toggle', '#penandatangan'],
            'delete signatory' => ['DELETE', 'admin.settings.signatories.destroy', '#penandatangan'],
            'upload login background' => ['POST', 'admin.settings.login-background.update', ''],
            'delete login background' => ['DELETE', 'admin.settings.login-background.destroy', ''],
            'upload logo' => ['POST', 'admin.settings.logo.update', '#logo'],
            'delete logo' => ['DELETE', 'admin.settings.logo.destroy', '#logo'],
            'view activity logs' => ['GET', 'admin.logs.index'],
            'clear activity logs' => ['DELETE', 'admin.logs.destroy', 'logs'],
        ];
    }
}
