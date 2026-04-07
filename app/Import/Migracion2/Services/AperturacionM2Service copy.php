<?php

namespace App\Import\Migracion2\Services;

use App\Import\Migracion2\Repositories\AperturacionM2Repository;
use App\Import\Migracion2\Repositories\ProductoAperturacionRepository;

final class AperturacionM2Service
{
    public function __construct(
        private readonly ProductoAperturacionRepository $productos,
        private readonly AperturacionM2Repository $repo
    ) {}

    public function insertarDesdeApe(array $apeCampos, ImportContext $ctx, int $deudaId): void
    {
        // $productoTexto = $this->get($apeCampos, 4);
        // $tipoFondo = $this->get($apeCampos, 5);
        // $montoRaw = $this->get($apeCampos, 6);
        // $porcRaw = $this->get($apeCampos, 7);
        // $spIdRaw = $this->get($apeCampos, 8);

        // if ($productoTexto === null || $tipoFondo === null || $spIdRaw === null) {
        //     logger()->warning('APE descartado: campos mínimos nulos', [
        //         'productoTexto' => $productoTexto,
        //         'tipoFondo' => $tipoFondo,
        //         'spIdRaw' => $spIdRaw,
        //         'deudaId' => $deudaId,
        //         'archivo' => $ctx->archivo,
        //     ]);
        //     return;
        // }

        // $tipoAperturacion = $this->productos->getTipoAperturacionByGlosaSicob($productoTexto);
        // if ($tipoAperturacion === null) {
        //     logger()->warning('APE descartado: glosa_sicob sin mapping', [
        //         'productoTexto' => $productoTexto,
        //         'deudaId' => $deudaId,
        //         'archivo' => $ctx->archivo,
        //     ]);
        //     return;
        // }

        // $spId = $this->toInt($spIdRaw);
        // if ($spId === null) {
        //     logger()->warning('APE descartado: sp_id inválido', [
        //         'spIdRaw' => $spIdRaw,
        //         'deudaId' => $deudaId,
        //         'archivo' => $ctx->archivo,
        //     ]);
        //     return;
        // }

        $productoTexto = $this->get($apeCampos, 4);
        $tipoFondo     = $this->get($apeCampos, 5);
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

        // Si spIdRaw viene nulo, lo resolvemos desde COB (cliente_id) -> sp_id
        $spId = $this->toInt($spIdRaw);
        if ($spId === null) {
            $cobranza = $this->get($apeCampos, 1);
            if ($cobranza !== null) {
                $cob = $ctx->getCobForFicha($cobranza);
                $codCliente = (string) ($cob['cliente_id'] ?? '');
                if ($codCliente !== '') {
                    $spId = $ctx->getCachedSpId($codCliente);
                    if ($spId === null) {
                        $spId = $this->productos->getSpIdByCodCliente($codCliente); // 👈 si NO tienes esto, te digo abajo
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

        if ($productoTexto === null || $tipoFondo === null || $spIdRaw === null) {
            return;
        }

        $tipoAperturacion = $this->productos->getTipoAperturacionByGlosaSicob($productoTexto);
        if ($tipoAperturacion === null) {
            return;
        }

        $spId = $this->toInt($spIdRaw);
        if ($spId === null) {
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

    private function toInt(?string $v): ?int
    {
        if ($v === null) return null;
        $s = trim($v);
        $s = ltrim($s, '0');
        if ($s === '') $s = '0';
        if (!preg_match('/^\d+$/', $s)) return null;
        return (int) $s;
    }

    private function toNumeric(?string $v): ?string
    {
        if ($v === null) return null;
        $s = trim($v);
        if ($s === '' || $s === '0') return null;

        // normaliza "1.234,56" o "1234,56" -> "1234.56"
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
        $v = trim((string) $v);
        return $v === '' ? null : $v;
    }
}
