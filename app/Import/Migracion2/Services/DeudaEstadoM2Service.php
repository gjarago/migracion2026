<?php

namespace App\Import\Migracion2\Services;

use App\Import\Migracion2\Repositories\DeudaEstadoM2Repository;
use App\Import\Migracion2\Repositories\GuiCobranzaDocumentoRepository;

final class DeudaEstadoM2Service
{
    public function __construct(
        private readonly GuiCobranzaDocumentoRepository $guiRepo,
        private readonly DeudaEstadoM2Repository $repo
    ) {}

    public function registrarDesdeDoc(array $docCampos, ImportContext $ctx): void
    {

        $cobranza = $this->get($docCampos, 1);
        $periodo  = $this->get($docCampos, 3);
        $planilla = $this->get($docCampos, 4);
        $res      = $this->get($docCampos, 7);

        $estadoRaw = $this->get($docCampos, 6);

        if (!$cobranza || !$periodo || !$planilla || !$res || !$estadoRaw) {
            return;
        }

        $key = $ctx->makeKey($cobranza, $periodo, $res, $planilla);

        $estadoNorm = $this->normTexto($estadoRaw);
        $estadoUpper = strtoupper($estadoNorm);

        $estadoId = $ctx->getCachedEstadoId($estadoUpper);

        if ($estadoId === null) {
            
            $estadoId = $this->guiRepo->getIdByEstadoUpper($estadoUpper);

            
            $ctx->setCachedEstadoId($estadoUpper, $estadoId);
        }

        if ($estadoId === null) {
            return;
        }

        $fecha = $this->parseTimestamp($this->get($docCampos, 10))
            ?? $this->parseTimestamp($this->get($docCampos, 8))
            ?? null;

        $ctx->setEstadoPendienteForKey($key, $estadoId, $fecha);

        $deudaIds = $ctx->getDeudaIdsForKey($key);       

        foreach ($deudaIds as $deudaId) {
            $this->repo->insertIfNotExists($deudaId, $fecha, $estadoId);
        }
    }

    public function registrarDeudaParaKey(string $key, int $deudaId, ImportContext $ctx): void
    {

        $ctx->addDeudaIdForKey($key, $deudaId);

        $pendiente = $ctx->getEstadoPendienteForKey($key);
        if (!$pendiente) {
            return;
        }
        
        $this->repo->insertIfNotExists(
            $deudaId,
            $pendiente['fecha'] ?? null,
            (int) $pendiente['estado_id']
        );
    }

    private function parseTimestamp(?string $raw): ?string
    {
        if ($raw === null) return null;
        $raw = trim($raw);
        if ($raw === '') return null;

        if (preg_match('/^\d{8}$/', $raw)) {
            $y = substr($raw, 0, 4);
            $m = substr($raw, 4, 2);
            $d = substr($raw, 6, 2);

            // Evitar 0000-00-00 y fechas inválidas
            if ($y === '0000' || $m === '00' || $d === '00') {
                return null;
            }

            $mi = (int) $m;
            $di = (int) $d;
            if ($mi < 1 || $mi > 12 || $di < 1 || $di > 31) {
                return null;
            }

            return "{$y}-{$m}-{$d} 00:00:00";
        }

        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $raw)) {
            if (str_starts_with($raw, '0000-00-00')) {
                return null;
            }
            return "{$raw} 00:00:00";
        }


        if (preg_match('/^\d{4}-\d{2}-\d{2}\s+\d{2}:\d{2}(:\d{2})?$/', $raw)) {
            return strlen($raw) === 16 ? ($raw . ':00') : $raw;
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

    private function normTexto(?string $s): string
    {
        $s = $s ?? '';
        $s = $this->toUtf8($s);

        // NBSP -> espacio normal
        $s = str_replace("\xC2\xA0", ' ', $s);

        // trim + colapsar espacios
        $s = trim($s);
        $s = preg_replace('/\s+/', ' ', $s) ?? $s;

        return $s;
    }

    private function toUtf8(string $s): string
    {
        // si ya es UTF-8 válido, ok
        if (mb_check_encoding($s, 'UTF-8')) {
            return $s;
        }

        // intentar Windows-1252 e ISO-8859-1
        $converted = @mb_convert_encoding($s, 'UTF-8', 'Windows-1252');
        if ($converted !== false && mb_check_encoding($converted, 'UTF-8')) {
            return $converted;
        }

        $converted = @mb_convert_encoding($s, 'UTF-8', 'ISO-8859-1');
        if ($converted !== false && mb_check_encoding($converted, 'UTF-8')) {
            return $converted;
        }

        // último recurso: ignorar bytes inválidos
        return @iconv('UTF-8', 'UTF-8//IGNORE', $s) ?: '';
    }
}
