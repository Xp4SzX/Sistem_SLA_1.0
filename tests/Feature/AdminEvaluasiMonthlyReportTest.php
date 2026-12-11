<?php

namespace Tests\Feature;

use App\Models\Service;
use App\Models\Ticket;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AdminEvaluasiMonthlyReportTest extends TestCase
{
    use RefreshDatabase;

    public function test_monthly_evaluation_report_filters_tickets_by_selected_month(): void
    {
        $admin = User::create([
            'identity_number' => 'MONTHLY-EVAL-ADMIN',
            'name' => 'Admin Evaluasi',
            'email' => 'monthly-eval-admin@example.test',
            'whatsapp_number' => '08123456789',
            'password' => 'password',
            'role' => 'admin',
        ]);

        $reporter = User::create([
            'identity_number' => 'MONTHLY-EVAL-REPORTER',
            'name' => 'Pelapor Evaluasi',
            'email' => 'monthly-eval-report@example.test',
            'whatsapp_number' => '08123456780',
            'password' => 'password',
            'role' => 'user',
        ]);

        $service = Service::create([
            'department_name' => 'Dinas Kesehatan',
            'service_code' => 'MONTHLY-EVAL',
            'name' => 'Layanan Bulanan',
            'status' => 'active',
            'target_sla' => 95.5,
        ]);

        Service::create([
            'department_name' => 'Dinas Pendidikan',
            'service_code' => 'MONTHLY-EMPTY',
            'name' => 'Layanan Tanpa Tiket',
            'status' => 'active',
            'target_sla' => 99.9,
        ]);

        Ticket::create([
            'ticket_no' => 'MONTHLY-2026-01',
            'user_id' => $reporter->id,
            'service_id' => $service->id,
            'title' => 'Tiket Januari',
            'description' => 'Tiket bulan Januari.',
            'status' => 'resolved',
            'created_at' => '2026-01-10 10:00:00',
        ]);

        Ticket::create([
            'ticket_no' => 'MONTHLY-2026-02',
            'user_id' => $reporter->id,
            'service_id' => $service->id,
            'title' => 'Tiket Februari',
            'description' => 'Tiket bulan Februari.',
            'status' => 'submitted',
            'created_at' => '2026-02-10 10:00:00',
        ]);

        $this->actingAs($admin)
            ->get(route('admin.evaluasi', ['month' => '2026-01']))
            ->assertOk()
            ->assertSee('Januari 2026')
            ->assertSee('1 Tiket')
            ->assertSee('Belum ada tiket');

        $this->actingAs($admin)
            ->get(route('admin.evaluasi.pdf', ['month' => '2026-02']))
            ->assertOk()
            ->assertSee('Februari 2026')
            ->assertSee('1 Tiket')
            ->assertSee('95.50%');

        $this->actingAs($admin)
            ->get(route('admin.evaluasi', [
                'month' => '2026-01',
                'status_sla' => 'Terpenuhi',
            ]))
            ->assertOk()
            ->assertSee('Layanan Bulanan')
            ->assertDontSee('Layanan Tanpa Tiket');
    }
}
