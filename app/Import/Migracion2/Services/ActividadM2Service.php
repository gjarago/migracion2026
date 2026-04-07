<?php

namespace App\Import\Migracion2\Services;

use App\Import\Migracion2\Repositories\ActividadM2Repository;
use App\Import\Migracion2\Repositories\UsuarioSicobRepository;
use Illuminate\Support\Str;

final class ActividadM2Service
{
    private array $cacheRutByUsuarioSicob = [];

    // ✅ Valores centinela válidos para PostgreSQL (evitan 0000-00-00)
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
        // Si había una actividad pendiente, se persiste primero
        $this->flushPendiente($ctx);

        // Layout ACT (0-based):
        // 0 ACT
        // 1 cobranza
        // 2 fecha (fecha act)
        // 3 cod_actividad
        // 4 usuario (usuario_sicob)
        // 5 fecha_digitacion (esta es la que usan los VAR para calzar)
        // 6 estado
        // 7 Con_Dato_Variable

        $cobranzaId   = $this->toInt($this->get($actCampos, 1));
        $fechaAct     = $this->toDate($this->get($actCampos, 2));
        $codigoId     = $this->toInt($this->get($actCampos, 3));
        $usuarioSicob = $this->get($actCampos, 4);

        // digitado puede venir como YYYYMMDD o YYYYMMDDHHMMSS o YYYY-MM-DD...
        $digitado     = $this->toTimestamp($this->get($actCampos, 5));

        // ✅ NUEVO: concatenar hora (ACT[8]) a la fecha_digitacion (ACT[5]) para formar timestamp
        $horaRaw = $this->get($actCampos, 8);

        $tipoActividad = $this->get($actCampos, 10);
        if ($tipoActividad === null) {
            $tipoActividad = 'ACT';
        }

        // Por si alguna vez hora/minuto vinieran separados en 2 campos (ej: |9|5|):
        // $minRaw  = $this->get($actCampos, 9);

        $digitado = $this->applyHoraToDigitado(
            $this->get($actCampos, 5), // fecha_digitacion raw
            $digitado,                 // timestamp ya parseado (puede venir con hora o 00:00:00)
            $horaRaw,
            // $minRaw
        );

        // ✅ fecha para calzar VAR (preferimos ACT[5] como fecha "registro")
        $fechaVarMatch = $this->toDate($this->get($actCampos, 5));
        if ($fechaVarMatch === null && $digitado !== null) {
            $fechaVarMatch = substr($digitado, 0, 10); // YYYY-MM-DD desde timestamp
        }

        $estadoTxt    = $this->get($actCampos, 6);

        $rawConVar = strtoupper(trim((string)($this->get($actCampos, 7) ?? '')));
        $conVar = in_array($rawConVar, ['S', 'SI', '1'], true);

        // Mantén tu regla actual: si fecha ACT viene nula, usar la fecha del digitado
        if ($fechaAct === null && $digitado !== null) {
            $fechaAct = substr($digitado, 0, 10);
        }

        // ✅ INSERCIÓN SIEMPRE (sin reventar PG):
        // Requerimos mínimo cobranza_id y codigo_id; lo demás usa fallback.
        if ($cobranzaId === null || $codigoId === null) {
            return;
        }

        // usuario: si no viene o no existe, dejamos 0
        $usuarioRut = 0;
        if ($usuarioSicob !== null) {
            $rut = $this->getUsuarioRut($usuarioSicob);
            if ($rut !== null) {
                $usuarioRut = $rut;
            }
        }

        // fecha y digitado: si vienen inválidos/cero/vacío, usar fallback válido
        if ($fechaAct === null) {
            $fechaAct = self::DATE_FALLBACK;
        }
        if ($digitado === null) {
            $digitado = self::TS_FALLBACK;
        }

        // fallback defensivo: si no pudimos sacar fechaVarMatch, usar fechaAct
        if ($fechaVarMatch === null) {
            $fechaVarMatch = $fechaAct;
        }

        $estadoId = $this->toEstadoId($estadoTxt);
        $uuid = (string) Str::uuid();

