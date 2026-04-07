<?php

namespace App\Import\Migracion2\Services;

use App\Import\Migracion2\Repositories\CobranzaComentariosM2Repository;
use App\Import\Migracion2\Repositories\UsuarioSicobRepository;

final class CobranzaComentariosM2Service
{
    public function __construct(
        private readonly CobranzaComentariosM2Repository $repo,
        private readonly UsuarioSicobRepository $usuarios
    ) {}

    public function insertarDesdeCom(array $campos, ImportContext $ctx): void
    {
        // COM|cobranza|usuario|fecha|comentario|estado

        $cobranza = $this->get($campos, 1);
        if ($cobranza === null) {
            return;
        }

        $usuarioSicob = $this->get($campos, 2);
        $fechaRaw     = $this->get($campos, 3);
        $comentario   = $this->toUtf8($this->get($campos, 4));
        $estadoRaw    = $this->get($campos, 5);

        $cobranzaId = (int) $cobranza;

        $usuarioId = null;

        $usuarioId = null;

        if ($usuarioSicob !== null) {
            // Cache ya normaliza (upper/trim) internamente
            $usuarioId = $ctx->getCachedRutByUsuarioSicob($usuarioSicob);

            if ($usuarioId === null) {
                $usuarioId = $this->usuarios->getRutByUsuarioSicob($usuarioSicob);
                $ctx->setCachedRutByUsuarioSicob($usuarioSicob, $usuarioId);
            }

            if ($usuarioId !== null) {
                $usuarioId = (int) $usuarioId;
            }
        }

        $fecha = $this->toDate($fechaRaw);
        $activo = $this->mapActivo($estadoRaw);

        $data = [
            'cobranza_id' => $cobranzaId,
            'usuario_id'  => $usuarioId,
            'fecha'       => $fecha,
            'comentario'  => $comentario,
            'etiquetas'   => null,
        ];

        if ($activo !== null) {
            $data['activo'] = $activo;
        }

        $this->repo->insert($data);
    }

    private function mapActivo(?string $raw): ?bool
    {
        if ($raw === null) return null;

        $v = strtoupper(trim($raw));
        if ($v === '') return null;

        if (in_array($v, ['1', 'ACT', 'ACTIVO', 'VIG', 'VIGENTE'], true)) {
            return true;
        }

        if (in_array($v, ['0', 'INAC', 'INACTIVO', 'NO'], true)) {
            return false;
        }

        return null;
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
            return $y . '-' . $m . '-' . $d;
        }

        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $raw)) {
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

        // Si ya es UTF-8 válido, no tocar
        if (mb_check_encoding($s, 'UTF-8')) {
            return $s;
        }

        // Intentar convertir desde Windows-1252 y luego ISO-8859-1
        $converted = @mb_convert_encoding($s, 'UTF-8', 'Windows-1252');
        if ($converted !== false && mb_check_encoding($converted, 'UTF-8')) {
            return $converted;
        }

        $converted = @mb_convert_encoding($s, 'UTF-8', 'ISO-8859-1');
        if ($converted !== false && mb_check_encoding($converted, 'UTF-8')) {
            return $converted;
        }

        // Último recurso: reemplazar bytes inválidos
        return @iconv('UTF-8', 'UTF-8//IGNORE', $s) ?: null;
    }
}
