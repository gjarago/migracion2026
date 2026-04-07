<?php

namespace App\Import\Migracion2\Repositories;

use Illuminate\Support\Facades\DB;

final class CobranzaM2Repository
{
    public function existsNatural(array $row): bool
    {
        return DB::table('cobranzas.cobranza')
            ->where('rut_empleador', $row['rut_empleador'])
            ->where('cliente', $row['cliente'])
            ->where('producto_id', $row['producto_id'])
            ->where('fecha', $row['fecha'])
            ->where('resolucion', $row['resolucion'])
            ->where('remesa_id', $row['remesa_id'])
            ->exists();
    }

    public function insert(array $row): void
    {
        DB::table('cobranzas.cobranza')->insert($row);
    }
}
