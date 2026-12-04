<?php

namespace Database\Seeders;

use App\Models\Motorista;
use App\Models\TipoLicencia;
use Illuminate\Database\Seeder;

class MotoristasSeeder extends Seeder
{
    public function run(): void
    {
        // Los motoristas NO tienen usuario de red (LDAP) ni se les pre-crea cuenta en users.
        // Su cuenta se crea al generar el PIN temporal en el panel (ViewMotorista::generarPin)
        // o al activar su cuenta desde la app con expediente + telefono (MotoristaAuthController).
        $motoristas = [
            ['nombre' => 'ALFREDO LOPEZ LOPEZ', 'expediente' => 3500, 'telefono' => '7700-0001'],
            ['nombre' => 'ANGEL ORLANDO ZAPATA RAMIREZ', 'expediente' => 8766, 'telefono' => '7700-0002'],
            ['nombre' => 'BRANDON ADONAY GOMEZ RODAS', 'expediente' => 7870, 'telefono' => '7700-0003'],
            ['nombre' => 'CARLOS ERNESTO VILLACORTA PANAMEÑO', 'expediente' => 187, 'telefono' => '7700-0004'],
            ['nombre' => 'CARLOS ROBERTO ROSALES PEREZ', 'expediente' => 8762, 'telefono' => '7700-0005'],
            ['nombre' => 'JAIME EDGARDO CARRANZA DIMAS', 'expediente' => 1187, 'telefono' => '7700-0006'],
            ['nombre' => 'JORGE HUMBERTO INTERIANO AGUILAR', 'expediente' => 481, 'telefono' => '7700-0007'],
            ['nombre' => 'JOSE ANTONIO BATRES JAIMES', 'expediente' => 7655, 'telefono' => '7700-0008'],
            ['nombre' => 'LUIS ANTONIO RECINOS MONGE', 'expediente' => 209, 'telefono' => '7700-0009'],
            ['nombre' => 'LUIS OSMIN TAMACAS HUEZO', 'expediente' => 1544, 'telefono' => '7700-0010'],
            ['nombre' => 'MARVIN ISAAC SOLIS BENAVIDES', 'expediente' => 6952, 'telefono' => '7700-0011'],
            ['nombre' => 'MIGUEL ANGEL MENJIVAR', 'expediente' => 880, 'telefono' => '7700-0012'],
            ['nombre' => 'NEFTALY AMILCAR RAMIREZ ORELLANA', 'expediente' => 7764, 'telefono' => '7700-0013'],
            ['nombre' => 'NELSON EDGARDO COLORADO', 'expediente' => 2793, 'telefono' => '7700-0014'],
            ['nombre' => 'OSCAR ERNESTO TOBAR ARGUETA', 'expediente' => 4344, 'telefono' => '7700-0015'],
            ['nombre' => 'OSCAR RENE RIVERA REYES', 'expediente' => 8767, 'telefono' => '7700-0016'],
            ['nombre' => 'RICARDO HERRERA MERCADO', 'expediente' => 4369, 'telefono' => '7700-0017'],
            ['nombre' => 'ROBERTO ALEXANDER RIVERA VILLEDA', 'expediente' => 7156, 'telefono' => '7700-0018'],
            ['nombre' => 'ROBERTO CARLOS SARAVIA', 'expediente' => 7158, 'telefono' => '7700-0019'],
            ['nombre' => 'RUBEN ALCIDES POSADA LEMUS', 'expediente' => 4699, 'telefono' => '7700-0020'],
            ['nombre' => 'TOMAS VARELA ALFARO', 'expediente' => 5589, 'telefono' => '7700-0021'],
            ['nombre' => 'VICTOR EMILIO ALVAREZ COLINDRES', 'expediente' => 8014, 'telefono' => '7700-0022'],
        ];

        $tipoLicencia = TipoLicencia::firstOrCreate(
            ['id' => 3],
            ['nombre' => 'LIVIANA', 'activo' => true]
        );

        foreach ($motoristas as $m) {
            $correo = "motorista_{$m['expediente']}@asamblea.gob.sv";

            Motorista::updateOrCreate(
                ['numero_empleado' => $m['expediente']],
                [
                    'tipo_licencia_id' => $tipoLicencia->id,
                    'nombre' => $m['nombre'],
                    'dui' => null,
                    'numero_licencia' => null,
                    'telefono' => $m['telefono'],
                    'correo' => $correo,
                    'radio' => null,
                    'fecha_vencimiento_licencia' => null,
                    'activo' => true,
                ]
            );
        }

        $this->command->info('MotoristasSeeder ejecutado correctamente. 22 motoristas creados (sin cuentas pre-creadas).');
    }
}
