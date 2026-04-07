<?php

namespace App\Import\Migracion2\Repositories;

use Illuminate\Support\Facades\DB;

final class CobranzaAgenciaM2Repository
{
    public function upsertByCobranzaId(int $cobranzaId, int $agenciaId): void
    {
        DB::table('cobranzas.cobranza_agencia')->upsert(
            [
                [
                    'cobranza_id' => $cobranzaId,
                    'agencia_id' => $agenciaId,
                ]
            ],
            ['cobranza_id'],
            ['agencia_id']
        );
    }
}
