<?php

namespace App\Import\Migracion2\Repositories;

use Illuminate\Support\Facades\DB;

final class ResolucionRepository
{
    public function insert(array $data): void
    {
        DB::table('remesas.resolucion')->insertOrIgnore([
            'rut_empleador' => $data['rut_empleador'],
            'cliente' => $data['cliente'],
            'rut_rrll' => $data['rut_rrll'],
            'categoria' => $data['categoria'],
            'periodo' => $data['periodo'],
            'monto' => $data['monto'],
            'remesa_id' => $data['remesa_id'],
            'resolucion' => $data['resolucion'],
            'producto_uid' => $data['producto_uid'],
            'planilla' => $data['planilla'],
            'estado' => $data['estado'],
            'resolucion_norm' => $data['resolucion_norm'],
        ]);
    }
}