        // dejamos actividad pendiente en ctx, acumulando vars si corresponde
        $ctx->startActividadPendiente([
            'cobranza_id' => $cobranzaId,
            'codigo_id'   => $codigoId,
            'fecha'       => $fechaAct,
            'fecha_var'   => $fechaVarMatch,
            'usuario_id'  => $usuarioRut,
            'digitado'    => $digitado,
            // 'tipo'        => 'ACT',
            'tipo'        => $tipoActividad,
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

        $glosa = $this->get($varCampos, 6);
        if ($glosa === null) {
            return;
        }

        $cobranzaVar = $this->toInt($this->get($varCampos, 1));
        $fechaVar    = $this->toDate($this->get($varCampos, 2));
        $codigoVar   = $this->toInt($this->get($varCampos, 3));

        // ✅ CAMBIO MINIMO:
        // VAR suele venir con fecha = ACT[5] (fecha_digitacion/registro), no con ACT[2].
        // Por eso comparamos contra fecha_var, y dejamos fallback a fecha para compatibilidad.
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

        // created_at/updated_at: deben ser timestamp válidos
        $ts = $pend['digitado'] ?? null;
        if ($ts === null || $ts === '' || str_starts_with((string)$ts, '0000-00-00')) {
            $ts = self::TS_FALLBACK;
        }

        // fecha: debe ser date válido
        $fecha = $pend['fecha'] ?? null;
        if ($fecha === null || $fecha === '' || $fecha === '0000-00-00') {
            $fecha = self::DATE_FALLBACK;
        }

        // Insert actividad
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
            'created_at'  => $ts,
            'updated_at'  => $ts,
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

        $rut = $this->usuariosRepo->getRutByUsuarioSicob($key);

        // Importante: NO cachear null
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

        // vacíos -> null (se transformará a fallback al insertar)
        if ($s === '' || $s === '0') return null;

        // todo ceros (00000000 / 00000000000000 / etc) -> fallback válido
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

        // literal inválido
        if ($s === '0000-00-00') {
            return self::DATE_FALLBACK;
        }

        $digits = preg_replace('/[^0-9]/', '', $s);

        // todo ceros (00000000 etc)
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

    // private function applyHoraToDigitado(?string $fechaDigitRaw, ?string $digitado, ?string $horaRaw, ?string $minRaw): ?string
    private function applyHoraToDigitado(?string $fechaDigitRaw, ?string $digitado, ?string $horaRaw): ?string
    {
        // Determinar fecha base (preferimos ACT[5]; si no, sacamos desde $digitado)
        $date = $this->toDate($fechaDigitRaw);
        if ($date === null && $digitado !== null && $digitado !== '') {
            $date = substr($digitado, 0, 10);
        }
        if ($date === null) {
            return $digitado; // no hay de dónde armar fecha
        }

        // Si no viene hora, no tocamos (o armamos 00:00:00 si digitado venía null)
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
        // Defaults
        $hh = '00';
        $mm = '00';

        $hDigits = preg_replace('/\D/', '', $horaRaw);
        $mDigits = preg_replace('/\D/', '', $minRaw);

        // Caso hora y minuto separados (|9|5| => 09:05)
        if ($mDigits !== '') {
            $h = (int) ($hDigits === '' ? 0 : $hDigits);
            $m = (int) $mDigits;

            if ($h < 0 || $h > 23) $h = 0;
            if ($m < 0 || $m > 59) $m = 0;

            return [str_pad((string)$h, 2, '0', STR_PAD_LEFT), str_pad((string)$m, 2, '0', STR_PAD_LEFT)];
        }

        // Caso todo junto en un string
        // Regla robusta según tu ejemplo: "59" => 05:09 (1 dígito hora + 1 dígito minuto)
        if ($hDigits === '') {
            return [$hh, $mm];
        }

        if (strlen($hDigits) >= 4) {              // HHMM (tomamos los primeros 4)
            $h = (int) substr($hDigits, 0, 2);
            $m = (int) substr($hDigits, 2, 2);
        } elseif (strlen($hDigits) === 3) {       // HMM  => 0H:MM
            $h = (int) substr($hDigits, 0, 1);
            $m = (int) substr($hDigits, 1, 2);
        } elseif (strlen($hDigits) === 2) {       // HM   => 0H:0M   (tu caso "59" => 05:09)
            $h = (int) substr($hDigits, 0, 1);
            $m = (int) substr($hDigits, 1, 1);
        } else {                                   // H    => 0H:00
            $h = (int) $hDigits;
            $m = 0;
        }

        if ($h < 0 || $h > 23) $h = 0;
        if ($m < 0 || $m > 59) $m = 0;

        return [str_pad((string)$h, 2, '0', STR_PAD_LEFT), str_pad((string)$m, 2, '0', STR_PAD_LEFT)];
    }
}
