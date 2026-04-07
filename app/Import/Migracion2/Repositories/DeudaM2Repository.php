<?php

namespace App\Import\Migracion2\Repositories;

use Illuminate\Support\Facades\DB;

final class DeudaM2Repository
{
    public function insertOrIgnore(array $row): void
    {
        DB::table('remesas.deuda')->insertOrIgnore($row);
    }

    public function insertReturningIdOrFindId(array $row): ?int
    {
        $id = DB::table('remesas.deuda')->insertGetId($row, 'id');
        if ($id) {
            return (int) $id;
        }

        return $this->findIdByNaturalKey($row);
    }

    private function findIdByNaturalKey(array $row): ?int
    {
        $q = DB::table('remesas.deuda')
            ->select('id')
            ->where('numero_interno', $row['numero_interno'])
            ->where('rut_afiliado', $row['rut_afiliado'])
            ->where('periodo', $row['periodo'])
            ->where('resolucion', $row['resolucion'])
            ->where('planilla', $row['planilla'])
            ->where('tipo_producto', $row['tipo_producto'])
            ->where('remesa_id', $row['remesa_id'])
            ->limit(1);

        $id = $q->value('id');
        return $id ? (int) $id : null;
    }

    public function updateAfiliadoById(int $deudaId, ?int $rutAfiliado, ?int $renImponible): void
    {
        $data = [];
        if ($rutAfiliado !== null) {
            $data['rut_afiliado'] = $rutAfiliado;
        }
        if ($renImponible !== null) {
            $data['ren_imponible'] = $renImponible;
        }

        if (empty($data)) {
            return;
        }

        \DB::table('remesas.deuda')
            ->where('id', $deudaId)
            ->update($data);
    }
}
