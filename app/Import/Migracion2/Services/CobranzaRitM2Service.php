<?php

namespace App\Import\Migracion2\Services;

use App\Import\Migracion2\Repositories\CobranzaRitM2Repository;

final class CobranzaRitM2Service
{
    public function __construct(
        private readonly CobranzaRitM2Repository $repo,
        private readonly CobranzaCausaHistoriaM2Service $causaHistoriaSvc
    ) {}

    public function insertarDesdeRit(array $campos, ImportContext $ctx): void
    {
        // RIT|cobranza|rit|tribunal|fecha|Tribunal_SP|estado

        $cobranza = $this->get($campos, 1);
        if ($cobranza === null) {
            return;
        }

        $rit        = $this->get($campos, 2);
        if ($rit !== null) {
            $rit = preg_replace('/^([A-Z]+)-0+(\d+-\d{4})$/i', '$1-$2', $rit);
        }
        $tribunal   = $this->get($campos, 5);
        $fechaRaw   = $this->get($campos, 4);
        $tribunalSp = $this->get($campos, 5);
        $estado = $this->get($campos, 6);
        $estado = $estado !== null ? mb_strtoupper($estado, 'UTF-8') : null;

        // En tu modelo (opción B), cobranza_id es la ficha
        $cobranzaId = (int) $cobranza;

        $fecha = $this->toDate($fechaRaw);

        $causaId = $tribunalSp !== null && $rit !== null
            ? $tribunalSp . str_replace('-', '', $rit)
            : null;

        $data = [
            'cobranza_id' => $cobranzaId,
            'rit'         => $rit,
            'tribunal'    => $tribunal,
            'fecha'       => $fecha,
            'tribunal_sp' => $tribunalSp,
            'estado'      => $estado,
            'causa_id'    => $causaId,
        ];

        $this->repo->insert($data);

        $this->causaHistoriaSvc->insertar(
            $cobranzaId,
            $rit,
            $tribunalSp,
            $fecha
        );
    }

    private function toDate(?string $raw): ?string
    {
        if ($raw === null) return null;

        $raw = trim($raw);
        if ($raw === '') return null;

        // YYYYMMDD
        if (preg_match('/^\d{8}$/', $raw)) {
            $y = substr($raw, 0, 4);
            $m = substr($raw, 4, 2);
            $d = substr($raw, 6, 2);

            if ($y === '0000' || $m === '00' || $d === '00') {
                return null;
            }

            return "{$y}-{$m}-{$d}";
        }

        // YYYY-MM-DD
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $raw)) {
            if (str_starts_with($raw, '0000-00-00')) {
                return null;
            }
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
}
