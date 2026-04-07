<?php

namespace App\Import\Migracion2\Repositories;

use Illuminate\Support\Facades\DB;

final class ClienteRepository
{
    public function getSpIdByCodCliente(string $clienteId): ?int
    {
        $row = DB::table('gui.cliente')
            ->select('sp_id')
            ->where('id', $clienteId)
            ->first();

        if (!$row) {
            return null;
        }

        $spId = $row->sp_id;

        return $spId === null ? null : (int) $spId;
    }

    public function getEmpresaIdByCodCliente(string $codCliente): ?int
    {
        $codCliente = trim($codCliente);
        if ($codCliente === '') {
            return null;
        }

        $empresaId = DB::table('gui.cliente')
            ->where('id', $codCliente)
            ->value('empresa_id');

        return $empresaId !== null ? (int) $empresaId : null;
    }
}
