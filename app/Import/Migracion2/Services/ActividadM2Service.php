<?php

namespace App\Import\Migracion2\Services;

use App\Import\Migracion2\Repositories\ActividadM2Repository;
use App\Import\Migracion2\Repositories\UsuarioSicobRepository;
use Illuminate\Support\Str;

final class ActividadM2Service
{
    private array $cacheRutByUsuarioSicob = [];


    private const DATE_FALLBACK = '1900-01-01';
    private const TS_FALLBACK   = '1900-01-01 00:00:00';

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

        $this->flushPendiente($ctx);

        $cobranzaId   = $this->toInt($this->get($actCampos, 1));
        $fechaAct     = $this->toDate($this->get($actCampos, 2));
        $codigoId     = $this->toInt($this->get($actCampos, 3));

        $usuarioSicob = $this->get($actCampos, 4);


        $digitado     = $this->toTimestamp($this->get($actCampos, 5));


        $horaRaw = $this->get($actCampos, 8);

        $tipoActividad = $this->get($actCampos, 10);
        if ($tipoActividad === null) {
            $tipoActividad = 'ACT';
        }

        if ($codigoId !== null) {
            $tipo = strtoupper(trim($tipoActividad));

            if ($tipo === 'J') {
                $codigoId += 1000;
            }

            if ($tipo === 'P') {
                $codigoId += 2000;
            }
        }

        $digitado = $this->applyHoraToDigitado(
            $this->get($actCampos, 5),
            $digitado,
            $horaRaw,

        );


        $fechaVarMatch = $this->toDate($this->get($actCampos, 5));
        if ($fechaVarMatch === null && $digitado !== null) {
            $fechaVarMatch = substr($digitado, 0, 10);
        }

        $estadoTxt    = $this->get($actCampos, 6);

        $rawConVar = strtoupper(trim((string)($this->get($actCampos, 7) ?? '')));
        $conVar = in_array($rawConVar, ['S', 'SI', '1'], true);


        if ($fechaAct === null && $digitado !== null) {
            $fechaAct = substr($digitado, 0, 10);
        }



        if ($cobranzaId === null || $codigoId === null) {
            return;
        }


        $usuarioRut = 0;
        if ($usuarioSicob !== null) {
            $rut = $this->getUsuarioRut($usuarioSicob);
            if ($rut !== null) {
                $usuarioRut = $rut;
            }
        }


        if ($fechaAct === null) {
            $fechaAct = self::DATE_FALLBACK;
        }
        if ($digitado === null) {
            $digitado = self::TS_FALLBACK;
        }


        if ($fechaVarMatch === null) {
            $fechaVarMatch = $fechaAct;
        }

        $estadoId = $this->toEstadoId($estadoTxt);
        $uuid = (string) Str::uuid();


