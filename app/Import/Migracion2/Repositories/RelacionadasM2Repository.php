<?php

namespace App\Import\Migracion2\Repositories;

use Illuminate\Support\Facades\DB;

final class RelacionadasM2Repository
{
    public function existsPair(int $cobranzaCabeza, int $relacionada): bool
    {
        return DB::table('cobranzas.relacionadas')
            ->where('cobranza_cabeza', $cobranzaCabeza)
            ->where('relacionada', $relacionada)
            ->exists();
    }

    public function insert(int $cobranzaCabeza, int $relacionada): void
    {
        DB::table('cobranzas.relacionadas')->insert([
            'cobranza_cabeza' => $cobranzaCabeza,
            'relacionada' => $relacionada,
        ]);
    }
}
