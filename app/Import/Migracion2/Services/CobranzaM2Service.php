<?php

namespace App\Import\Migracion2\Services;

use App\Import\Migracion2\Repositories\ClienteRepository;
use App\Import\Migracion2\Repositories\CobranzaM2Repository;
use Illuminate\Support\Facades\DB;

final class CobranzaM2Service
{
    public function __construct(
        private readonly ClienteRepository $clientes,
        private readonly CobranzaM2Repository $repo
    ) {}

    public function insertarDesdeCob(array $cobCampos, ImportContext $ctx): void
    {
        $cobranzaId = $this->toInt($this->get($cobCampos, 1));
        $rutEmpleador = $this->toInt($this->get($cobCampos, 2));
        $codCliente = $this->get($cobCampos, 7);
        $producto = $this->get($cobCampos, 8);
        $fechaRaw = $this->get($cobCampos, 9);
        $resolucion = $this->get($cobCampos, 10);

        if ($cobranzaId === null || $rutEmpleador === null || $codCliente === null || $producto === null || $fechaRaw === null || $resolucion === null) {
            return;
        }

        $fecha = $this->toDateYYYYMMDD($fechaRaw);
        if ($fecha === null) {
            return;
        }

        $empresaId = $ctx->getCachedEmpresaId($codCliente);
        if ($empresaId === null) {
            $empresaId = $this->clientes->getEmpresaIdByCodCliente($codCliente);
            $ctx->setCachedEmpresaId($codCliente, $empresaId);
        }
        if ($empresaId === null) {
            return;
        }

        $remesaId = $ctx->getCachedSpId($codCliente);
        if ($remesaId === null) {
            $remesaId = $this->clientes->getSpIdByCodCliente($codCliente);
            $ctx->setCachedSpId($codCliente, $remesaId);
        }
        if ($remesaId === null) {
            return;
        }

        $row = [
            'id' => $cobranzaId,
            'rut_empleador' => $rutEmpleador,
            'cliente' => $empresaId,
            'categoria_id' => $producto,
            'producto_id' => $codCliente,
            'fecha' => $fecha,
            'resolucion' => $resolucion,
            'remesa_id' => $remesaId,
        ];

        // if ($this->repo->existsNatural($row)) {
        //     return;
        // }

        if (DB::table('cobranzas.cobranza')->where('id', $cobranzaId)->exists()) {
            return;
        }


        $this->repo->insert($row);
    }

    private function toDateYYYYMMDD(string $raw): ?string
    {
        $raw = trim($raw);
        if ($raw === '' || $raw === '0') return null;

        if (!preg_match('/^\d{8}$/', $raw)) {
            return null;
        }

        $y = substr($raw, 0, 4);
        $m = substr($raw, 4, 2);
        $d = substr($raw, 6, 2);
        return "{$y}-{$m}-{$d}";
    }

    private function toInt(?string $v): ?int
    {
        if ($v === null) return null;
        $s = trim($v);
        $s = ltrim($s, '0');
        if ($s === '') $s = '0';
        if (!preg_match('/^\d+$/', $s)) return null;
        return (int) $s;
    }

    private function get(array $campos, int $idx): ?string
    {
        $v = $campos[$idx] ?? null;
        if ($v === null) return null;
        $v = trim((string)$v);
        return $v === '' ? null : $v;
    }
}
