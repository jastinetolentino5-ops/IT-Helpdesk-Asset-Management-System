<?php

namespace Tests\Feature;

use App\Models\Asset;
use App\Models\Ticket;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class CoreApiTest extends TestCase
{
    use RefreshDatabase; // Fresh empty DB for every single test!

    public function test_user_can_register_login_and_update_profile(): void
    {
        $register = $this->postJson('/api/register', [
            'name' => 'Test Employee',
            'email' => 'newemp@helpdesk.local',
            'password' => 'password123',
            'password_confirmation' => 'password123',
            'department' => 'HR',
        ]);

        $register->assertStatus(201)
            ->assertJsonPath('user.role', 'employee')
            ->assertJsonStructure(['token', 'user']);

        // Login works
        $login = $this->postJson('/api/login', [
            'email' => 'newemp@helpdesk.local',
            'password' => 'password123',
        ]);
        $login->assertOk()->assertJsonStructure(['token']);

        // Profile update works (and cannot escalate role!)
        $user = User::where('email', 'newemp@helpdesk.local')->first();
        Sanctum::actingAs($user);

        $this->putJson('/api/profile', [
            'name' => 'Updated Employee',
            'phone' => '09171234567',
            'role' => 'admin', // attacker attempt — must be ignored!
        ])->assertOk()
          ->assertJsonPath('user.name', 'Updated Employee')
          ->assertJsonPath('user.role', 'employee');
    }

    public function test_deactivated_user_cannot_login(): void
    {
        User::create([
            'name' => 'Inactive User',
            'email' => 'inactive@helpdesk.local',
            'password' => 'password123',
            'role' => 'employee',
            'is_active' => false,
        ]);

        $this->postJson('/api/login', [
            'email' => 'inactive@helpdesk.local',
            'password' => 'password123',
        ])->assertStatus(403);
    }

    public function test_employee_cannot_see_other_employees_tickets_or_internal_notes(): void
    {
        $tech = User::create(['name' => 'Tech', 'email' => 't@local.test', 'password' => 'password123', 'role' => 'technician']);
        $emp1 = User::create(['name' => 'Emp 1', 'email' => 'e1@local.test', 'password' => 'password123', 'role' => 'employee']);
        $emp2 = User::create(['name' => 'Emp 2', 'email' => 'e2@local.test', 'password' => 'password123', 'role' => 'employee']);

        $ticket = Ticket::create([
            'ticket_number' => 'TKT-0001',
            'title' => 'Private issue',
            'description' => 'Details',
            'requester_id' => $emp1->id,
        ]);

        $ticket->comments()->create(['user_id' => $tech->id, 'comment' => 'Public reply', 'is_internal' => false]);
        $ticket->comments()->create(['user_id' => $tech->id, 'comment' => 'Secret IT note', 'is_internal' => true]);

        // Emp 2 cannot open Emp 1's ticket
        Sanctum::actingAs($emp2);
        $this->getJson("/api/tickets/{$ticket->id}")->assertStatus(403);

        // Emp 1 sees public reply ONLY — secret IT note is hidden!
        Sanctum::actingAs($emp1);
        $this->getJson("/api/tickets/{$ticket->id}")
            ->assertOk()
            ->assertJsonCount(1, 'data.comments')
            ->assertJsonPath('data.comments.0.comment', 'Public reply');
    }

    public function test_asset_status_syncs_automatically_when_assigned_and_unassigned(): void
    {
        $admin = User::create(['name' => 'Admin', 'email' => 'a@local.test', 'password' => 'password123', 'role' => 'admin']);
        $emp = User::create(['name' => 'Emp', 'email' => 'e@local.test', 'password' => 'password123', 'role' => 'employee']);

        Sanctum::actingAs($admin);

        // Auto-generates AST-0001 when asset_tag is omitted
        $created = $this->postJson('/api/assets', [
            'name' => 'Dell Monitor',
            'category' => 'Monitor',
            'status' => 'available',
        ])->assertStatus(201)
          ->assertJsonPath('data.asset_tag', 'AST-0001');

        $assetId = $created->json('data.id');

        // Assigning employee even while sending status='available' auto-switches to 'assigned'
        $this->putJson("/api/assets/{$assetId}", [
            'status' => 'available',
            'assigned_to' => $emp->id,
        ])->assertOk()
          ->assertJsonPath('data.status', 'assigned')
          ->assertJsonPath('data.assigned_to', $emp->id);

        // Unassigning auto-switches back to 'available'
        $this->putJson("/api/assets/{$assetId}", [
            'status' => 'assigned',
            'assigned_to' => null,
        ])->assertOk()
          ->assertJsonPath('data.status', 'available');

        // Deleting an asset soft-deletes it instead of destroying history!
        $this->deleteJson("/api/assets/{$assetId}")->assertOk();
        $this->assertSoftDeleted('assets', ['id' => $assetId]);
    }

    public function test_admin_user_management_permissions(): void
    {
        $admin = User::create(['name' => 'Admin', 'email' => 'a@local.test', 'password' => 'password123', 'role' => 'admin']);
        $emp = User::create(['name' => 'Emp', 'email' => 'e@local.test', 'password' => 'password123', 'role' => 'employee']);

        // Regular employee is blocked from user directory and creation
        Sanctum::actingAs($emp);
        $this->getJson('/api/users')->assertStatus(403);
        $this->postJson('/api/users', ['name' => 'X'])->assertStatus(403);

        // Admin cannot deactivate themselves
        Sanctum::actingAs($admin);
        $this->deleteJson("/api/users/{$admin->id}")->assertStatus(422);

        // Admin can deactivate an employee (soft deactivation, keeps user row in DB!)
        $this->deleteJson("/api/users/{$emp->id}")->assertOk();
        $this->assertDatabaseHas('users', ['id' => $emp->id, 'is_active' => false]);
    }
}