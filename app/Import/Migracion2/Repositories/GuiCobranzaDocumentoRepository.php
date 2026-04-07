<?php

namespace App\Import\Migracion2\Repositories;

use Illuminate\Support\Facades\DB;

final class GuiCobranzaDocumentoRepository
{
    public function getIdByEstadoUpper(string $estadoUpper): ?int
    {
        $estadoUpper = strtoupper(trim($estadoUpper));
        if ($estadoUpper === '') {
            return null;
        }

        $id = DB::table('gui.estado_documento')
            ->where('estado', $estadoUpper)
            ->value('id');

        return $id !== null ? (int) $id : null;
    }
}
