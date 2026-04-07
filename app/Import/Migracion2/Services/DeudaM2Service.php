<?php

namespace App\Import\Migracion2\Services;

use App\Import\Migracion2\Repositories\ClienteRepository;
use App\Import\Migracion2\Repositories\CobranzaDeudaM2Repository;
use App\Import\Migracion2\Repositories\DeudaM2Repository;

final class DeudaM2Service
{
    public function __construct(
        private readonly ClienteRepository $clientes,
        private readonly DeudaM2Repository $repo,
        private readonly CobranzaDeudaM2Repository $cobranzaDeudaRepo,
        private readonly DeudaEstadoM2Service $deudaEstados,
        private readonly AperturacionM2Service $aperturacion
    ) {}

    public function insertarDesdeDoc(array $docCampos, ImportContext $ctx): void
    {
        $cobranza = $this->get($docCampos, 1);
        if (!$cobranza) {
            return;
        }

        $cob = $ctx->getCobForFicha($cobranza);
        if (!$cob) {
            return;
        }

        $resolucion = $this->get($docCampos, 7);
        $planilla = $this->get($docCampos, 4);
        $periodoYYYYMM = $this->get($docCampos, 3);
        $montoDoc = $this->get($docCampos, 2);

        if ($resolucion === null || $planilla === null || $periodoYYYYMM === null || $montoDoc === null) {
            return;
        }

        $key = $ctx->makeKey($cobranza, $periodoYYYYMM, $resolucion, $planilla);
        if (!$key) {
            return;
        }

        $ctx->addDocDeudaPendiente($key, [
            'cobranza' => $cobranza,
            'periodoYYYYMM' => $periodoYYYYMM,
            'resolucion' => $resolucion,
            'planilla' => $planilla,
            'montoDoc' => $montoDoc,
        ]);

        return;
    }

