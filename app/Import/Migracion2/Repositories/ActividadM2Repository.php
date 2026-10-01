<?php

namespace App\Import\Migracion2\Repositories;

use Illuminate\Support\Facades\DB;

final class ActividadM2Repository
{
    public function insert(array $row): void
    {
        DB::table('actividades.actividad')->insert([
            'cobranza_id' => $row['cobranza_id'],
            'codigo_id'   => $row['codigo_id'],
            'fecha'       => $row['fecha'],
            'usuario_id'  => $row['usuario_id'],
            'digitado'    => $row['digitado'],
            'tipo'        => $row['tipo'],
            'estado_id'   => $row['estado_id'],
            'descripcion' => $row['descripcion'],
            'uuid'        => $row['uuid'],
            'n_uuid'      => $row['n_uuid'],
            'created_at'  => $row['created_at'],
            'updated_at'  => $row['updated_at'],
            'deleted_at'  => $row['deleted_at'],
        ]);
    }
}
