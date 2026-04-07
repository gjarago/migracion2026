<?php

namespace App\Import\Migracion2\Repositories;

use Illuminate\Support\Facades\DB;

final class CobranzaDireccionM2Repository
{
    public function existsByCobranzaId(int $cobranzaId): bool
    {
        return DB::table('cobranzas.cobranza_direccion')
            ->where('cobranza_id', $cobranzaId)
            ->exists();
    }

    public function insert(array $row): void
    {
        DB::table('cobranzas.cobranza_direccion')->insert($row);
    }
}
