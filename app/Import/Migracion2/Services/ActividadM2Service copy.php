<?php

namespace App\Import\Migracion2\Services;

use App\Import\Migracion2\Repositories\ActividadM2Repository;
use App\Import\Migracion2\Repositories\UsuarioSicobRepository;
use Illuminate\Support\Str;

final class ActividadM2Service
{
    private array $cacheRutByUsuarioSicob = [];

    public function __construct(
        private readonly ActividadM2Repository $actividadRepo,
        private readonly ActividadVariableM2Service $variableSvc,
        private readonly UsuarioSicobRepository $usuariosRepo
    ) {}

    /**
     * Procesa ACT.
     * Antes de iniciar una nueva, hace flush de la anterior (si existía).
     */
    public function registrarDesdeAct(array $actCampos, ImportContext $ctx): void
    {
        // Si había una actividad pendiente, se persiste primero
        $this->flushPendiente($ctx);

        // Layout ACT (0-based):
        // 0 ACT
        // 1 cobranza
        // 2 fecha
        // 3 cod_actividad
        // 4 usuario (usuario_sicob)
        // 5 fecha_digitacion
        // 6 estado
        // 7 Con_Dato_Variable

        $cobranzaId   = $this->toInt($this->get($actCampos, 1));
        $fecha        = $this->toDate($this->get($actCampos, 2));
        $codigoId     = $this->toInt($this->get($actCampos, 3));
        $usuarioSicob = $this->get($actCampos, 4);
        $digitado     = $this->toTimestamp($this->get($actCampos, 5));
        $estadoTxt    = $this->get($actCampos, 6);
        // $conVar       = strtoupper(trim((string)($this->get($actCampos, 7) ?? ''))) === 'S';
        $rawConVar = strtoupper(trim((string)($this->get($actCampos, 7) ?? '')));
        $conVar = in_array($rawConVar, ['S', 'SI', '1'], true);

        if ($fecha === null && $digitado !== null) {
            $fecha = substr($digitado, 0, 10); // YYYY-MM-DD desde timestamp
        }


        // if ($cobranzaId === null || $fecha === null || $codigoId === null || $usuarioSicob === null) {
        //     return;
        // }

        // $usuarioRut = $this->getUsuarioRut($usuarioSicob);
        // if ($usuarioRut === null) {
        //     return;
        // }

        if ($cobranzaId === null || $fecha === null || $codigoId === null || $usuarioSicob === null) {

            return;
        }

        $usuarioRut = $this->getUsuarioRut($usuarioSicob);
        if ($usuarioRut === null) {

            return;
        }


        $estadoId = $this->toEstadoId($estadoTxt);
        $uuid = (string) Str::uuid();

        // dejamos actividad pendiente en ctx, acumulando vars si corresponde
        $ctx->startActividadPendiente([
            'cobranza_id' => $cobranzaId,
            'codigo_id'   => $codigoId,
            'fecha'       => $fecha,
            'usuario_id'  => $usuarioRut,
            'digitado'    => $digitado,
            'tipo'        => 'ACT',
            'estado_id'   => $estadoId,
            'descripcion' => null,
            'uuid'        => $uuid,
            'con_var'     => $conVar,
            'vars'        => [],
        ]);
    }

    /**
     * Procesa VAR.
     * Solo se asocia si hay actividad pendiente y la ACT venía con Con_Dato_Variable = 'S'.
     */
    public function registrarVarDesdeVar(array $varCampos, ImportContext $ctx): void
    {

        $pend = $ctx->getActividadPendiente();
        if ($pend === null) {

            return;
        }

        if (($pend['con_var'] ?? false) !== true) {

            return;
        }


        // Layout VAR (0-based):
        // 0 VAR
        // 1 cobranza
        // 2 fecha
        // 3 cod_actividad
        // 4 usuario
        // 5 fecha_digitacion
        // 6 glosa

        // $glosa = $this->get($varCampos, 6);
        // if ($glosa === null) {
        //     return;
        // }

        // $glosa = $this->get($varCampos, 6);
        // if ($glosa === null) {

        //     return;
        // }


        $glosa = $this->get($varCampos, 6);
        if ($glosa === null) {

            return;
        }

        $cobranzaVar = $this->toInt($this->get($varCampos, 1));
        $fechaVar    = $this->toDate($this->get($varCampos, 2));
        $codigoVar   = $this->toInt($this->get($varCampos, 3));

        if (
            $cobranzaVar !== (int)$pend['cobranza_id'] ||
            $codigoVar   !== (int)$pend['codigo_id'] ||
            $fechaVar    !== $pend['fecha']
        ) {

            return;
        }


        [$k, $v] = $this->parseGlosaKeyValue($glosa);

        if ($k === null) {
            // fallback: var_1, var_2...
            $vars = $pend['vars'] ?? [];
            $i = 1;
            while (array_key_exists('var_' . $i, $vars)) {
                $i++;
            }
            $k = 'var_' . $i;
            $v = $glosa;
        }

        $ctx->addActividadVar($k, $v);
    }

