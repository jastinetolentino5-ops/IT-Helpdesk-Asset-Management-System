<?php

namespace Tests\Feature;

use App\Models\AppNotification;
use App\Models\Ticket;
use App\Models\User;
use Database\Seeders\SlaPolicySeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class HelpdeskWorkflowTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(SlaPolicySeeder::class);
    }

    public function test_ticket_creation_calculates_sla_logs_activity_and_notifies_it_staff(): void
    {
        $tech = User::create(['name' => 'Tech', 'email' => 'tech@t.test', 'password' => 'password123', 'role' => 'technician']);
        $emp = User::create(['name' => 'Emp', 'email' => 'emp@t.test', 'password' => 'password123', 'role' => 'employee']);

        Sanctum::actingAs($emp);

        $res = $this->postJson('/api/tickets', [
            'title' => 'Server unreachable',
            'description' => 'Cannot reach ERP server.',
            'category' => 'Network',
            'priority' => 'urgent',
        ])->assertStatus(201);

        $ticketId = $res->json('data.id');
        $this->assertNotNull($res->json('data.response_due_at'));
        $this->assertNotNull($res->json('data.resolution_due_at'));

        // Activity logged
        $this->assertDatabaseHas('ticket_activities', ['ticket_id' => $ticketId, 'action' => 'created']);

        // Technician received a notification!
        $this->assertDatabaseHas('app_notifications', ['user_id' => $tech->id, 'type' => 'ticket_created']);
    }

    public function test_resolve_reopen_and_escalate_workflows(): void
    {
        $tech = User::create(['name' => 'Tech', 'email' => 'tech@t.test', 'password' => 'password123', 'role' => 'technician']);
        $emp = User::create(['name' => 'Emp', 'email' => 'emp@t.test', 'password' => 'password123', 'role' => 'employee']);

        Sanctum::actingAs($emp);
        $ticketId = $this->postJson('/api/tickets', [
            'title' => 'Printer jam',
            'description' => 'Paper stuck.',
            'priority' => 'medium',
        ])->json('data.id');

        // Tech escalates ticket
        Sanctum::actingAs($tech);
        $this->postJson("/api/tickets/{$ticketId}/escalate", [
            'reason' => 'Executive meeting in 1 hour',
        ])->assertOk()
          ->assertJsonPath('data.is_escalated', true)
          ->assertJsonPath('data.priority', 'urgent');

        // Tech resolves ticket with resolution notes
        $this->postJson("/api/tickets/{$ticketId}/resolve", [
            'resolution_notes' => 'Replaced pickup roller and tested 10 pages.',
        ])->assertOk()
          ->assertJsonPath('data.status', 'resolved');

        // Employee reopens the ticket
        Sanctum::actingAs($emp);
        $this->postJson("/api/tickets/{$ticketId}/reopen", [
            'reason' => 'Jammed again on double-sided print.',
        ])->assertOk()
          ->assertJsonPath('data.status', 'open')
          ->assertJsonPath('data.reopened_count', 1);
    }

    public function test_sla_breach_evaluation_detects_overdue_tickets(): void
    {
        $tech = User::create(['name' => 'Tech', 'email' => 'tech@t.test', 'password' => 'password123', 'role' => 'technician']);
        $emp = User::create(['name' => 'Emp', 'email' => 'emp@t.test', 'password' => 'password123', 'role' => 'employee']);

        $ticket = Ticket::create([
            'ticket_number' => 'TKT-9001',
            'title' => 'Overdue test',
            'description' => 'Past deadline',
            'priority' => 'high',
            'status' => 'open',
            'requester_id' => $emp->id,
            'assigned_to' => $tech->id,
            'response_due_at' => now()->subHours(2),
            'resolution_due_at' => now()->subHour(),
        ]);

        Sanctum::actingAs($tech);
        $this->postJson('/api/sla-policies/evaluate')
            ->assertOk()
            ->assertJsonPath('data.breaches_detected', 2);

        $ticket->refresh();
        $this->assertTrue($ticket->sla_resolution_breached);
        $this->assertTrue($ticket->is_overdue);
        $this->assertGreaterThan(0, AppNotification::where('user_id', $tech->id)->where('type', 'sla_breach')->count());
    }

    public function test_secure_ticket_attachment_upload_and_access_control(): void
    {
        Storage::fake('local');

        $emp1 = User::create(['name' => 'Emp 1', 'email' => 'e1@t.test', 'password' => 'password123', 'role' => 'employee']);
        $emp2 = User::create(['name' => 'Emp 2', 'email' => 'e2@t.test', 'password' => 'password123', 'role' => 'employee']);

        Sanctum::actingAs($emp1);
        $ticketId = $this->postJson('/api/tickets', [
            'title' => 'Blue screen error',
            'description' => 'See attached log.',
        ])->json('data.id');

        $upload = $this->postJson("/api/tickets/{$ticketId}/attachments", [
            'file' => UploadedFile::fake()->create('error-log.txt', 10, 'text/plain'),
        ])->assertStatus(201);

        $attId = $upload->json('data.id');

        // Emp 2 cannot download Emp 1's private attachment!
        Sanctum::actingAs($emp2);
        $this->get("/api/tickets/{$ticketId}/attachments/{$attId}")->assertStatus(403);

        // Emp 1 CAN download their own attachment!
        Sanctum::actingAs($emp1);
        $this->get("/api/tickets/{$ticketId}/attachments/{$attId}")->assertOk();
    }
}