<?php

namespace App\Import\Migracion2\Repositories;

use Illuminate\Support\Facades\DB;

final class VariableM2Repository
{
    public function insert(array $row): void
    {
        // DB::table('actividades.variable')->insert([
        //     'variables' => $row['variables'],           // json string o array -> lo mandamos ya serializado
        //     'actividad_uuid' => $row['actividad_uuid'],
        //     'usuario_id' => $row['usuario_id'],
        //     'created_at' => $row['created_at'],
        //     'updated_at' => $row['updated_at'],
        // ]);
        DB::table('actividades.variable')->upsert(
            [[
                'actividad_uuid' => $row['actividad_uuid'],
                'variables'      => $row['variables'],
                'usuario_id'     => $row['usuario_id'],
                'created_at'     => $row['created_at'],
                'updated_at'     => $row['updated_at'],
            ]],
            ['actividad_uuid'],                 // key única
            ['variables', 'usuario_id', 'updated_at']  // campos que se actualizan
        );
    }
}
