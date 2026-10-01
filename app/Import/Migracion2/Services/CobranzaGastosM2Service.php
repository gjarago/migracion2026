<?php

namespace App\Import\Migracion2\Services;

use App\Import\Migracion2\Repositories\CobranzaGastosM2Repository;
use Illuminate\Support\Str;

final class CobranzaGastosM2Service
{
    public function __construct(
        private readonly CobranzaGastosM2Repository $repo
    ) {}

    public function insertarDesdeGas(array $campos, ImportContext $ctx): void
    {
        // GAS|cobranza|receptor_rut|cod_gasto|monto_gasto|fecha_gasto|fecha_dig_gasto|...

        $cobranza = $this->get($campos, 1);
        if ($cobranza === null) {
            return;
        }

        // En tu modelo (opción B), cobranza_id es la ficha
        $cobranzaId = (int) $cobranza;

        $receptorRutRaw = $this->get($campos, 2);
        $codGasto       = $this->get($campos, 3);
        $montoRaw       = $this->get($campos, 4);
        $fechaGastoRaw  = $this->get($campos, 5);
        $fechaDigRaw    = $this->get($campos, 6);
        // $estadoRaw = $this->get($campos, 9);

        $receptorRut = $this->toInt($receptorRutRaw);
        $montoGasto  = $this->toInt($montoRaw);
        $fechaGasto  = $this->toDate($fechaGastoRaw);
        $fechaDig    = $this->toDate($fechaDigRaw);
        // $estadoId = $this->mapEstadoId($estadoRaw);

        $data = [
            'cobranza_id'   => $cobranzaId,
            'receptor_rut'  => $receptorRut,
            'cod_gasto'     => $codGasto,
            'monto_gasto'   => $montoGasto,
            'fecha_gasto'   => $fechaGasto,
            'fecha_dig_gasto' => $fechaDig,
            // 'estado_id'       => $estadoId,
            'id' => (string) Str::uuid(),
        ];

        $this->repo->insert($data);
    }

    private function toInt(?string $raw): ?int
    {
        if ($raw === null) return null;

        $v = preg_replace('/[^0-9]/', '', $raw);
        if ($v === '') return null;

        return (int) $v;
    }

    private function toDate(?string $raw): ?string
    {
        if ($raw === null) return null;

        $raw = trim($raw);
        if ($raw === '') return null;

        // YYYYMMDD
        if (preg_match('/^\d{8}$/', $raw)) {
            $y = substr($raw, 0, 4);
            $m = substr($raw, 4, 2);
            $d = substr($raw, 6, 2);

            // evitar 0000-00-00
            if ($y === '0000' || $m === '00' || $d === '00') {
                return null;
            }

            return "{$y}-{$m}-{$d}";
        }

        // YYYY-MM-DD
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $raw)) {
            if (str_starts_with($raw, '0000-00-00')) {
                return null;
            }
            return $raw;
        }

        return null;
    }

    private function get(array $campos, int $idx): ?string
    {
        $v = $campos[$idx] ?? null;
        if ($v === null) return null;

        $v = trim((string) $v);
        return $v === '' ? null : $v;
    }

    // private function mapEstadoId(?string $raw): ?int
    // {
    //     if ($raw === null || trim($raw) === '') {
    //         return null;
    //     }

    //     return match ((int) trim($raw)) {
    //         0 => 100,
    //         1 => 200,
    //         2 => 300,
    //         5 => 600,
    //         default => null,
    //     };
    // }
}
