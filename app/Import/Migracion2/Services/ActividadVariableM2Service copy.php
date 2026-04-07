<?php

namespace App\Import\Migracion2\Services;

use App\Import\Migracion2\Repositories\VariableM2Repository;

final class ActividadVariableM2Service
{
    public function __construct(
        private readonly VariableM2Repository $repo
    ) {}

    public function insertVariables(string $actividadUuid, int $usuarioRut, array $vars): void
    {
        if (empty($vars)) {
            return;
        }

        $varsUtf8 = $this->toUtf8Deep($vars);

        try {
            $json = json_encode($varsUtf8, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
        } catch (\JsonException $e) {
            
            return; // o si prefieres: $json = '{}';
        }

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
            foreach ($value as $k => $v) {
                $value[$k] = $this->toUtf8Deep($v);
            }
            return $value;
        }

        if (is_string($value)) {
            // Si viene en ISO-8859-1/Windows-1252, esto lo deja en UTF-8
            // (si ya está bien, no lo rompe)
            return mb_convert_encoding($value, 'UTF-8', 'UTF-8, ISO-8859-1, Windows-1252');
        }

        return $value;
    }
}
