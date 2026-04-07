<?php

namespace App\Import\Migracion2\Services;

final class ImportContext
{
    private array $cobByFicha = [];
    private array $docPendienteByFicha = [];

    private array $cacheSpIdByCodCliente = [];
    private array $cacheEmpresaIdByCodCliente = [];
    // private array $keysConAfi = [];

    /**
     * DOC indexado por key compuesta:
     * key = cobranza|periodo|resolucion|planilla
     */
    private array $docByKey = [];

    /**
     * AFI pendientes por key (pueden ser muchos por la misma key)
     * key => [afiRow1, afiRow2, ...]
     */
    private array $afiPendientesByKey = [];

    /**
     * Índice auxiliar para poder flushear AFI cuando llegue COB:
     * ficha(cobranza) => [key1 => true, key2 => true, ...]
     */
    private array $afiKeysByFicha = [];

    private array $cacheRutByUsuarioSicob = [];

    public function getCachedRutByUsuarioSicob(string $usuarioSicob): ?int
    {
        $k = strtoupper(trim($usuarioSicob));
        if ($k === '') return null;

        return $this->cacheRutByUsuarioSicob[$k] ?? null;
    }

    public function setCachedRutByUsuarioSicob(string $usuarioSicob, ?int $rut): void
    {
        $k = strtoupper(trim($usuarioSicob));
        if ($k === '') return;

        $this->cacheRutByUsuarioSicob[$k] = $rut;
    }

    public function __construct(
        public readonly string $cliente,
        public readonly string $anio,
        public readonly string $archivo
    ) {}

    public function getCachedSpId(string $codCliente): ?int
    {
        return $this->cacheSpIdByCodCliente[$codCliente] ?? null;
    }

    public function setCachedSpId(string $codCliente, ?int $spId): void
    {
        $this->cacheSpIdByCodCliente[$codCliente] = $spId;
    }

    public function setCobForFicha(string $ficha, array $data): void
    {
        $this->cobByFicha[$ficha] = $data;
    }

    public function getCobForFicha(string $ficha): ?array
    {
        return $this->cobByFicha[$ficha] ?? null;
    }

    public function addDocPendiente(string $ficha, array $campos): void
    {
        $this->docPendienteByFicha[$ficha][] = $campos;
    }

    public function pullDocPendientes(string $ficha): array
    {
        $docs = $this->docPendienteByFicha[$ficha] ?? [];
        unset($this->docPendienteByFicha[$ficha]);
        return $docs;
    }

    // public function makeKey(string $cobranza, string $periodo, string $resolucion, string $planilla): string
    // {
    //     $cobranza = $this->normNumero($cobranza);

    //     $periodo = trim($periodo);
    //     $periodo = preg_replace('/[^0-9]/', '', $periodo);
    //     if (strlen($periodo) >= 6) {
    //         $periodo = substr($periodo, 0, 6);
    //     }

    //     $resolucion = $this->normNumero($resolucion);

    //     $planillaTrim = trim($planilla);
    //     $soloDigitos = preg_replace('/[^0-9]/', '', $planillaTrim);

    //     if ($soloDigitos !== '' && preg_match('/^\d+$/', $planillaTrim)) {
    //         $planilla = ltrim($soloDigitos, '0');
    //         if ($planilla === '') $planilla = '0';
    //     } else {
    //         $planilla = $planillaTrim;
    //     }

    //     return $cobranza . '|' . $periodo . '|' . $resolucion . '|' . $planilla;
    // }

    public function makeKey(string $cobranza, string $periodo, string $resolucion, ?string $planilla): string
    {
        $cobranza = $this->normNumero($cobranza);

        // periodo: aceptar YYYYMM o YYYYMMDD o YYYY-MM...
        $periodo = trim($periodo);
        $periodo = preg_replace('/[^0-9]/', '', $periodo);
        if (strlen($periodo) >= 6) {
            $periodo = substr($periodo, 0, 6); // YYYYMM
        }

        $resolucion = $this->normNumero($resolucion);

        // ✅ planilla: si viene vacía -> '0'
        $planillaTrim = trim((string) $planilla);
        if ($planillaTrim === '') {
            $planillaTrim = '0';
        }

        // planilla: normalmente se compara numérico (si trae letras, no tocar)
        $soloDigitos = preg_replace('/[^0-9]/', '', $planillaTrim);
        if ($soloDigitos !== '' && strlen($soloDigitos) === strlen(preg_replace('/\D/', '', $planillaTrim))) {
            $planilla = ltrim($soloDigitos, '0');
            if ($planilla === '') $planilla = '0';
        } else {
            $planilla = $planillaTrim;
        }

        return $cobranza . '|' . $periodo . '|' . $resolucion . '|' . $planilla;
    }

    private function normNumero(string $v): string
    {
        $v = trim($v);
        $v = preg_replace('/[^0-9]/', '', $v);
        $v = ltrim($v, '0');
        return $v === '' ? '0' : $v;
    }

    public function setDocForKey(string $key, array $docCampos): void
    {
        $this->docByKey[$key] = $docCampos;
    }

    public function hasDocForKey(string $key): bool
    {
        return array_key_exists($key, $this->docByKey);
    }

    public function getDocForKey(string $key): ?array
    {
        return $this->docByKey[$key] ?? null;
    }

    public function addAfiPendiente(string $ficha, string $key, array $afiCampos): void
    {
        $this->afiPendientesByKey[$key][] = $afiCampos;
        $this->afiKeysByFicha[$ficha][$key] = true;
    }

