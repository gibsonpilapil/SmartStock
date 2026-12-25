<?php

namespace Tests\Feature;

use App\Models\Member;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ManagerTenantIsolationTest extends TestCase
{
    use RefreshDatabase;

    protected User $admin;
    protected User $managerA;
    protected User $managerB;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = User::factory()->create([
            'name' => 'Admin Boss',
            'email' => 'admin@smart.stock',
            'role' => 'Admin',
            'status' => 'Active',
        ]);

        $this->managerA = User::factory()->create([
            'name' => 'Manager Store Alpha',
            'email' => 'manager.a@smart.stock',
            'role' => 'Manager',
            'status' => 'Active',
        ]);

        $this->managerB = User::factory()->create([
            'name' => 'Manager Store Beta',
            'email' => 'manager.b@smart.stock',
            'role' => 'Manager',
            'status' => 'Active',
        ]);
    }

    public function test_manager_only_sees_cashiers_they_created_in_users_list(): void
    {
        // Manager A creates Cashier A
        $this->withSession([
            'user_id' => $this->managerA->id,
            'user_role' => 'Manager',
        ])->post('/members', [
            'name' => 'Cashier Alpha',
            'email' => 'cashier.alpha@store.com',
            'role' => 'Cashier',
            'status' => 'Active',
            'password' => 'password123',
        ])->assertRedirect(route('members.index'));

        // Manager B creates Cashier B
        $this->withSession([
            'user_id' => $this->managerB->id,
            'user_role' => 'Manager',
        ])->post('/members', [
            'name' => 'Cashier Beta',
            'email' => 'cashier.beta@store.com',
            'role' => 'Cashier',
            'status' => 'Active',
            'password' => 'password123',
        ])->assertRedirect(route('members.index'));

        // Manager A views /users
        $responseA = $this->withSession([
            'user_id' => $this->managerA->id,
            'user_role' => 'Manager',
        ])->get('/users');

        $responseA->assertStatus(200);
        $usersA = $responseA->viewData('page')['props']['users'];
        $userNamesA = collect($usersA)->pluck('name')->toArray();

        $this->assertContains('Cashier Alpha', $userNamesA);
        $this->assertContains('Manager Store Alpha', $userNamesA);
        $this->assertNotContains('Cashier Beta', $userNamesA);
        $this->assertNotContains('Manager Store Beta', $userNamesA);

        // Manager B views /users
        $responseB = $this->withSession([
            'user_id' => $this->managerB->id,
            'user_role' => 'Manager',
        ])->get('/users');

        $responseB->assertStatus(200);
        $usersB = $responseB->viewData('page')['props']['users'];
        $userNamesB = collect($usersB)->pluck('name')->toArray();

        $this->assertContains('Cashier Beta', $userNamesB);
        $this->assertContains('Manager Store Beta', $userNamesB);
        $this->assertNotContains('Cashier Alpha', $userNamesB);
        $this->assertNotContains('Manager Store Alpha', $userNamesB);

        // Admin views /users and sees all
        $responseAdmin = $this->withSession([
            'user_id' => $this->admin->id,
            'user_role' => 'Admin',
        ])->get('/users');

        $responseAdmin->assertStatus(200);
        $usersAdmin = $responseAdmin->viewData('page')['props']['users'];
        $userNamesAdmin = collect($usersAdmin)->pluck('name')->toArray();

        $this->assertContains('Cashier Alpha', $userNamesAdmin);
        $this->assertContains('Cashier Beta', $userNamesAdmin);
        $this->assertContains('Manager Store Alpha', $userNamesAdmin);
        $this->assertContains('Manager Store Beta', $userNamesAdmin);
    }

    public function test_manager_b_cannot_view_edit_or_delete_cashier_created_by_manager_a(): void
    {
        $cashierA = User::factory()->create([
            'name' => 'Cashier Alpha',
            'email' => 'cashier.alpha@test.com',
            'role' => 'Cashier',
            'status' => 'Active',
            'created_by' => $this->managerA->id,
        ]);

        // Manager B attempts to view Cashier A
        $viewResponse = $this->withSession([
            'user_id' => $this->managerB->id,
            'user_role' => 'Manager',
        ])->get("/users/{$cashierA->id}");

        $viewResponse->assertRedirect(route('users.index'));
        $viewResponse->assertSessionHasErrors(['error']);

        // Manager B attempts to edit Cashier A
        $editResponse = $this->withSession([
            'user_id' => $this->managerB->id,
            'user_role' => 'Manager',
        ])->get("/users/{$cashierA->id}/edit");

        $editResponse->assertRedirect(route('users.index'));
        $editResponse->assertSessionHasErrors(['error']);

        // Manager B attempts to update Cashier A
        $updateResponse = $this->withSession([
            'user_id' => $this->managerB->id,
            'user_role' => 'Manager',
        ])->put("/users/{$cashierA->id}", [
            'name' => 'Hacked Cashier Name',
            'email' => 'cashier.alpha@test.com',
            'role' => 'Cashier',
            'status' => 'Active',
        ]);

        $updateResponse->assertRedirect(route('users.index'));
        $updateResponse->assertSessionHasErrors(['error']);
        $this->assertDatabaseHas('users', ['id' => $cashierA->id, 'name' => 'Cashier Alpha']);

        // Manager B attempts to delete Cashier A
        $deleteResponse = $this->withSession([
            'user_id' => $this->managerB->id,
            'user_role' => 'Manager',
        ])->delete("/users/{$cashierA->id}");

        $deleteResponse->assertRedirect(route('users.index'));
        $deleteResponse->assertSessionHasErrors(['error']);
        $this->assertDatabaseHas('users', ['id' => $cashierA->id]);

        // Manager A CAN update their own cashier
        $validUpdate = $this->withSession([
            'user_id' => $this->managerA->id,
            'user_role' => 'Manager',
        ])->put("/users/{$cashierA->id}", [
            'name' => 'Cashier Alpha Updated',
            'email' => 'cashier.alpha@test.com',
            'role' => 'Cashier',
            'status' => 'Active',
        ]);

        $validUpdate->assertRedirect(route('users.index'));
        $this->assertDatabaseHas('users', ['id' => $cashierA->id, 'name' => 'Cashier Alpha Updated']);
    }

    public function test_manager_only_sees_members_they_created_in_members_list(): void
    {
        // Manager A creates Member A
        $this->withSession([
            'user_id' => $this->managerA->id,
            'user_role' => 'Manager',
        ])->post('/members', [
            'name' => 'Customer Member Alpha',
            'email' => 'member.alpha@store.com',
            'role' => 'Member',
            'status' => 'Active',
            'password' => 'password123',
        ]);

        // Manager B creates Member B
        $this->withSession([
            'user_id' => $this->managerB->id,
            'user_role' => 'Manager',
        ])->post('/members', [
            'name' => 'Customer Member Beta',
            'email' => 'member.beta@store.com',
            'role' => 'Member',
            'status' => 'Active',
            'password' => 'password123',
        ]);

        // Manager A views /members
        $responseA = $this->withSession([
            'user_id' => $this->managerA->id,
            'user_role' => 'Manager',
        ])->get('/members');

        $responseA->assertStatus(200);
        $membersA = $responseA->viewData('page')['props']['members']['data'];
        $memberNamesA = collect($membersA)->pluck('name')->toArray();

        $this->assertContains('Customer Member Alpha', $memberNamesA);
        $this->assertNotContains('Customer Member Beta', $memberNamesA);

        // Manager B views /members
        $responseB = $this->withSession([
            'user_id' => $this->managerB->id,
            'user_role' => 'Manager',
        ])->get('/members');

        $responseB->assertStatus(200);
        $membersB = $responseB->viewData('page')['props']['members']['data'];
        $memberNamesB = collect($membersB)->pluck('name')->toArray();

        $this->assertContains('Customer Member Beta', $memberNamesB);
        $this->assertNotContains('Customer Member Alpha', $memberNamesB);

        // Admin views /members and sees both
        $responseAdmin = $this->withSession([
            'user_id' => $this->admin->id,
            'user_role' => 'Admin',
        ])->get('/members');

        $responseAdmin->assertStatus(200);
        $membersAdmin = $responseAdmin->viewData('page')['props']['members']['data'];
        $memberNamesAdmin = collect($membersAdmin)->pluck('name')->toArray();

        $this->assertContains('Customer Member Alpha', $memberNamesAdmin);
        $this->assertContains('Customer Member Beta', $memberNamesAdmin);
    }

    public function test_admin_can_create_manager_account(): void
    {
        $response = $this->withSession([
            'user_id' => $this->admin->id,
            'user_role' => 'Admin',
        ])->post('/members', [
            'name' => 'Brand New Manager',
            'email' => 'new.manager@store.com',
            'role' => 'Manager',
            'status' => 'Active',
            'password' => 'password123',
        ]);

        $response->assertRedirect(route('members.index'));
        $this->assertDatabaseHas('users', [
            'name' => 'Brand New Manager',
            'email' => 'new.manager@store.com',
            'role' => 'Manager',
            'created_by' => $this->admin->id,
        ]);
    }

    public function test_manager_cannot_create_manager_account(): void
    {
        $response = $this->withSession([
            'user_id' => $this->managerA->id,
            'user_role' => 'Manager',
        ])->post('/members', [
            'name' => 'Unauthorized Manager',
            'email' => 'unauth.manager@store.com',
            'role' => 'Manager',
            'status' => 'Active',
            'password' => 'password123',
        ]);

        $response->assertSessionHasErrors(['role']);
        $this->assertDatabaseMissing('users', [
            'email' => 'unauth.manager@store.com',
        ]);
    }
}
