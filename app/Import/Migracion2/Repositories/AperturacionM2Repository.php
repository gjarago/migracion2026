<?php

namespace App\Import\Migracion2\Repositories;

use Illuminate\Support\Facades\DB;

final class AperturacionM2Repository
{
    public function existsNatural(array $row): bool
    {
        $q = DB::table('remesas.aperturacion')
            ->where('deuda_id', $row['deuda_id'])
            ->where('tipo_aperturacion', $row['tipo_aperturacion'])
            ->where('fondo_id', $row['fondo_id'])
            ->where('sp_id', $row['sp_id']);

        if ($row['monto'] === null) {
            $q->whereNull('monto');
        } else {
            $q->where('monto', $row['monto']);
        }

        if ($row['porcentaje'] === null) {
            $q->whereNull('porcentaje');
        } else {
            $q->where('porcentaje', $row['porcentaje']);
        }

        return $q->exists();
    }

    public function insert(array $row): void
    {
        \DB::table('remesas.aperturacion')->insert($row);
    }
}
