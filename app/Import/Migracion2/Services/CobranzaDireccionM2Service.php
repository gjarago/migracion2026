<?php

namespace App\Import\Migracion2\Services;

use App\Import\Migracion2\Repositories\CobranzaDireccionM2Repository;

final class CobranzaDireccionM2Service
{
    public function __construct(
        private readonly CobranzaDireccionM2Repository $repo
    ) {}

    public function insertarDesdeDir(array $dirCampos): void
    {
        $cobranzaId = $this->toInt($this->get($dirCampos, 1));
        if ($cobranzaId === null) {
            return;
        }

        // si ya existe, no insertamos (no tocar BD, idempotencia por exists)
        if ($this->repo->existsByCobranzaId($cobranzaId)) {
            return;
        }

        $comunaSicobId = $this->toInt($this->get($dirCampos, 3));
        $ciudadSicobId = $this->toInt($this->get($dirCampos, 5));

        $comunaId = $comunaSicobId !== null
            ? $this->repo->getComunaIdBySicobId($comunaSicobId)
            : null;

        $ciudadId = $ciudadSicobId !== null
            ? $this->repo->getComunaIdBySicobId($ciudadSicobId)
            : null;

        $row = [
            'cobranza_id' => $cobranzaId,
            'direccion' => $this->normTexto($this->get($dirCampos, 2)),
            'comuna_codigo' => $comunaId,
            'comuna_nombre' => mb_strtoupper(
                $this->normTexto($this->get($dirCampos, 4)) ?? '',
                'UTF-8'
            ),
            'ciudad_codigo' => $ciudadId,
            'ciudad_nombre' => mb_strtoupper(
                $this->normTexto($this->get($dirCampos, 6)) ?? '',
                'UTF-8'
            ),
        ];

        $this->repo->insert($row);
    }

    private function toBool(?string $v): ?bool
    {
        if ($v === null) return null;
        $s = strtoupper(trim($v));
        if ($s === '') return null;

        // soporta 1/0, SI/NO, S/N, TRUE/FALSE
        if (in_array($s, ['1', 'SI', 'S', 'TRUE', 'T', 'Y', 'YES'], true)) return true;
        if (in_array($s, ['0', 'NO', 'N', 'FALSE', 'F'], true)) return false;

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

        $s = str_replace("\xC2\xA0", ' ', $s); // NBSP
        $s = trim($s);
        $s = preg_replace('/\s+/', ' ', $s) ?? $s;

        return $s === '' ? null : $s;
    }
}
