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
    public function getComunaIdBySicobId(int $comunaSicobId): ?int
    {
        $id = DB::table('gui.cut_comuna')
            ->where('comuna_sicob_id', $comunaSicobId)
            ->value('id');

        return $id !== null ? (int) $id : null;
    }
    public function insert(array $row): void
    {
        DB::table('cobranzas.cobranza_direccion')->insert($row);
    }
}
