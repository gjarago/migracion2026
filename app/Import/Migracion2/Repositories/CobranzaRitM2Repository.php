<?php

namespace App\Import\Migracion2\Repositories;

use Illuminate\Support\Facades\DB;

final class CobranzaRitM2Repository
{
    public function insert(array $data): void
    {
        DB::table('cobranzas.cobranza_rit')->insert($data);
    }
}