    public function pullAfiPendientes(string $key): array
    {
        $rows = $this->afiPendientesByKey[$key] ?? [];
        unset($this->afiPendientesByKey[$key]);
        return $rows;
    }

    public function pullAfiKeysForFicha(string $ficha): array
    {
        $keysMap = $this->afiKeysByFicha[$ficha] ?? [];
        unset($this->afiKeysByFicha[$ficha]);
        return array_keys($keysMap);
    }

    private array $cacheEstadoIdByEstadoUpper = [];
    private array $estadoPendienteByKey = [];
    private array $deudaIdsByKey = [];

    public function getCachedEstadoId(string $estadoUpper): ?int
    {
        return $this->cacheEstadoIdByEstadoUpper[$estadoUpper] ?? null;
    }

    public function setCachedEstadoId(string $estadoUpper, ?int $estadoId): void
    {
        $this->cacheEstadoIdByEstadoUpper[$estadoUpper] = $estadoId;
    }

    public function setEstadoPendienteForKey(string $key, int $estadoId, ?string $fechaTimestamp): void
    {
        $this->estadoPendienteByKey[$key] = [
            'estado_id' => $estadoId,
            'fecha' => $fechaTimestamp,
        ];
    }

    public function getEstadoPendienteForKey(string $key): ?array
    {
        return $this->estadoPendienteByKey[$key] ?? null;
    }

    public function addDeudaIdForKey(string $key, int $deudaId): void
    {
        $this->deudaIdsByKey[$key] ??= [];
        $this->deudaIdsByKey[$key][$deudaId] = true;
    }

    public function getDeudaIdsForKey(string $key): array
    {
        if (!isset($this->deudaIdsByKey[$key])) {
            return [];
        }
        return array_map('intval', array_keys($this->deudaIdsByKey[$key]));
    }

    public function getCachedEmpresaId(string $codCliente): ?int
    {
        return $this->cacheEmpresaIdByCodCliente[$codCliente] ?? null;
    }

    public function setCachedEmpresaId(string $codCliente, ?int $empresaId): void
    {
        $this->cacheEmpresaIdByCodCliente[$codCliente] = $empresaId;
    }

    private array $apePendienteByKey = [];

    public function addApePendiente(string $key, array $campos): void
    {
        $this->apePendienteByKey[$key][] = $campos;
    }

    public function pullApePendientes(string $key): array
    {
        $rows = $this->apePendienteByKey[$key] ?? [];
        unset($this->apePendienteByKey[$key]);
        return $rows;
    }

    private ?array $actividadPendiente = null;

    public function startActividadPendiente(array $data): void
    {
        $this->actividadPendiente = $data;
    }

    public function hasActividadPendiente(): bool
    {
        return $this->actividadPendiente !== null;
    }

    public function getActividadPendiente(): ?array
    {
        return $this->actividadPendiente;
    }

    public function clearActividadPendiente(): void
    {
        $this->actividadPendiente = null;
    }

    public function addActividadVar(string $key, string $value): void
    {
        if ($this->actividadPendiente === null) {
            return;
        }

        if (!isset($this->actividadPendiente['vars']) || !is_array($this->actividadPendiente['vars'])) {
            $this->actividadPendiente['vars'] = [];
        }

        $this->actividadPendiente['vars'][$key] = $value;
    }

    private array $deudaIdByKey = [];

    public function setDeudaIdForKey(string $key, int $deudaId): void
    {
        $this->deudaIdByKey[$key] = $deudaId;
    }

    public function getDeudaIdForKey(string $key): ?int
    {
        return $this->deudaIdByKey[$key] ?? null;
    }

    /**
     * NUEVO: resolver deuda por key + rut_afiliado (para APE)
     * [key][rut] = deudaId
     */
    private array $deudaIdByKeyRut = [];

    public function setDeudaIdForKeyRut(string $key, int $rutAfiliado, int $deudaId): void
    {
        $this->deudaIdByKeyRut[$key] ??= [];
        $this->deudaIdByKeyRut[$key][$rutAfiliado] = $deudaId;
    }

    public function getDeudaIdForKeyRut(string $key, int $rutAfiliado): ?int
    {
        return $this->deudaIdByKeyRut[$key][$rutAfiliado] ?? null;
    }

    private array $resolucionKeys = [];

    public function hasResolucionKey(string $key): bool
    {
        return isset($this->resolucionKeys[$key]);
    }

    public function markResolucionKey(string $key): void
    {
        $this->resolucionKeys[$key] = true;
    }

    private array $afiliadoKeys = [];

    public function hasAfiliadoKey(string $key): bool
    {
        return isset($this->afiliadoKeys[$key]);
    }

    public function markAfiliadoKey(string $key): void
    {
        $this->afiliadoKeys[$key] = true;
    }

    private array $docDeudaPendienteByKey = [];

    public function addDocDeudaPendiente(string $key, array $payload): void
    {
        $this->docDeudaPendienteByKey[$key] = $payload;
    }

    public function pullDocDeudaPendientes(): array
    {
        $rows = $this->docDeudaPendienteByKey;
        $this->docDeudaPendienteByKey = [];
        return $rows;
    }

    private array $keysConAfi = [];

    public function markKeyConAfi(string $key): void
    {
        $this->keysConAfi[$key] = true;
    }

    public function keyConAfi(string $key): bool
    {
        return isset($this->keysConAfi[$key]);
    }
}