        $ctx->startActividadPendiente([
            'cobranza_id' => $cobranzaId,
            'codigo_id'   => $codigoId,
            'fecha'       => $fechaAct,
            'fecha_var'   => $fechaVarMatch,
            'usuario_id'  => $usuarioRut,
            'digitado'    => $digitado,
            'tipo'        => $tipoActividad,
            'estado_id'   => $estadoId,
            'descripcion' => null,
            'uuid'        => $uuid,
            'con_var'     => $conVar,
            'vars'        => [],
        ]);
    }

    public function registrarVarDesdeVar(array $varCampos, ImportContext $ctx): void
    {
        $pend = $ctx->getActividadPendiente();
        if ($pend === null) {
            return;
        }

        if (($pend['con_var'] ?? false) !== true) {
            return;
        }

        $glosa = $this->get($varCampos, 6);
        if ($glosa === null) {
            return;
        }

        $cobranzaVar = $this->toInt($this->get($varCampos, 1));
        $fechaVar    = $this->toDate($this->get($varCampos, 2));
        $codigoVar   = $this->toInt($this->get($varCampos, 3));

        $tipoPendiente = strtoupper(trim((string)($pend['tipo'] ?? '')));

        if ($codigoVar !== null) {
            if ($tipoPendiente === 'J') {
                $codigoVar += 1000;
            }

            if ($tipoPendiente === 'P') {
                $codigoVar += 2000;
            }
        }
        $fechaMatch = $pend['fecha_var'] ?? $pend['fecha'] ?? null;

        if (
            $cobranzaVar !== (int) $pend['cobranza_id'] ||
            $codigoVar   !== (int) $pend['codigo_id'] ||
            $fechaVar    === null ||
            ($fechaVar !== $fechaMatch && $fechaVar !== ($pend['fecha'] ?? null))
        ) {
            return;
        }

        [$k, $v] = $this->parseGlosaKeyValue($glosa);

        if ($k === null) {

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

    public function flushPendiente(ImportContext $ctx): void
    {
        $pend = $ctx->getActividadPendiente();
        if ($pend === null) {
            return;
        }


        $ts = $pend['digitado'] ?? null;
        if ($ts === null || $ts === '' || str_starts_with((string)$ts, '0000-00-00')) {
            $ts = self::TS_FALLBACK;
        }


        $fecha = $pend['fecha'] ?? null;
        if ($fecha === null || $fecha === '' || $fecha === '0000-00-00') {
            $fecha = self::DATE_FALLBACK;
        }


        $this->actividadRepo->insert([
            'cobranza_id' => $pend['cobranza_id'],
            'codigo_id'   => $pend['codigo_id'],
            'fecha'       => $fecha,
            'usuario_id'  => $pend['usuario_id'],
            'digitado'    => $ts,
            'tipo'        => $pend['tipo'],
            'estado_id'   => $pend['estado_id'],
            'descripcion' => $pend['descripcion'],
            'uuid'        => $pend['uuid'],
            'n_uuid'      => $pend['uuid'],
            'created_at'  => $ts,
            'updated_at'  => $ts,
            'deleted_at'  => null,
        ]);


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

    private function getUsuarioRut(string $usuarioSicob): ?int
    {
        $key = strtoupper(trim($usuarioSicob));
        if ($key === '') return null;

        if (array_key_exists($key, $this->cacheRutByUsuarioSicob)) {
            return $this->cacheRutByUsuarioSicob[$key];
        }

        $rut = $this->usuariosRepo->getRutByUsuarioSicob($key);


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

    private function toTimestamp(?string $raw): ?string
    {
        if ($raw === null) return null;
        $s = trim($raw);


        if ($s === '' || $s === '0') return null;


        $digits = preg_replace('/\D/', '', $s);
        if ($digits !== '' && preg_match('/^0+$/', $digits)) {
            return self::TS_FALLBACK;
        }

        if (preg_match('/^\d{14}$/', $s)) {
            return substr($s, 0, 4) . '-' . substr($s, 4, 2) . '-' . substr($s, 6, 2)
                . ' ' . substr($s, 8, 2) . ':' . substr($s, 10, 2) . ':' . substr($s, 12, 2);
        }

        if (preg_match('/^\d{8}$/', $s)) {
            return substr($s, 0, 4) . '-' . substr($s, 4, 2) . '-' . substr($s, 6, 2) . ' 00:00:00';
        }

        if (preg_match('/^\d{4}-\d{2}-\d{2}/', $s)) {
            if (str_starts_with($s, '0000-00-00')) {
                return self::TS_FALLBACK;
            }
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


        if ($s === '0000-00-00') {
            return self::DATE_FALLBACK;
        }

        $digits = preg_replace('/[^0-9]/', '', $s);


        if ($digits !== '' && preg_match('/^0+$/', $digits)) {
            return self::DATE_FALLBACK;
        }

        if (strlen($digits) === 8) {
            $y = (int) substr($digits, 0, 4);
            $m = (int) substr($digits, 4, 2);
            $d = (int) substr($digits, 6, 2);

            if ($y < 1900 || $y > 2100) return self::DATE_FALLBACK;
            if (!checkdate($m, $d, $y)) return self::DATE_FALLBACK;

            return sprintf('%04d-%02d-%02d', $y, $m, $d);
        }

        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $s)) {
            $y = (int) substr($s, 0, 4);
            $m = (int) substr($s, 5, 2);
            $d = (int) substr($s, 8, 2);

            if ($y < 1900 || $y > 2100) return self::DATE_FALLBACK;
            if (!checkdate($m, $d, $y)) return self::DATE_FALLBACK;

            return $s;
        }

        return null;
    }


    private function applyHoraToDigitado(?string $fechaDigitRaw, ?string $digitado, ?string $horaRaw): ?string
    {

        $date = $this->toDate($fechaDigitRaw);
        if ($date === null && $digitado !== null && $digitado !== '') {
            $date = substr($digitado, 0, 10);
        }
        if ($date === null) {
            return $digitado;
        }


        $hRaw = trim((string)($horaRaw ?? ''));
        $mRaw = trim((string)($minRaw ?? ''));

        if ($hRaw === '' && $mRaw === '') {
            return $digitado ?? ($date . ' 00:00:00');
        }

        [$hh, $mm] = $this->parseHoraMinuto($hRaw, $mRaw);

        return $date . ' ' . $hh . ':' . $mm . ':00';
    }

    private function parseHoraMinuto(string $horaRaw, string $minRaw): array
    {

        $hh = '00';
        $mm = '00';

        $hDigits = preg_replace('/\D/', '', $horaRaw);
        $mDigits = preg_replace('/\D/', '', $minRaw);


        if ($mDigits !== '') {
            $h = (int) ($hDigits === '' ? 0 : $hDigits);
            $m = (int) $mDigits;

            if ($h < 0 || $h > 23) $h = 0;
            if ($m < 0 || $m > 59) $m = 0;

            return [str_pad((string)$h, 2, '0', STR_PAD_LEFT), str_pad((string)$m, 2, '0', STR_PAD_LEFT)];
        }



        if ($hDigits === '') {
            return [$hh, $mm];
        }

        if (strlen($hDigits) >= 4) {
            $h = (int) substr($hDigits, 0, 2);
            $m = (int) substr($hDigits, 2, 2);
        } elseif (strlen($hDigits) === 3) {
            $h = (int) substr($hDigits, 0, 1);
            $m = (int) substr($hDigits, 1, 2);
        } elseif (strlen($hDigits) === 2) {
            $h = (int) substr($hDigits, 0, 1);
            $m = (int) substr($hDigits, 1, 1);
        } else {
            $h = (int) $hDigits;
            $m = 0;
        }

        if ($h < 0 || $h > 23) $h = 0;
        if ($m < 0 || $m > 59) $m = 0;

        return [str_pad((string)$h, 2, '0', STR_PAD_LEFT), str_pad((string)$m, 2, '0', STR_PAD_LEFT)];
    }
}
