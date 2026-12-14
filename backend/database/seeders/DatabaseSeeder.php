<?php

namespace Database\Seeders;

use App\Models\Asset;
use App\Models\Ticket;
use App\Models\TicketComment;
use App\Models\User;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        // 1. Create 3 sample users (1 Admin, 1 Technician, 1 Employee)
        // Note: User.php already casts 'password' => 'hashed', so Laravel hashes it automatically!
        $admin = User::create([
            'name' => 'Admin User',
            'email' => 'admin@helpdesk.local',
            'password' => 'password123',
            'role' => 'admin',
            'department' => 'IT Administration',
        ]);

        $tech = User::create([
            'name' => 'Alex Tech',
            'email' => 'tech@helpdesk.local',
            'password' => 'password123',
            'role' => 'technician',
            'department' => 'IT Support',
        ]);

        $employee = User::create([
            'name' => 'Maria Santos',
            'email' => 'employee@helpdesk.local',
            'password' => 'password123',
            'role' => 'employee',
            'department' => 'Finance',
        ]);

        // 2. Create sample IT Assets
        $laptop = Asset::create([
            'asset_tag' => 'AST-0001',
            'name' => 'Dell Latitude 5540',
            'category' => 'Laptop',
            'brand' => 'Dell',
            'model' => 'Latitude 5540',
            'serial_number' => 'DL-5540-001',
            'status' => 'assigned',
            'purchase_date' => '2025-03-15',
            'warranty_expiry' => '2028-03-15',
            'location' => 'HQ - 2nd Floor',
            'assigned_to' => $employee->id,
            'notes' => 'Issued to Finance team.',
        ]);

        Asset::create([
            'asset_tag' => 'AST-0002',
            'name' => 'LG 27" UltraFine Monitor',
            'category' => 'Monitor',
            'brand' => 'LG',
            'model' => '27UP650',
            'serial_number' => 'LG-27-002',
            'status' => 'available',
            'purchase_date' => '2025-06-10',
            'warranty_expiry' => '2027-06-10',
            'location' => 'IT Storage Room',
        ]);

        $printer = Asset::create([
            'asset_tag' => 'AST-0003',
            'name' => 'HP LaserJet Pro M404dn',
            'category' => 'Printer',
            'brand' => 'HP',
            'model' => 'M404dn',
            'serial_number' => 'HP-404-003',
            'status' => 'in_repair',
            'purchase_date' => '2024-01-20',
            'warranty_expiry' => '2026-01-20',
            'location' => 'HQ - 1st Floor Lobby',
            'notes' => 'Paper tray sensor issue.',
        ]);

        // 3. Create sample Helpdesk Tickets
        $ticket1 = Ticket::create([
            'ticket_number' => 'TKT-0001',
            'title' => 'Laptop screen flickering intermittently',
            'description' => 'My Dell laptop screen flickers whenever I open spreadsheets.',
            'category' => 'Hardware',
            'priority' => 'high',
            'status' => 'in_progress',
            'requester_id' => $employee->id,
            'assigned_to' => $tech->id,
            'asset_id' => $laptop->id,
        ]);

        Ticket::create([
            'ticket_number' => 'TKT-0002',
            'title' => '1st Floor printer paper jam error',
            'description' => 'Printer displays paper jam even after clearing the tray.',
            'category' => 'Hardware',
            'priority' => 'medium',
            'status' => 'open',
            'requester_id' => $employee->id,
            'assigned_to' => null,
            'asset_id' => $printer->id,
        ]);

        Ticket::create([
            'ticket_number' => 'TKT-0003',
            'title' => 'Request VPN access for remote work',
            'description' => 'Need VPN credentials configured before Friday.',
            'category' => 'Access',
            'priority' => 'low',
            'status' => 'resolved',
            'requester_id' => $employee->id,
            'assigned_to' => $tech->id,
            'asset_id' => null,
            'resolved_at' => now(),
        ]);

        // 4. Create sample Ticket Comments on Ticket #1
        TicketComment::create([
            'ticket_id' => $ticket1->id,
            'user_id' => $tech->id,
            'comment' => 'Hi Maria, I am checking the display drivers first. Can I borrow your laptop at 2 PM?',
            'is_internal' => false,
        ]);

        TicketComment::create([
            'ticket_id' => $ticket1->id,
            'user_id' => $admin->id,
            'comment' => 'Check if still under Dell warranty before ordering replacement display.',
            'is_internal' => true,
        ]);
    }
}