<?php

namespace Tests\Feature;

use App\Models\CompanyProfile;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Laravel\Sanctum\Sanctum;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class SettingsTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        Role::create(['name' => 'Administrator']);
        Role::create(['name' => 'Billing User']);
        $this->admin = User::factory()->create(['password' => Hash::make('old-password')]);
        $this->admin->assignRole('Administrator');
    }

    public function test_admin_updates_the_company_details_printed_on_invoices(): void
    {
        Sanctum::actingAs($this->admin);

        $this->putJson('/api/v1/settings/company', [
            'legal_name' => 'Karuna Rentals', 'address' => 'Edappally, Kochi', 'tax_number' => '32ABCDE1234F1Z5',
            'phone' => '9800000000', 'email' => 'office@karuna.in', 'invoice_footer' => 'Thank you',
        ])->assertOk();

        $this->assertSame('Karuna Rentals', CompanyProfile::first()->legal_name);
        $this->getJson('/api/v1/settings/company')->assertJsonPath('tax_number', '32ABCDE1234F1Z5');
    }

    public function test_only_admins_manage_users_and_company(): void
    {
        $clerk = User::factory()->create();
        $clerk->assignRole('Billing User');
        Sanctum::actingAs($clerk);

        $this->getJson('/api/v1/users')->assertForbidden();
        $this->postJson('/api/v1/users', ['name' => 'X', 'email' => 'x@example.com', 'password' => 'secret123'])->assertForbidden();
        $this->putJson('/api/v1/settings/company', ['legal_name' => 'Hacked'])->assertForbidden();
        $this->getJson('/api/v1/settings/company')->assertOk();
    }

    public function test_admin_creates_a_user_with_a_role(): void
    {
        Sanctum::actingAs($this->admin);

        $this->postJson('/api/v1/users', [
            'name' => 'Billing Clerk', 'email' => 'billing@example.com', 'password' => 'secret123', 'roles' => ['Billing User'],
        ])->assertCreated()->assertJsonPath('roles.0.name', 'Billing User');

        $this->getJson('/api/v1/settings/roles')->assertOk()->assertJson(['Administrator', 'Billing User']);
    }

    public function test_admin_cannot_remove_their_own_admin_role(): void
    {
        Sanctum::actingAs($this->admin);

        $this->putJson("/api/v1/users/{$this->admin->id}", ['roles' => ['Billing User']])->assertStatus(422);
        $this->assertTrue($this->admin->fresh()->hasRole('Administrator'));
    }

    public function test_user_changes_their_own_password_with_the_current_one(): void
    {
        Sanctum::actingAs($this->admin);

        $this->putJson('/api/v1/settings/account', [
            'name' => 'Admin', 'current_password' => 'wrong', 'password' => 'new-password', 'password_confirmation' => 'new-password',
        ])->assertStatus(422)->assertJsonValidationErrors('current_password');

        $this->putJson('/api/v1/settings/account', [
            'name' => 'Admin', 'current_password' => 'old-password', 'password' => 'new-password', 'password_confirmation' => 'new-password',
        ])->assertOk();

        $this->assertTrue(Hash::check('new-password', $this->admin->fresh()->password));
    }
}
