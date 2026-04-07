<?php

namespace App\Import\Migracion2\Repositories;

use Illuminate\Support\Facades\DB;

final class UsuarioSicobRepository
{
    public function getRutByUsuarioSicob(string $usuarioSicob): ?int
    {
        $usuarioSicob = trim($usuarioSicob);
        if ($usuarioSicob === '') {
            return null;
        }

        $rut = DB::table('gui.usuario_sicob')
            ->whereRaw('upper(btrim(usuario_sicob)) = ?', [strtoupper($usuarioSicob)])
            ->value('rut');

        if ($rut === null) {
            return null;
        }

        return (int) $rut;
    }
}
