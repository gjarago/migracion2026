<?php

namespace App\Import\Migracion2\Services;

use App\Import\Migracion2\Repositories\AperturacionM2Repository;
use App\Import\Migracion2\Repositories\ClienteRepository;
use App\Import\Migracion2\Repositories\ProductoAperturacionRepository;

final class AperturacionM2Service
{
    public function __construct(
        private readonly ProductoAperturacionRepository $productos,
        private readonly AperturacionM2Repository $repo,
        private readonly ClienteRepository $clientes
    ) {}

    public function insertarDesdeApe(array $apeCampos, ImportContext $ctx, int $deudaId): void
    {
        $productoTexto = $this->get($apeCampos, 4);
        $tipoFondo     = $this->get($apeCampos, 5);

        if ($tipoFondo !== null && strtoupper(trim($tipoFondo)) === 'M') {
            $tipoFondo = 'CIC';
        }

        $montoRaw      = $this->get($apeCampos, 6);
        $porcRaw       = $this->get($apeCampos, 7);
        $spIdRaw       = $this->get($apeCampos, 8);

        if ($productoTexto === null || $tipoFondo === null) {
            logger()->warning('APE descartado: faltan producto/tipoFondo', [
                'productoTexto' => $productoTexto,
                'tipoFondo' => $tipoFondo,
                'spIdRaw' => $spIdRaw,
                'deudaId' => $deudaId,
                'archivo' => $ctx->archivo,
            ]);
            return;
        }

        $productoTextoNorm = $this->normTexto($productoTexto);

        $tipoAperturacion = $this->productos->getTipoAperturacionByGlosaSicob($productoTextoNorm);
        if ($tipoAperturacion === null) {
            logger()->warning('APE descartado: glosa_sicob sin mapping', [
                'productoTexto' => $productoTexto,
                'productoTextoNorm' => $productoTextoNorm,
                'deudaId' => $deudaId,
                'archivo' => $ctx->archivo,
            ]);
            return;
        }

        $spId = $this->toInt($spIdRaw);

        if ($spId === null) {
            $cobranza = $this->get($apeCampos, 1);
            if ($cobranza !== null) {
                $cob = $ctx->getCobForFicha($cobranza);
                $codCliente = (string) ($cob['cliente_id'] ?? '');

                if ($codCliente !== '') {
                    $spId = $ctx->getCachedSpId($codCliente);

                    if ($spId === null) {
                        $spId = $this->clientes->getSpIdByCodCliente($codCliente);
                        $ctx->setCachedSpId($codCliente, $spId);
                    }
                }
            }
        }

        if ($spId === null) {
            logger()->warning('APE descartado: sp_id no resoluble', [
                'spIdRaw' => $spIdRaw,
                'deudaId' => $deudaId,
                'archivo' => $ctx->archivo,
            ]);
            return;
        }

        $monto = $this->toNumeric($montoRaw);
        $porcentaje = $this->toNumeric($porcRaw);

        $row = [
            'deuda_id' => $deudaId,
            'tipo_aperturacion' => $tipoAperturacion,
            'fondo_id' => $tipoFondo,
            'monto' => $monto,
            'porcentaje' => $porcentaje,
            'sp_id' => $spId,
        ];

        if ($this->repo->existsNatural($row)) {
            return;
        }

        $this->repo->insert($row);
    }

    private function normTexto(string $s): string
    {
        $s = str_replace("\xC2\xA0", ' ', $s);
        $s = trim($s);
        $s = preg_replace('/\s+/', ' ', $s);
        return $s ?? '';
    }

    private function toInt(?string $v): ?int
    {
        if ($v === null) return null;

        $s = trim(str_replace("\xC2\xA0", ' ', (string) $v));
        $s = ltrim($s, '0');
        if ($s === '') $s = '0';

        if (!preg_match('/^\d+$/', $s)) return null;

        return (int) $s;
    }

    private function toNumeric(?string $v): ?string
    {
        if ($v === null) return null;

        $s = trim(str_replace("\xC2\xA0", ' ', (string) $v));
        if ($s === '' || $s === '0') return null;

        $s = str_replace([' ', "\t"], '', $s);

        if (str_contains($s, ',') && str_contains($s, '.')) {
            $s = str_replace('.', '', $s);
            $s = str_replace(',', '.', $s);
        } else {
            $s = str_replace(',', '.', $s);
        }

        if (!preg_match('/^-?\d+(\.\d+)?$/', $s)) {
            return null;
        }

        return $s;
    }

    private function get(array $campos, int $idx): ?string
    {
        $v = $campos[$idx] ?? null;
        if ($v === null) return null;

        $v = trim(str_replace("\xC2\xA0", ' ', (string) $v));
        return $v === '' ? null : $v;
    }
}
