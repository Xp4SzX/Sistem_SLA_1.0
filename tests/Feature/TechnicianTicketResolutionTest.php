<?php

namespace Tests\Feature;

use App\Models\Service;
use App\Models\Ticket;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TechnicianTicketResolutionTest extends TestCase
{
    use RefreshDatabase;

    public function test_technician_can_resolve_ticket_and_record_resolution_time(): void
    {
        $technician = User::create([
            'identity_number' => 'TECH-RESOLVE',
            'name' => 'Teknisi Resolusi',
            'email' => 'technician-resolution@example.test',
            'whatsapp_number' => '08123456789',
            'password' => 'password',
            'role' => 'technician',
        ]);

        $reporter = User::create([
            'identity_number' => 'REPORTER-RESOLVE',
            'name' => 'Pelapor Resolusi',
            'email' => 'reporter-resolution@example.test',
            'whatsapp_number' => '08123456780',
            'password' => 'password',
            'role' => 'user',
        ]);

        $service = Service::create([
            'department_name' => 'Dinas Kesehatan',
            'service_code' => 'RESOLVE-001',
            'name' => 'Layanan Resolusi',
            'status' => 'active',
        ]);

        $ticket = Ticket::create([
            'ticket_no' => 'SLA-RESOLVE-001',
            'user_id' => $reporter->id,
            'service_id' => $service->id,
            'title' => 'Gangguan layanan',
            'description' => 'Gangguan untuk pengujian resolusi.',
            'status' => 'submitted',
        ]);

        $this->actingAs($technician)
            ->put(route('teknisi.tickets.update-status', $ticket->id), [
                'status' => 'resolved',
                'technician' => 'Teknisi Resolusi',
                'technician_notes' => 'Perbaikan telah selesai.',
            ])
            ->assertRedirect(route('teknisi.ticketing'));

        $ticket->refresh();

        $this->assertSame('resolved', $ticket->status);
        $this->assertSame('Teknisi Resolusi', $ticket->technician);
        $this->assertSame('Perbaikan telah selesai.', $ticket->technician_notes);
        $this->assertNotNull($ticket->resolved_at);
    }
}
