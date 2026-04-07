<?php

namespace App\Import\Migracion2\Services;

use App\Import\Migracion2\Repositories\CobranzaRrllM2Repository;

final class CobranzaRrllM2Service
{
    public function __construct(
        private readonly CobranzaRrllM2Repository $repo
    ) {}

    public function upsertDesdeRrll(array $rrllCampos): void
    {
        // Layout esperado (0-based):
        // c[0]=RRLL, c[1]=cobranza, c[2]=rut, c[3]=dv, c[4]=nombre, c[5]=estado, c[6]=fecha_ingreso

        $cobranzaId = $this->toInt($this->get($rrllCampos, 1));
        $rut = $this->toInt($this->get($rrllCampos, 2));
        $nombre = $this->normalizeText($this->get($rrllCampos, 4));
        $estado = $this->get($rrllCampos, 5);

        if ($cobranzaId === null || $rut === null || $nombre === null) {
            return;
        }

        $vigente = $this->toVigente($estado);

        $this->repo->updateOrInsertByCobranzaId(
            $cobranzaId,
            $rut,
            $nombre,
            $vigente
        );
    }

    private function toVigente(?string $estado): bool
    {
        $e = strtoupper(trim((string) $estado));
        if ($e === '') {
            return false;
        }

        // Regla práctica: considera vigente si contiene "VIG" o "ACT"
        // Ajustable si tus archivos tienen valores específicos.
        if (str_contains($e, 'VIG')) return true;
        if (str_contains($e, 'ACT')) return true;

        return false;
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
    private function normalizeText(?string $value): ?string
    {
        if ($value === null) return null;

        $value = trim($value);
        if ($value === '') return null;

        if (mb_check_encoding($value, 'UTF-8')) {
            return $value;
        }

        $value = @mb_convert_encoding($value, 'UTF-8', ['Windows-1252', 'ISO-8859-1']);

        if (!mb_check_encoding($value, 'UTF-8')) {
            $value = @iconv('Windows-1252', 'UTF-8//IGNORE', $value);
        }

        $value = trim((string) $value);
        return $value === '' ? null : $value;
    }
}
