<?php

namespace App\Import\Migracion2\Services;

use App\Import\Migracion2\Repositories\CobranzaAgenciaM2Repository;

final class CobranzaAgenciaM2Service
{
    public function __construct(
        private readonly CobranzaAgenciaM2Repository $repo
    ) {}

    public function upsertDesdeCob(array $cobCampos): void
    {
        $cobranzaId = $this->toInt($this->get($cobCampos, 1));
        $agenciaId = $this->toInt($this->get($cobCampos, 11));

        if ($cobranzaId === null || $agenciaId === null) {
            return;
        }

        $this->repo->upsertByCobranzaId($cobranzaId, $agenciaId);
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
}
