<?php

namespace App\Import\Migracion2\Services;

use App\Import\Migracion2\Repositories\ClienteRepository;
use App\Import\Migracion2\Repositories\AfiliadoM2Repository;

final class AfiliadoM2Service
{
    public function __construct(
        private readonly ClienteRepository $clientes,
        private readonly AfiliadoM2Repository $repo
    ) {}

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
        $rutAfiliado = $this->get($afiCampos, 7);
        $dvAfiliado = $this->get($afiCampos, 8);
        $nombre    = $this->normTexto($this->get($afiCampos, 9));
        $apPaterno = $this->normTexto($this->get($afiCampos, 10));
        $apMaterno = $this->normTexto($this->get($afiCampos, 11));
        $fechaNacimientoRaw = $this->get($afiCampos, 12);

        if ($resolucion === null || $planilla === null || $rutAfiliado === null || $dvAfiliado === null || $nombre === null) {
            return;
        }

        // if ($resolucion === null || $rutAfiliado === null || $dvAfiliado === null || $nombre === null) {
        //     return;
        // }


        $fechaNacimiento = $this->toDate($fechaNacimientoRaw);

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

        $resNorm = trim((string) $resolucion);
        $afiKey = (int) $rutAfiliado . '|' . strtoupper(trim($dvAfiliado)) . '|' . $resNorm . '|' . (int) $remesaId;

        // if ($ctx->hasAfiliadoKey($afiKey)) {
        //     return;
        // }
        // $ctx->markAfiliadoKey($afiKey);


        $payloadAfi = [
            'rut' => (int) $rutAfiliado,
            'dv' => strtoupper(trim($dvAfiliado)),
            'nombre' => trim($nombre),
            'resolucion_id' => trim($resolucion),
            'planilla_id' => trim($planilla),
            'ap_paterno' => $apPaterno,
            'ap_materno' => $apMaterno,
            'remesa_id' => $remesaId,
            'fecha_nacimiento' => $fechaNacimiento,
        ];       

        $this->repo->insertOrIgnore([
            'rut' => (int) $rutAfiliado,
            'dv' => strtoupper(trim($dvAfiliado)),
            'nombre' => trim($nombre),
            'resolucion_id' => trim($resolucion),
            'planilla_id' => trim($planilla),
            'ap_paterno' => $apPaterno,
            'ap_materno' => $apMaterno,
            'remesa_id' => $remesaId,
            'fecha_nacimiento' => $fechaNacimiento,
        ]);
    }

    private function toDate(?string $raw): ?string
    {
        if ($raw === null) return null;
        $raw = trim($raw);
        if ($raw === '') return null;

        if (preg_match('/^\d{8}$/', $raw)) {
            $y = substr($raw, 0, 4);
            $m = substr($raw, 4, 2);
            $d = substr($raw, 6, 2);
            if ($y === '0000' || $m === '00' || $d === '00') {
                return null;
            }

            return $y . '-' . $m . '-' . $d;
        }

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

    private function toUtf8(?string $s): ?string
    {
        if ($s === null) return null;
        $s = trim($s);
        if ($s === '') return null;

        if (mb_check_encoding($s, 'UTF-8')) {
            return $s;
        }

        $converted = @mb_convert_encoding($s, 'UTF-8', 'Windows-1252');
        if ($converted !== false && mb_check_encoding($converted, 'UTF-8')) {
            return $converted;
        }

        $converted = @mb_convert_encoding($s, 'UTF-8', 'ISO-8859-1');
        if ($converted !== false && mb_check_encoding($converted, 'UTF-8')) {
            return $converted;
        }

        return @iconv('UTF-8', 'UTF-8//IGNORE', $s) ?: null;
    }

    private function normTexto(?string $s): ?string
    {
        $s = $this->toUtf8($s);
        if ($s === null) return null;

        $s = str_replace("\xC2\xA0", ' ', $s);
        $s = trim($s);
        $s = preg_replace('/\s+/', ' ', $s) ?? $s;

        return $s === '' ? null : $s;
    }
}
