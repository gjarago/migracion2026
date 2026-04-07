<?php

namespace App\Import\Migracion2\Repositories;

use Illuminate\Support\Facades\DB;

final class CobranzaDeudaM2Repository
{
    public function insertOrIgnore(int $cobranzaId, int $deudaId): void
    {
        DB::table('cobranzas.cobranza_deuda')->insertOrIgnore([
            'cobranza_id' => $cobranzaId,
            'deuda_id' => $deudaId,
        ]);
    }
}
