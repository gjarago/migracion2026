<?php

namespace App\Import\Migracion2\Services;

use App\Import\Migracion2\Repositories\ClienteRepository;
use App\Import\Migracion2\Repositories\ResolucionRepository;
use App\Import\Migracion2\Repositories\GuiCobranzaDocumentoRepository;

final class ResolucionM2Service
{
    public function __construct(
        private readonly ClienteRepository $clientes,
        private readonly ResolucionRepository $repo,
        private readonly GuiCobranzaDocumentoRepository $guiRepo
    ) {}

    public function insertarDesdeDoc(array $docCampos, ImportContext $ctx): void
    {
        $ficha = $this->get($docCampos, 1);
        if (!$ficha) {
            return;
        }

        $cob = $ctx->getCobForFicha($ficha);
        if (!$cob) {
            $ctx->addDocPendiente($ficha, $docCampos);
            return;
        }

        $cobranza      = $this->get($docCampos, 1);
        $monto         = $this->get($docCampos, 2);
        $periodoYYYYMM = $this->get($docCampos, 3);
        $planilla      = $this->get($docCampos, 4);
        $cliente       = $this->get($docCampos, 5);
        $resolucion    = $this->get($docCampos, 7);
        $estadoRaw = $this->get($docCampos, 6);
        $estadoId = null;

        if ($estadoRaw !== null) {
            $estadoUpper = strtoupper(trim($estadoRaw));
            $estadoId = $ctx->getCachedEstadoId($estadoUpper);

            if ($estadoId === null) {
                $estadoId = $this->guiRepo->getIdByEstadoUpper($estadoUpper);
                $ctx->setCachedEstadoId($estadoUpper, $estadoId);
            }
        }



        if ($cobranza === null || $monto === null || $periodoYYYYMM === null || $planilla === null || $cliente === null || $resolucion === null) {
            return;
        }

        $periodo = $this->toPeriodoYYYYMM01($periodoYYYYMM);
        if ($periodo === null) {
            return;
        }

        // if ($cobranza === null || $monto === null || $cliente === null || $resolucion === null) {
        //     return;
        // }


        $clienteIdCob = $cob['cliente_id'];

        $remesaId = $ctx->getCachedSpId($clienteIdCob);
        if ($remesaId === null) {
            $remesaId = $this->clientes->getSpIdByCodCliente($clienteIdCob);
            $ctx->setCachedSpId($clienteIdCob, $remesaId);
        }

        if ($remesaId === null) {
            return;
        }

        // $resolucionNorm = trim((string) $resolucion);
        // $dedupeKey = (string) $cob['rut_empleador'] . '|' . (string) $cliente . '|' . (string) $remesaId . '|' . $resolucionNorm;

        // if ($ctx->hasResolucionKey($dedupeKey)) {
        //     return;
        // }

        // $ctx->markResolucionKey($dedupeKey);

        $this->repo->insert([
            'rut_empleador' => $cob['rut_empleador'],
            'cliente' => $cliente,
            'rut_rrll' => $cob['rut_rrll'],
            'categoria' => 1,
            'periodo' => $periodo,
            'monto' => $monto,
            'remesa_id' => $remesaId,
            'resolucion' => $resolucion,
            'producto_uid' => $cob['producto'],
            'planilla' => $planilla,
            'estado' => $estadoId,
            'resolucion_norm' => trim($resolucion),
        ]);
    }

    private function toPeriodoYYYYMM01(string $yyyymm): ?string
    {
        $yyyymm = trim($yyyymm);
        if (!preg_match('/^\d{6}$/', $yyyymm)) {
            return null;
        }
        return $yyyymm . '01';
    }

    private function get(array $campos, int $idx): ?string
    {
        $v = $campos[$idx] ?? null;
        if ($v === null) return null;
        $v = trim((string) $v);
        return $v === '' ? null : $v;
    }
}