    /**
     * Se llama al final del archivo, y también se usa internamente al llegar un nuevo ACT.
     */
    public function flushPendiente(ImportContext $ctx): void
    {
        $pend = $ctx->getActividadPendiente();
        if ($pend === null) {
            return;
        }

        // Insert actividad
        $this->actividadRepo->insert([
            'cobranza_id' => $pend['cobranza_id'],
            'codigo_id'   => $pend['codigo_id'],
            'fecha'       => $pend['fecha'],
            'usuario_id'  => $pend['usuario_id'],
            'digitado'    => $pend['digitado'],
            'tipo'        => $pend['tipo'],
            'estado_id'   => $pend['estado_id'],
            'descripcion' => $pend['descripcion'],
            'uuid'        => $pend['uuid'],
            'created_at'  => $pend['digitado'],
            'updated_at'  => $pend['digitado'],
            'deleted_at'  => null,
        ]);

        // Insert variables (si hay)
        $vars = $pend['vars'] ?? [];


        if (!empty($vars)) {
            $this->variableSvc->insertVariables(
                $pend['uuid'],
                (int) $pend['usuario_id'],
                $vars
            );
        }

        $ctx->clearActividadPendiente();
    }

    // -------------------------
    // Helpers
    // -------------------------

    private function getUsuarioRut(string $usuarioSicob): ?int
    {
        $key = strtoupper(trim($usuarioSicob));
        if ($key === '') return null;

        if (array_key_exists($key, $this->cacheRutByUsuarioSicob)) {
            return $this->cacheRutByUsuarioSicob[$key];
        }

        // $rut = $this->usuariosRepo->getRutByUsuarioSicob($key);
        // $this->cacheRutByUsuarioSicob[$key] = $rut;

        // return $rut;
        $rut = $this->usuariosRepo->getRutByUsuarioSicob($key);

        // Importante: NO cachear null, porque puede aparecer después en BD
        if ($rut !== null) {
            $this->cacheRutByUsuarioSicob[$key] = $rut;
        }

        return $rut;
    }

    private function toEstadoId(?string $estado): int
    {
        $e = strtoupper(trim((string)$estado));
        return ($e === 'VIG') ? 1 : 0;
    }

    private function parseGlosaKeyValue(string $glosa): array
    {
        $s = trim($glosa);

        if (str_contains($s, '=')) {
            [$k, $v] = array_map('trim', explode('=', $s, 2));
            $k = $this->normalizeKey($k);
            return [$k !== '' ? $k : null, $v];
        }

        if (str_contains($s, ':')) {
            [$k, $v] = array_map('trim', explode(':', $s, 2));
            $k = $this->normalizeKey($k);
            return [$k !== '' ? $k : null, $v];
        }

        return [null, $s];
    }

    private function normalizeKey(string $k): string
    {
        $k = strtolower(trim($k));
        $k = preg_replace('/\s+/', '_', $k);
        $k = preg_replace('/[^a-z0-9_]/', '', $k);
        return $k ?? '';
    }

    // private function toDate(?string $raw): ?string
    // {
    //     if ($raw === null) return null;
    //     $s = trim($raw);
    //     if ($s === '') return null;

    //     if (preg_match('/^\d{8}$/', $s)) {
    //         return substr($s, 0, 4) . '-' . substr($s, 4, 2) . '-' . substr($s, 6, 2);
    //     }

    //     if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $s)) {
    //         return $s;
    //     }

    //     return null;
    // }

    private function toTimestamp(?string $raw): ?string
    {
        if ($raw === null) return null;
        $s = trim($raw);
        if ($s === '' || $s === '0') return null;

        if (preg_match('/^\d{14}$/', $s)) {
            return substr($s, 0, 4) . '-' . substr($s, 4, 2) . '-' . substr($s, 6, 2)
                . ' ' . substr($s, 8, 2) . ':' . substr($s, 10, 2) . ':' . substr($s, 12, 2);
        }

        if (preg_match('/^\d{8}$/', $s)) {
            return substr($s, 0, 4) . '-' . substr($s, 4, 2) . '-' . substr($s, 6, 2) . ' 00:00:00';
        }

        if (preg_match('/^\d{4}-\d{2}-\d{2}/', $s)) {
            return $s;
        }

        return null;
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

    private function toDate(?string $raw): ?string
    {
        if ($raw === null) return null;

        $s = trim($raw);
        if ($s === '') return null;

        // Solo dígitos
        $digits = preg_replace('/[^0-9]/', '', $s);

        // Caso YYYYMMDD
        if (strlen($digits) === 8) {
            $y = (int) substr($digits, 0, 4);
            $m = (int) substr($digits, 4, 2);
            $d = (int) substr($digits, 6, 2);

            // Rango razonable (ajústalo si quieres)
            if ($y < 1900 || $y > 2100) return null;
            if (!checkdate($m, $d, $y)) return null;

            return sprintf('%04d-%02d-%02d', $y, $m, $d);
        }

        // Caso YYYY-MM-DD
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $s)) {
            $y = (int) substr($s, 0, 4);
            $m = (int) substr($s, 5, 2);
            $d = (int) substr($s, 8, 2);

            if ($y < 1900 || $y > 2100) return null;
            if (!checkdate($m, $d, $y)) return null;

            return $s;
        }

        return null;
    }
}
