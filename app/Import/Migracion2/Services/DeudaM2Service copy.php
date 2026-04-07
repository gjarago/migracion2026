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

    /**
     * NUEVO: La deuda se crea desde DOC (no depende de AFI).
     *
     * Layout DOC (0-based) ya confirmado por ti:
     * c[1] cobranza
     * c[2] monto
     * c[3] periodo YYYYMM
     * c[4] planilla
     * c[5] cod_cliente
     * c[6] estado (para deuda_estado_m2 lo procesa DeudaEstadoM2Service en otro lado, pero aquí hacemos registrarDeudaParaKey)
     * c[7] resolucion
     * c[8] fecha_emision (fallback fecha)
     * c[10] fecha_pago (prioridad fecha)
     */
    public function insertarDesdeDoc(array $docCampos, ImportContext $ctx): void
    {
        $cobranza = $this->get($docCampos, 1);
        if (!$cobranza) {
            return;
        }

        $cob = $ctx->getCobForFicha($cobranza);
        if (!$cob) {
            // Si COB aún no llegó, no podemos armar rut_empleador/rrll/producto/remesa_id.
            // En tu sistema, DOC ya queda pendiente contra COB en ResolucionM2Service.
            // Aquí, como mínimo, no creamos deuda hasta tener COB.
            // (Si quieres, podemos implementar docPendienteDeuda como hicimos con DOC, pero por ahora mantengo simple.)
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

        // Guardar DOC para decidir al final (si no hubo AFI, se inserta cabecera)
        $ctx->addDocDeudaPendiente($key, [
            'cobranza' => $cobranza,
            'periodoYYYYMM' => $periodoYYYYMM,
            'resolucion' => $resolucion,
            'planilla' => $planilla,
            'montoDoc' => $montoDoc,
        ]);

        return; // <- IMPORTANTE: DOC no inserta deuda aquí


        $key = $ctx->makeKey($cobranza, $periodoYYYYMM, $resolucion, $planilla);
        if ($key && $ctx->keyConAfi($key)) {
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

        $row = [
            'monto' => $this->toInt($montoDoc),
            'periodo' => $periodo,
            // AFI puede no venir: rut_afiliado queda null
            'rut_afiliado' => null,
            'rut_empleador' => $this->toInt($cob['rut_empleador'] ?? null),
            'rut_rrll' => $this->toInt($cob['rut_rrll'] ?? null),
            'resolucion' => trim($resolucion),
            'planilla' => trim($planilla),
            'numero_interno' => trim($planilla),
            // AFI puede no venir: ren_imponible queda null
            'ren_imponible' => null,
            // tipo_producto viene desde COB (tu “producto”)
            'tipo_producto' => (string) ($cob['producto'] ?? ''),
            'remesa_id' => $remesaId,
        ];

        $deudaId = $this->repo->insertReturningIdOrFindId($row);
        if ($deudaId === null) {
            return;
        }

        // asociar deuda con cobranza (sin duplicar)
        $this->cobranzaDeudaRepo->insertOrIgnore($cobranzaId, $deudaId);

        // Key para deuda_estado/ape pendientes = cobranza|periodoYYYYMM|resolucion|planilla
        // $key = $ctx->makeKey(
        //     $this->get($docCampos, 1),
        //     $this->get($docCampos, 3),
        //     $this->get($docCampos, 7),
        //     $this->get($docCampos, 4)
        // );

        if ($key) {
            $ctx->setDeudaIdForKey($key, $deudaId);
            $this->deudaEstados->registrarDeudaParaKey($key, $deudaId, $ctx);

            foreach ($ctx->pullApePendientes($key) as $apeCampos) {
                $this->aperturacion->insertarDesdeApe($apeCampos, $ctx, $deudaId);
            }
        }
    }

    /**
     * AFI queda como complemento (si llega).
     * Mantengo tu lógica actual, pero ahora ya no es el "trigger" principal.
     */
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
        

        $row = [
            // 'monto' => $this->toInt($montoTotal),
            'monto' => $this->toInt($montoDoc),
            'periodo' => $periodo,
            'rut_afiliado' => $this->toInt($rutAfiliado),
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

        

        if ($key) {
            $ctx->setDeudaIdForKey($key, $deudaId);

            $this->deudaEstados->registrarDeudaParaKey($key, $deudaId, $ctx);

            foreach ($ctx->pullApePendientes($key) as $apeCampos) {
                $this->aperturacion->insertarDesdeApe($apeCampos, $ctx, $deudaId);
            }
        }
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
            return; // todavía no existe deuda para esa key
        }

        $rutAfiliado = $this->toInt($this->get($afiCampos, 7));
        $renImponible = $this->toInt($this->get($afiCampos, 14));

        // Si no viene rut afiliado, no hacemos nada
        if ($rutAfiliado === null && $renImponible === null) {
            return;
        }

        $this->repo->updateAfiliadoById($deudaId, $rutAfiliado, $renImponible);
    }

    public function flushDeudasDocPendientes(ImportContext $ctx): void
    {
        $pendientes = $ctx->pullDocDeudaPendientes();
        if (empty($pendientes)) {
            return;
        }

        foreach ($pendientes as $key => $p) {
            if ($ctx->keyConAfi($key)) {
                continue; // hubo AFI, NO crear cabecera DOC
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
                'numero_interno' => trim((string) $planilla), // como pediste
                'ren_imponible' => null,
                'tipo_producto' => (string) ($cob['producto'] ?? ''),
                'remesa_id' => $remesaId,
            ];

            $deudaId = $this->repo->insertReturningIdOrFindId($row);
            if ($deudaId === null) {
                continue;
            }

            $this->cobranzaDeudaRepo->insertOrIgnore($cobranzaId, $deudaId);

            // conservar comportamiento actual: registrar estado/ape pendientes por key
            $ctx->setDeudaIdForKey($key, $deudaId);
            $this->deudaEstados->registrarDeudaParaKey($key, $deudaId, $ctx);

            foreach ($ctx->pullApePendientes($key) as $apeCampos) {
                $this->aperturacion->insertarDesdeApe($apeCampos, $ctx, $deudaId);
            }
        }
    }
}
