<?php

namespace App\Import\Migracion2\Repositories;

use Illuminate\Support\Facades\DB;

final class CobranzaRrllM2Repository
{
    public function updateOrInsertByCobranzaId(int $cobranzaId, int $rut, string $nombre, bool $vigente): void
    {
        DB::table('cobranzas.cobranza_rrll')->updateOrInsert(
            ['cobranza_id' => $cobranzaId],
            [
                'rut' => $rut,
                'nombre' => $nombre,
                'vigente' => $vigente,
            ]
        );
    }
}
