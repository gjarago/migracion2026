<?php

namespace App\Import\Migracion2\Repositories;

use Illuminate\Support\Facades\DB;

final class ProductoAperturacionRepository
{
    public function getTipoAperturacionByGlosaSicob(string $glosa): ?string
    {
        $glosa = trim($glosa);
        if ($glosa === '') {
            return null;
        }

        $val = DB::table('gui.producto_aperturacion')
            ->whereRaw('upper(btrim(glosa_sicob)) = ?', [strtoupper(trim($glosa))])
            ->value('tipo_aperturacion');

        if ($val === null) {
            return null;
        }

        $val = trim((string) $val);
        return $val === '' ? null : $val;
    }
}
