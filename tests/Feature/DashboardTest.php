<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Laravel\Sanctum\Sanctum;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class DashboardTest extends TestCase
{
    use DatabaseTransactions;

    private function setUpRoles(): void
    {
        Role::firstOrCreate(['name' => 'jefe', 'guard_name' => 'web']);
        Role::firstOrCreate(['name' => 'admin', 'guard_name' => 'web']);
        Role::firstOrCreate(['name' => 'operativo', 'guard_name' => 'web']);
        Role::firstOrCreate(['name' => 'super_admin', 'guard_name' => 'web']);
    }

    public function test_summary_returns_counts(): void
    {
        $this->setUpRoles();

        $user = User::factory()->create();
        $user->assignRole('admin');

        Sanctum::actingAs($user);

        $response = $this->getJson('/api/dashboard/summary');

        $response->assertStatus(200);
        $response->assertJsonStructure([
            'pending',
            'in_progress',
            'accepted',
            'completed',
            'by_module' => [
                'transporte' => ['pending', 'in_progress', 'accepted', 'completed'],
                'mantenimiento' => ['pending', 'in_progress', 'accepted', 'completed'],
                'combustible' => ['pending', 'in_progress', 'accepted', 'completed'],
            ],
        ]);
    }

    public function test_recientes_returns_recent(): void
    {
        $this->setUpRoles();

        $user = User::factory()->create();
        $user->assignRole('admin');

        Sanctum::actingAs($user);

        $response = $this->getJson('/api/solicitudes/recientes');

        $response->assertStatus(200);
        $response->assertJsonStructure([
            'data',
        ]);
    }
}