    public function insertarDesdeAfi(array $afiCampos, ImportContext $ctx): void
    {
        $cobranza = $this->get($afiCampos, 1);
        if (!$cobranza) {
            return;
        }

        $cob = $ctx->getCobForFicha($cobranza);
        if (!$cob) {
            return;
        }

        $resolucion = $this->get($afiCampos, 4);
        $planilla = $this->get($afiCampos, 5);
        $periodoYYYYMM = $this->get($afiCampos, 6);

        $rutAfiliado = $this->get($afiCampos, 7);

        $renImponible = $this->get($afiCampos, 14);
        $montoTotal = $this->get($afiCampos, 16);

        if ($resolucion === null || $planilla === null || $periodoYYYYMM === null || $rutAfiliado === null || $montoTotal === null) {
            return;
        }

        $periodo = $this->toPeriodoYYYYMM01($periodoYYYYMM);
        if ($periodo === null) {
            return;
        }

        $codCliente = (string) ($cob['cliente_id'] ?? '');
        if ($codCliente === '') {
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

        $cobranzaId = $this->toInt($cobranza);
        if ($cobranzaId === null) {
            return;
        }

        $rutAfiliadoInt = $this->toInt($rutAfiliado);

        $row = [
            'monto' => $this->toInt($montoTotal),
            'periodo' => $periodo,
            'rut_afiliado' => $rutAfiliadoInt,
            'rut_empleador' => $this->toInt($cob['rut_empleador'] ?? null),
            'rut_rrll' => $this->toInt($cob['rut_rrll'] ?? null),
            'resolucion' => trim($resolucion),
            'planilla' => trim($planilla),
            'numero_interno' => trim($planilla),
            'ren_imponible' => $this->toInt($renImponible),
            'tipo_producto' => (string) ($cob['producto'] ?? ''),
            'remesa_id' => $remesaId,
        ];

        $deudaId = $this->repo->insertReturningIdOrFindId($row);
        if ($deudaId === null) {
            return;
        }

        $this->cobranzaDeudaRepo->insertOrIgnore($cobranzaId, $deudaId);

        $key = $ctx->makeKey(
            $this->get($afiCampos, 1),
            $this->get($afiCampos, 6),
            $this->get($afiCampos, 4),
            $this->get($afiCampos, 5)
        );

        $doc = $ctx->getDocForKey($key);
        if (!$doc) {
            return;
        }

        if ($key) {
            $ctx->setDeudaIdForKey($key, $deudaId);
            $ctx->addDeudaIdForKey($key, $deudaId);

            if ($rutAfiliadoInt !== null) {
                $ctx->setDeudaIdForKeyRut($key, $rutAfiliadoInt, $deudaId);
            }

            $this->deudaEstados->registrarDeudaParaKey($key, $deudaId, $ctx);

            foreach ($ctx->pullApePendientes($key) as $apeCampos) {
                $targetDeudaId = $deudaId;

                $rutApe = $this->rutFromApe($apeCampos);
                if ($rutApe !== null) {
                    $byRut = $ctx->getDeudaIdForKeyRut($key, $rutApe);
                    if ($byRut !== null) {
                        $targetDeudaId = $byRut;
                    }
                }

                $this->aperturacion->insertarDesdeApe($apeCampos, $ctx, $targetDeudaId);
            }
        }
    }

    public function actualizarAfiliadoDesdeAfi(array $afiCampos, ImportContext $ctx): void
    {
        $cobranza = $this->get($afiCampos, 1);
        $resolucion = $this->get($afiCampos, 4);
        $planilla = $this->get($afiCampos, 5);
        $periodoYYYYMM = $this->get($afiCampos, 6);

        if (!$cobranza || !$periodoYYYYMM || !$resolucion || !$planilla) {
            return;
        }

        $key = $ctx->makeKey($cobranza, $periodoYYYYMM, $resolucion, $planilla);
        if (!$key) {
            return;
        }

        $deudaId = $ctx->getDeudaIdForKey($key);
        if ($deudaId === null) {
            return;
        }

        $rutAfiliado = $this->toInt($this->get($afiCampos, 7));
        $renImponible = $this->toInt($this->get($afiCampos, 14));

        if ($rutAfiliado === null && $renImponible === null) {
            return;
        }

        $this->repo->updateAfiliadoById($deudaId, $rutAfiliado, $renImponible);

        if ($rutAfiliado !== null) {
            $ctx->setDeudaIdForKeyRut($key, $rutAfiliado, $deudaId);
        }
    }

    public function flushDeudasDocPendientes(ImportContext $ctx): void
    {
        $pendientes = $ctx->pullDocDeudaPendientes();
        if (empty($pendientes)) {
            return;
        }

        foreach ($pendientes as $key => $p) {
            if ($ctx->keyConAfi($key)) {
                continue;
            }

            $cobranza = $p['cobranza'] ?? null;
            $periodoYYYYMM = $p['periodoYYYYMM'] ?? null;
            $resolucion = $p['resolucion'] ?? null;
            $planilla = $p['planilla'] ?? null;
            $montoDoc = $p['montoDoc'] ?? null;

            if (!$cobranza || !$periodoYYYYMM || $resolucion === null || $planilla === null || $montoDoc === null) {
                continue;
            }

            $cob = $ctx->getCobForFicha($cobranza);
            if (!$cob) {
                continue;
            }

            $periodo = $this->toPeriodoYYYYMM01($periodoYYYYMM);
            if ($periodo === null) {
                continue;
            }

            $codCliente = (string) ($cob['cliente_id'] ?? '');
            if ($codCliente === '') {
                continue;
            }

            $remesaId = $ctx->getCachedSpId($codCliente);
            if ($remesaId === null) {
                $remesaId = $this->clientes->getSpIdByCodCliente($codCliente);
                $ctx->setCachedSpId($codCliente, $remesaId);
            }
            if ($remesaId === null) {
                continue;
            }

            $cobranzaId = $this->toInt($cobranza);
            if ($cobranzaId === null) {
                continue;
            }

            $row = [
                'monto' => $this->toInt($montoDoc),
                'periodo' => $periodo,
                'rut_afiliado' => null,
                'rut_empleador' => $this->toInt($cob['rut_empleador'] ?? null),
                'rut_rrll' => $this->toInt($cob['rut_rrll'] ?? null),
                'resolucion' => trim((string) $resolucion),
                'planilla' => trim((string) $planilla),
                'numero_interno' => trim((string) $planilla),
                'ren_imponible' => null,
                'tipo_producto' => (string) ($cob['producto'] ?? ''),
                'remesa_id' => $remesaId,
            ];

            $deudaId = $this->repo->insertReturningIdOrFindId($row);
            if ($deudaId === null) {
                continue;
            }

            $this->cobranzaDeudaRepo->insertOrIgnore($cobranzaId, $deudaId);

            $ctx->setDeudaIdForKey($key, $deudaId);
            $ctx->addDeudaIdForKey($key, $deudaId);

            $this->deudaEstados->registrarDeudaParaKey($key, $deudaId, $ctx);

            foreach ($ctx->pullApePendientes($key) as $apeCampos) {
                $targetDeudaId = $deudaId;

                $rutApe = $this->rutFromApe($apeCampos);
                if ($rutApe !== null) {
                    $byRut = $ctx->getDeudaIdForKeyRut($key, $rutApe);
                    if ($byRut !== null) {
                        $targetDeudaId = $byRut;
                    }
                }

                $this->aperturacion->insertarDesdeApe($apeCampos, $ctx, $targetDeudaId);
            }
        }
    }

    private function rutFromApe(array $apeCampos): ?int
    {
        $rutRaw = $apeCampos[2] ?? null;
        if ($rutRaw === null) return null;

        $s = trim((string) $rutRaw);
        if ($s === '') return null;

        $s = preg_replace('/[^0-9]/', '', $s);
        $s = ltrim($s, '0');
        if ($s === '') return null;

        return (int) $s;
    }

    private function toPeriodoYYYYMM01(string $yyyymm): ?string
    {
        $yyyymm = trim($yyyymm);
        $yyyymm = preg_replace('/[^0-9]/', '', $yyyymm);
        if (!preg_match('/^\d{6}$/', $yyyymm)) {
            return null;
        }
        return $yyyymm . '01';
    }

    private function toInt($v): ?int
    {
        if ($v === null) return null;
        $s = trim((string) $v);
        if ($s === '') return null;
        $s = preg_replace('/[^0-9\-]/', '', $s);
        if ($s === '' || $s === '-') return null;
        return (int) $s;
    }

    private function get(array $campos, int $idx): ?string
    {
        $v = $campos[$idx] ?? null;
        if ($v === null) return null;
        $v = trim((string) $v);
        return $v === '' ? null : $v;
    }
}