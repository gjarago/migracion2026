<?php

namespace App\Import\Migracion2\Services;

use App\Import\Migracion2\Repositories\VariableM2Repository;
use Illuminate\Support\Facades\Log;

final class ActividadVariableM2Service
{
    public function __construct(
        private readonly VariableM2Repository $repo
    ) {}

    public function insertVariables(string $actividadUuid, int $usuarioRut, array $vars): void
    {

        Log::info('ENTRÓ A insertVariables', [
            'actividad_uuid' => $actividadUuid,
            'usuario_id' => $usuarioRut,
            'vars' => $vars,
        ]);
        
        if (empty($vars)) {
            Log::warning('No se insertan variables: array vacío', [
                'actividad_uuid' => $actividadUuid,
                'usuario_id' => $usuarioRut,
            ]);

            return;
        }

        $varsUtf8 = $this->toUtf8Deep($vars);

        try {
            $json = json_encode($varsUtf8, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
        } catch (\JsonException $e) {
            Log::error('Error al convertir variables a JSON', [
                'actividad_uuid' => $actividadUuid,
                'usuario_id' => $usuarioRut,
                'error' => $e->getMessage(),
                'vars' => $vars,
                'vars_utf8' => $varsUtf8,
            ]);

            throw $e;
        }

        Log::info('Insertando variables actividad', [
            'actividad_uuid' => $actividadUuid,
            'usuario_id' => $usuarioRut,
            'variables' => $json,
        ]);

        $this->repo->insert([
            'variables' => $json,
            'actividad_uuid' => $actividadUuid,
            'usuario_id' => $usuarioRut,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    private function toUtf8Deep(mixed $value): mixed
    {
        if (is_array($value)) {
            $out = [];
            foreach ($value as $k => $v) {
                $kk = is_string($k) ? $this->sanitizeString($k) : $k;
                $out[$kk] = $this->toUtf8Deep($v);
            }
            return $out;
        }

        if (is_string($value)) {
            // Convertir a UTF-8 (si ya está bien, no lo rompe)
            $s = mb_convert_encoding($value, 'UTF-8', 'UTF-8, ISO-8859-1, Windows-1252');

            // ✅ CLAVE: eliminar byte nulo real y control chars problemáticos
            return $this->sanitizeString($s);
        }

        return $value;
    }

    private function sanitizeString(string $s): string
    {
        // 1) Remover byte nulo real (causa \u0000 en JSON y PG lo rechaza)
        $s = str_replace("\0", '', $s);

        // 2) Remover otros control chars peligrosos (dejando \t \n \r)
        $s = preg_replace('/[\x01-\x08\x0B\x0C\x0E-\x1F\x7F]/u', '', $s) ?? '';

        return trim($s);
    }
}
