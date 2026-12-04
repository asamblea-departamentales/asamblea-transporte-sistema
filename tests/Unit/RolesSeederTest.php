<?php

namespace Tests\Unit;

use Database\Seeders\RolesSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class RolesSeederTest extends TestCase
{
    use DatabaseTransactions;

    public function test_seeder_crea_rol_admin_con_permisos_completos(): void
    {
        $this->seed(RolesSeeder::class);

        $admin = Role::findByName('admin');
        $this->assertNotNull($admin);

        $jefe = Role::findByName('jefe');
        $this->assertNotNull($jefe);

        $this->assertNotEmpty($admin->permissions);
        $this->assertSame(
            $jefe->permissions->pluck('name')->sort()->values()->all(),
            $admin->permissions->pluck('name')->sort()->values()->all()
        );
    }

    public function test_seeder_es_idempotente(): void
    {
        $this->seed(RolesSeeder::class);
        $this->seed(RolesSeeder::class);

        $this->assertSame(1, Role::where('name', 'admin')->count());
        $this->assertSame(1, Role::where('name', 'jefe')->count());
    }
}
