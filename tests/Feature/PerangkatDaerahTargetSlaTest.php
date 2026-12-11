<?php

namespace Tests\Feature;

use App\Models\DinasAdmin;
use App\Models\Service;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PerangkatDaerahTargetSlaTest extends TestCase
{
    use RefreshDatabase;

    public function test_target_sla_is_saved_and_used_by_evaluation_reports(): void
    {
        DinasAdmin::create([
            'nama_dinas' => 'Dinas Kesehatan',
            'name' => 'Admin Kesehatan',
            'email' => 'kesehatan@example.test',
            'whatsapp' => '08123456789',
            'penanggung_jawab' => 'Penanggung Jawab',
            'password' => 'password',
        ]);

        $admin = User::create([
            'identity_number' => 'TARGET-SLA-ADMIN',
            'name' => 'Admin Kesehatan',
            'email' => 'kesehatan@example.test',
            'whatsapp_number' => '08123456789',
            'password' => 'password',
            'role' => 'admin_dinas',
        ]);

        $this->actingAs($admin)
            ->post(route('perangkat-daerah.layanandigital.store'), [
                'name' => 'Layanan Kesehatan',
                'service_code' => 'KES-TARGET',
                'department_name' => 'Dinas Kesehatan',
                'type' => 'pelayanan_publik',
                'status' => 'active',
                'target_sla' => 95.5,
                'resolution_time' => '4 jam',
            ])
            ->assertRedirect(route('perangkat-daerah.layanandigital'));

        $this->assertDatabaseHas('services', [
            'service_code' => 'KES-TARGET',
            'target_sla' => 95.5,
            'resolution_time' => '4 jam',
        ]);

        $this->actingAs($admin)
            ->get(route('perangkat-daerah.evaluasi.index'))
            ->assertOk()
            ->assertSee('95.50%')
            ->assertSee('Terpenuhi');

        $this->actingAs($admin)
            ->get(route('perangkat-daerah.evaluasi.cetak'))
            ->assertOk()
            ->assertSee('95.50%')
            ->assertSee('Target SLA ditentukan masing-masing layanan.');
    }

    public function test_target_sla_must_be_between_zero_and_one_hundred(): void
    {
        $admin = User::create([
            'identity_number' => 'TARGET-SLA-INVALID',
            'name' => 'Admin Dinas',
            'email' => 'invalid-target@example.test',
            'whatsapp_number' => '08123456789',
            'password' => 'password',
            'role' => 'admin_dinas',
        ]);

        $this->actingAs($admin)
            ->post(route('perangkat-daerah.layanandigital.store'), [
                'name' => 'Layanan Invalid',
                'service_code' => 'INVALID-TARGET',
                'department_name' => 'Dinas Test',
                'type' => 'pelayanan_publik',
                'status' => 'active',
                'target_sla' => 101,
                'resolution_time' => '8 jam',
            ])
            ->assertSessionHasErrors('target_sla');
    }

    public function test_resolution_time_can_be_updated_from_the_service_form(): void
    {
        $admin = User::create([
            'identity_number' => 'RESOLUTION-TIME-ADMIN',
            'name' => 'Admin Dinas',
            'email' => 'resolution-time@example.test',
            'whatsapp_number' => '08123456789',
            'password' => 'password',
            'role' => 'admin_dinas',
        ]);

        $service = Service::create([
            'department_name' => 'Dinas Test',
            'service_code' => 'RESOLUTION-TIME',
            'name' => 'Layanan Resolusi',
            'type' => 'pelayanan_publik',
            'status' => 'active',
            'target_sla' => 99.9,
            'resolution_time' => '8 jam',
        ]);

        $this->actingAs($admin)
            ->put(route('perangkat-daerah.layanandigital.update', $service), [
                'name' => 'Layanan Resolusi',
                'service_code' => 'RESOLUTION-TIME',
                'department_name' => 'Dinas Test',
                'type' => 'pelayanan_publik',
                'status' => 'active',
                'target_sla' => 99.9,
                'resolution_time' => '2 hari',
            ])
            ->assertRedirect(route('perangkat-daerah.layanandigital'));

        $this->assertDatabaseHas('services', [
            'id' => $service->id,
            'resolution_time' => '2 hari',
        ]);
    }
}
