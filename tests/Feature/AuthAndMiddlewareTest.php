<?php

namespace Tests\Feature;

use App\Http\Middleware\AuditRequest;
use App\Http\Middleware\IsAdmin;
use App\Models\AuditLog;
use App\Models\Project;
use App\Models\ProjectMember;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Route;
use Laravel\Socialite\Contracts\User as SocialiteUser;
use Laravel\Socialite\Facades\Socialite;
use Mockery;
use Tests\TestCase;

class AuthAndMiddlewareTest extends TestCase
{
    use RefreshDatabase;

    public function test_login_form_renders_for_guest_and_redirects_for_authenticated_user(): void
    {
        $this->get('/login')->assertOk();

        $user = User::create([
            'name' => 'User',
            'email' => 'user@example.com',
            'password' => Hash::make('secret123'),
            'role' => 'user',
        ]);

        $this->actingAs($user)->get('/login')->assertRedirect('/');
    }

    public function test_manual_login_succeeds_for_user_with_password_and_fails_for_google_only_or_wrong_password(): void
    {
        User::create([
            'name' => 'Emergency Admin',
            'email' => 'admin@example.com',
            'password' => Hash::make('secret123'),
            'role' => 'admin',
        ]);

        User::create([
            'name' => 'Google User',
            'email' => 'google@example.com',
            'password' => null,
            'role' => 'user',
        ]);

        // Google-only user cannot log in manually
        $this->post('/login', [
            'email' => 'google@example.com',
            'password' => 'anything',
        ])->assertSessionHasErrors('email');

        // Wrong password
        $this->post('/login', [
            'email' => 'admin@example.com',
            'password' => 'wrongpass',
        ])->assertSessionHasErrors('email');

        // Correct credentials
        $this->post('/login', [
            'email' => 'admin@example.com',
            'password' => 'secret123',
            'remember' => '1',
        ])->assertRedirect('/');

        $this->assertAuthenticated();

        // Logout
        $this->post('/logout')->assertRedirect('/login');
        $this->assertGuest();
    }

    public function test_google_oauth_redirect_and_callback_flows(): void
    {
        Socialite::shouldReceive('driver->redirect')
            ->once()
            ->andReturn(redirect('https://accounts.google.com/o/oauth2/auth'));

        $this->get('/auth/google')->assertRedirect('https://accounts.google.com/o/oauth2/auth');

        // 1. Callback exception flow
        Socialite::shouldReceive('driver->user')
            ->once()
            ->andThrow(new \Exception('OAuth failed'));

        $this->get('/auth/google/callback')
            ->assertRedirect('/login')
            ->assertSessionHasErrors('email');

        // 2. Callback creates new admin user for risethunder7@gmail.com
        $socialAdmin = Mockery::mock(SocialiteUser::class);
        $socialAdmin->shouldReceive('getEmail')->andReturn('risethunder7@gmail.com');
        $socialAdmin->shouldReceive('getId')->andReturn('gid-admin');
        $socialAdmin->shouldReceive('getName')->andReturn('Super Admin');
        $socialAdmin->shouldReceive('getAvatar')->andReturn('https://example.com/avatar.png');

        Socialite::shouldReceive('driver->user')
            ->once()
            ->andReturn($socialAdmin);

        $this->get('/auth/google/callback')->assertRedirect('/');
        $this->assertDatabaseHas('users', [
            'email' => 'risethunder7@gmail.com',
            'role' => 'admin',
            'google_id' => 'gid-admin',
        ]);

        auth()->logout();

        // 3. Callback updates existing user
        $socialExisting = Mockery::mock(SocialiteUser::class);
        $socialExisting->shouldReceive('getEmail')->andReturn('risethunder7@gmail.com');
        $socialExisting->shouldReceive('getId')->andReturn('gid-admin-updated');
        $socialExisting->shouldReceive('getAvatar')->andReturn('https://example.com/avatar2.png');

        Socialite::shouldReceive('driver->user')
            ->once()
            ->andReturn($socialExisting);

        $this->get('/auth/google/callback')->assertRedirect('/');
        $this->assertDatabaseHas('users', [
            'email' => 'risethunder7@gmail.com',
            'google_id' => 'gid-admin-updated',
        ]);
    }

    public function test_is_admin_middleware_and_gates_and_audit_middleware(): void
    {
        Route::middleware(['web', IsAdmin::class])->get('/_test-admin-only', fn () => 'ok');

        $admin = User::create([
            'name' => 'Admin',
            'email' => 'admin2@example.com',
            'password' => Hash::make('pass'),
            'role' => 'admin',
        ]);

        $member = User::create([
            'name' => 'Member',
            'email' => 'member@example.com',
            'password' => Hash::make('pass'),
            'role' => 'user',
        ]);

        $pm = User::create([
            'name' => 'PM',
            'email' => 'pm@example.com',
            'password' => Hash::make('pass'),
            'role' => 'user',
        ]);

        $project = Project::create([
            'kode' => 'PRJ-2026-999',
            'nama' => 'Gate Test',
            'status' => 'Active',
            'tanggal_mulai' => '2026-01-01',
            'tanggal_selesai' => '2026-12-31',
            'anggaran' => 1000000,
            'created_by' => $member->id,
        ]);

        ProjectMember::create([
            'project_id' => $project->id,
            'user_id' => $pm->id,
            'peran' => 'Project_Manager',
            'tanggal_bergabung' => '2026-01-01',
        ]);

        // IsAdmin middleware
        $this->actingAs($member)->get('/_test-admin-only')->assertStatus(403);
        $this->actingAs($admin)->get('/_test-admin-only')->assertOk();

        // Gates
        $this->assertTrue(Gate::forUser($admin)->allows('admin'));
        $this->assertFalse(Gate::forUser($member)->allows('admin'));

        $this->assertTrue(Gate::forUser($admin)->allows('manage-project', $project));
        $this->assertTrue(Gate::forUser($pm)->allows('manage-project', $project));
        $this->assertFalse(Gate::forUser($member)->allows('manage-project', $project));

        $this->assertTrue(Gate::forUser($admin)->allows('own-project', $project));
        $this->assertTrue(Gate::forUser($member)->allows('own-project', $project));
        $this->assertFalse(Gate::forUser($pm)->allows('own-project', $project));

        // AuditRequest middleware records write operations for authenticated user
        $this->actingAs($admin)->post('/projects', [
            'nama' => 'Audit Project',
            'status' => 'Draft',
            'tanggal_mulai' => '2026-01-01',
            'tanggal_selesai' => '2026-06-01',
            'anggaran' => 500000,
        ]);

        $this->assertTrue(AuditLog::where('action', 'created')->where('user_id', $admin->id)->exists());

        // Test PUT & DELETE audit action branches
        $created = Project::where('nama', 'Audit Project')->firstOrFail();
        $this->actingAs($admin)->put("/projects/{$created->id}", [
            'nama' => 'Audit Project Updated',
            'status' => 'Active',
            'tanggal_mulai' => '2026-01-01',
            'tanggal_selesai' => '2026-06-01',
            'anggaran' => 600000,
        ]);
        $this->actingAs($admin)->delete("/projects/{$created->id}");

        $this->assertTrue(AuditLog::where('action', 'updated')->exists());
        $this->assertTrue(AuditLog::where('action', 'deleted')->exists());

        // Direct AuditRequest default method branch
        $middleware = new AuditRequest;
        $req = Request::create('/custom-patch', 'OPTIONS');
        $middleware->handle($req, fn () => response('ok'));
    }
}
