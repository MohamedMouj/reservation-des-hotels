<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class AuthenticationAuthorizationTest extends TestCase
{
    use RefreshDatabase;

    public function test_public_registration_creates_a_client_even_if_role_is_submitted(): void
    {
        $this->postJson('/api/register', [
            'name' => 'Client Test',
            'email' => 'client@example.test',
            'password' => 'password123',
            'password_confirmation' => 'password123',
            'telephone' => '+212 600 000 000',
            'role' => 'gerant',
        ])->assertOk()
            ->assertJsonPath('user.role', 'client')
            ->assertJsonPath('user.telephone', '+212 600 000 000');

        $this->assertDatabaseHas('users', [
            'email' => 'client@example.test',
            'role' => 'client',
            'telephone' => '+212 600 000 000',
        ]);
    }

    public function test_admin_and_gerant_endpoints_reject_clients_and_unauthenticated_requests(): void
    {
        $this->getJson('/api/admin/users')
            ->assertUnauthorized()
            ->assertJsonPath('message', 'Authentification requise.');
        $this->getJson('/api/gerant/reservations')->assertUnauthorized();

        $client = User::factory()->create(['role' => 'client']);
        Sanctum::actingAs($client);

        $this->getJson('/api/gerant/reservations')->assertForbidden();
        $this->getJson('/api/gerant/hotels')->assertForbidden();
        $this->getJson('/api/admin/users')->assertForbidden();
        $this->postJson('/api/gerant/hotels', [])->assertForbidden();
    }

    public function test_login_issues_a_token_and_logout_revokes_it(): void
    {
        $user = User::factory()->create([
            'email' => 'login@example.test',
            'password' => 'password123',
        ]);

        $login = $this->postJson('/api/login', [
            'email' => 'login@example.test',
            'password' => 'password123',
        ])->assertOk()
            ->assertJsonPath('user.id', $user->id);

        $token = $login->json('access_token');
        $this->withToken($token)->getJson('/api/user')->assertOk();
        $this->withToken($token)->postJson('/api/logout')
            ->assertOk()
            ->assertJsonPath('message', 'Déconnexion réussie.');
        $this->assertDatabaseMissing('personal_access_tokens', [
            'tokenable_id' => $user->id,
        ]);
        \Illuminate\Support\Facades\Auth::forgetGuards();
        $this->withToken($token)->getJson('/api/user')->assertUnauthorized();
    }

    public function test_admin_and_gerant_can_read_only_their_dashboard_data(): void
    {
        Sanctum::actingAs(User::factory()->create(['role' => 'admin']));

        $this->getJson('/api/admin/users')->assertOk()->assertJsonPath('data.0.role', 'admin');
        $this->getJson('/api/admin/analytics')->assertOk()
            ->assertJsonPath('total_reservations', 0);
        $this->getJson('/api/gerant/reservations')->assertForbidden();
        $this->getJson('/api/gerant/hotels')->assertForbidden();

        Sanctum::actingAs(User::factory()->create(['role' => 'gerant']));
        $this->getJson('/api/gerant/reservations')->assertOk()->assertJsonPath('data', []);
        $this->getJson('/api/gerant/hotels')->assertOk()->assertExactJson([]);
        $this->getJson('/api/admin/users')->assertForbidden();
        $this->getJson('/api/admin/analytics')->assertForbidden();
    }

    public function test_only_admins_can_promote_a_client_and_admins_cannot_be_demoted(): void
    {
        $client = User::factory()->create(['role' => 'client']);
        $anotherClient = User::factory()->create(['role' => 'client']);
        Sanctum::actingAs($client);

        $this->postJson("/api/admin/users/{$anotherClient->id}/promote")->assertForbidden();
        $this->assertDatabaseHas('users', ['id' => $anotherClient->id, 'role' => 'client']);

        Sanctum::actingAs(User::factory()->create(['role' => 'admin']));
        $this->postJson("/api/admin/users/{$anotherClient->id}/promote")
            ->assertOk()
            ->assertJsonPath('user.role', 'admin');
        $this->postJson("/api/admin/users/{$anotherClient->id}/promote")->assertConflict();
        $this->assertDatabaseHas('users', ['id' => $anotherClient->id, 'role' => 'admin']);
    }

    public function test_admins_can_update_client_and_admin_profiles(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $client = User::factory()->create(['role' => 'client']);
        $otherAdmin = User::factory()->create(['role' => 'admin']);
        Sanctum::actingAs($admin);

        foreach ([[$client, 'gerant'], [$otherAdmin, 'client']] as [$user, $role]) {
            $this->putJson("/api/admin/users/{$user->id}", [
                'name' => 'Updated Name',
                'email' => "updated-{$user->id}@example.test",
                'telephone' => '+212 600 111 222',
                'role' => $role,
            ])->assertOk()
                ->assertJsonPath('user.name', 'Updated Name')
                ->assertJsonPath('user.role', $role);

            $this->assertDatabaseHas('users', [
                'id' => $user->id,
                'email' => "updated-{$user->id}@example.test",
                'telephone' => '+212 600 111 222',
                'role' => $role,
            ]);
        }
    }

    public function test_admin_can_demote_another_admin_but_not_themselves(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $anotherAdmin = User::factory()->create(['role' => 'admin']);
        Sanctum::actingAs($admin);

        $this->postJson("/api/admin/users/{$anotherAdmin->id}/demote")
            ->assertOk()
            ->assertJsonPath('user.role', 'client');
        $this->assertDatabaseHas('users', ['id' => $anotherAdmin->id, 'role' => 'client']);

        $this->postJson("/api/admin/users/{$admin->id}/demote")->assertConflict();
        $this->putJson("/api/admin/users/{$admin->id}", [
            'name' => $admin->name,
            'email' => $admin->email,
            'telephone' => $admin->telephone,
            'role' => 'gerant',
        ])->assertConflict();
        $this->assertDatabaseHas('users', ['id' => $admin->id, 'role' => 'admin']);
    }
}
