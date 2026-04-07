<?php

namespace App\Import\Migracion2\Repositories;

use Illuminate\Support\Facades\DB;

final class EmpleadorRepository
{
    public function upsert(array $data): void
    {
        $record = [
            'rut' => $data['rut'],
            'dv' => $data['dv'],
            'razon_social' => $data['razon_social'],
            'resolucion_id' => $data['resolucion_id'],
            'remesa_id' => $data['remesa_id'],
        ];

        DB::table('remesas.empleador')->upsert(
            [$record],
            ['rut', 'resolucion_id', 'remesa_id'],
            ['dv', 'razon_social']
        );
    }
}
