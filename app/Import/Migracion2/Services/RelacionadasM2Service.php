<?php

namespace App\Import\Migracion2\Services;

use App\Import\Migracion2\Repositories\RelacionadasM2Repository;

final class RelacionadasM2Service
{
    public function __construct(
        private readonly RelacionadasM2Repository $repo
    ) {}

    public function insertarDesdeRel(array $relCampos): void
    {
        // Layout esperado (0-based):
        // c[0]=REL, c[1]=cobranza, c[2]=cobranza_relacionada

        $cabeza = $this->toInt($this->get($relCampos, 1));
        $rel = $this->toInt($this->get($relCampos, 2));

        if ($cabeza === null || $rel === null) {
            return;
        }

        // evita duplicado sin depender de constraint
        if ($this->repo->existsPair($cabeza, $rel)) {
            return;
        }

        $this->repo->insert($cabeza, $rel);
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
