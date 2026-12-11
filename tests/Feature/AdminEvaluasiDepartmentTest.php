<?php

namespace Tests\Feature;

use App\Models\Service;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AdminEvaluasiDepartmentTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_evaluation_pages_show_the_service_department_name(): void
    {
        $admin = User::create([
            'identity_number' => 'EVALUASI-ADMIN',
            'name' => 'Admin Evaluasi',
            'email' => 'evaluasi-admin@example.test',
            'whatsapp_number' => '08123456789',
            'password' => 'password',
            'role' => 'admin',
        ]);

        Service::create([
            'department_name' => 'Dinas Kesehatan',
            'service_code' => 'EVAL001',
            'name' => 'Layanan Evaluasi',
            'status' => 'active',
            'target_sla' => 95.5,
        ]);

        $this->actingAs($admin)
            ->get(route('admin.evaluasi'))
            ->assertOk()
            ->assertSee('Dinas Kesehatan');

        $this->actingAs($admin)
            ->get(route('admin.evaluasi.pdf'))
            ->assertOk()
            ->assertSee('Dinas Kesehatan')
            ->assertSee('95.50%');
    }

    public function test_admin_evaluation_period_matches_the_selected_date_filters(): void
    {
        $admin = User::create([
            'identity_number' => 'EVALUASI-PERIOD-ADMIN',
            'name' => 'Admin Evaluasi Periode',
            'email' => 'evaluasi-period-admin@example.test',
            'whatsapp_number' => '08123456789',
            'password' => 'password',
            'role' => 'admin',
        ]);

        Service::create([
            'department_name' => 'Dinas Kesehatan',
            'service_code' => 'EVAL002',
            'name' => 'Layanan Periode',
            'status' => 'active',
        ]);

        $periods = [
            ['filters' => [], 'label' => 'Semua Periode'],
            ['filters' => ['start_date' => '2026-05-10'], 'label' => 'Sejak 10 Mei 2026'],
            ['filters' => ['end_date' => '2026-06-10'], 'label' => 'Sampai 10 Juni 2026'],
            [
                'filters' => [
                    'start_date' => '2026-05-10',
                    'end_date' => '2026-06-10',
                ],
                'label' => '10 Mei 2026 - 10 Juni 2026',
            ],
        ];

        foreach ($periods as $period) {
            $this->actingAs($admin)
                ->get(route('admin.evaluasi', $period['filters']))
                ->assertOk()
                ->assertSee($period['label']);
        }
    }
}
