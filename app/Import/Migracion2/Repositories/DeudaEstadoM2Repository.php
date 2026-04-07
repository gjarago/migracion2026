<?php

namespace App\Import\Migracion2\Repositories;

use Illuminate\Support\Facades\DB;

final class DeudaEstadoM2Repository
{
    // public function insertIfNotExists(int $deudaId, ?string $fechaTimestamp, int $estadoId): void
    // {
    //     $q = DB::table('recaudacion.deuda_estado')
    //         ->where('deuda_id', $deudaId)
    //         ->where('estado_id', $estadoId);

    //     if ($fechaTimestamp === null) {
    //         $q->whereNull('fecha');
    //     } else {
    //         $q->where('fecha', $fechaTimestamp);
    //     }

    //     if ($q->exists()) {
    //         return;
    //     }

    //     DB::table('recaudacion.deuda_estado')->insert([
    //         'deuda_id' => $deudaId,
    //         'fecha' => $fechaTimestamp,
    //         'estado_id' => $estadoId,
    //     ]);
    // }

    public function insertIfNotExists(int $deudaId, ?string $fechaTimestamp, int $estadoId): void
    {
        DB::statement(
            'insert into recaudacion.deuda_estado (deuda_id, fecha, estado_id)
             values (?, ?, ?)
             on conflict (deuda_id)
             do update set
                estado_id = excluded.estado_id,
                fecha = coalesce(excluded.fecha, recaudacion.deuda_estado.fecha)',
            [$deudaId, $fechaTimestamp, $estadoId]
        );
    }
}
