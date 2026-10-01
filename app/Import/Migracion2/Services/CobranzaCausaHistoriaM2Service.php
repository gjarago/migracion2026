<?php

namespace App\Import\Migracion2\Services;

use App\Import\Migracion2\Repositories\CobranzaCausaHistoriaM2Repository;

final class CobranzaCausaHistoriaM2Service
{
    public function __construct(
        private readonly CobranzaCausaHistoriaM2Repository $repo
    ) {}

    public function insertar(
        int $cobranzaId,
        ?string $rit,
        ?string $tribunalSp,
        ?string $fecha
    ): void {
        if ($rit === null || $tribunalSp === null) {
            return;
        }

        $data = [
            'cobranza_id' => $cobranzaId,
            'rit'         => $rit,
            'tribunal_id' => (int) $tribunalSp,
            'fecha'       => $fecha,
            'vigente'     => true,
        ];

        $this->repo->insert($data);
    }
}