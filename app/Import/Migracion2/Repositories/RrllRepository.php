<?php

namespace App\Import\Migracion2\Repositories;

use Illuminate\Support\Facades\DB;

final class RrllRepository
{
    public function upsert(array $data): void
    {
        $record = [
            'rut' => $data['rut'],
            'dv' => $data['dv'],
            'nombre' => $data['nombre'],
            'ap_paterno' => $data['ap_paterno'],
            'ap_materno' => $data['ap_materno'],
            'resolucion' => $data['resolucion'],
            'rut_empleador' => $data['rut_empleador'],
            'remesa_id' => $data['remesa_id'],
        ];

        DB::table('remesas.rrll')->upsert(
            [$record],
            ['rut', 'resolucion', 'rut_empleador'],
            ['dv', 'nombre', 'ap_paterno', 'ap_materno', 'remesa_id']
        );
    }
}
