<?php

namespace App\Import\Migracion2\Repositories;

use Illuminate\Support\Facades\DB;

final class AfiliadoM2Repository
{
    public function insertOrIgnore(array $row): void
    {
        DB::table('remesas.afiliado')->insertOrIgnore($row);
    }
}
