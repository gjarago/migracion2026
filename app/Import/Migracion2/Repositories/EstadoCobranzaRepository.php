<?php

namespace App\Import\Migracion2\Repositories;

use Illuminate\Support\Facades\DB;

final class EstadoCobranzaRepository
{
    private ?string $schema = null;

    public function getIdByEstadoUpper(string $estadoUpper): ?int
    {
        $estadoUpper = strtoupper(trim($estadoUpper));
        if ($estadoUpper === '') {
            return null;
        }

        $schema = $this->resolveSchema();
        if ($schema === null) {
            return null;
        }

        $id = DB::table($schema . '.estado_cobranza')
            ->whereRaw("upper(btrim(estado)) = ?", [$estadoUpper])
            ->value('id');

        return $id !== null ? (int) $id : null;
    }

    private function resolveSchema(): ?string
    {
        if ($this->schema !== null) {
            return $this->schema;
        }

        $schema = DB::table('information_schema.tables')
            ->where('table_name', 'estado_cobranza')
            ->orderByRaw("case when table_schema = 'gui' then 0 else 1 end")
            ->value('table_schema');

        $this->schema = $schema ? (string) $schema : null;
        return $this->schema;
    }
}
