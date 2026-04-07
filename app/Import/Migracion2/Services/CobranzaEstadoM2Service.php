<?php

namespace App\Import\Migracion2\Services;

use App\Import\Migracion2\Repositories\CobranzaEstadoM2Repository;
use App\Import\Migracion2\Repositories\EstadoCobranzaRepository;

final class CobranzaEstadoM2Service
{
    public function __construct(
        private readonly EstadoCobranzaRepository $estados,
        private readonly CobranzaEstadoM2Repository $repo
    ) {}

    public function upsertDesdeCob(array $cobCampos): void
    {
        $cobranzaId = $this->toInt($this->get($cobCampos, 1));
        $estadoRaw = $this->get($cobCampos, 12);

        if ($cobranzaId === null || $estadoRaw === null) {
            return;
        }

        $estadoUpper = strtoupper(trim($estadoRaw));
        if ($estadoUpper === '') {
            return;
        }

        $estadoId = $this->estados->getIdByEstadoUpper($estadoUpper);
        if ($estadoId === null) {
            return;
        }

        $this->repo->upsertByCobranzaId($cobranzaId, $estadoId);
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
}
