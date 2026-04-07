<?php

namespace App\Import\Migracion2\Repositories;

use Illuminate\Support\Facades\DB;

final class CobranzaEstadoM2Repository
{
    public function upsertByCobranzaId(int $cobranzaId, ?int $estadoId): void
    {
        DB::table('cobranzas.cobranza_estado')->upsert(
            [
                [
                    'cobranza_id' => $cobranzaId,
                    'estado_id' => $estadoId,
                ]
            ],
            ['cobranza_id'],
            ['estado_id']
        );
    }
}
