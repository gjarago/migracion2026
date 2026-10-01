<?php

namespace App\Import\Migracion2\Repositories;

use Illuminate\Support\Facades\DB;

final class CobranzaCausaHistoriaM2Repository
{
    public function insert(array $data): void
    {
        DB::table('cobranzas.cobranza_causa_historia')->insert($data);
    }
}