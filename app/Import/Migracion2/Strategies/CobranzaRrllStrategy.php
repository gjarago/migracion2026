<?php

namespace App\Import\Migracion2\Strategies;

use App\Import\Migracion2\Contracts\RegistroStrategy;
use App\Import\Migracion2\DTO\Registro;
use App\Import\Migracion2\Services\ImportContext;
use App\Import\Migracion2\Services\CobranzaRrllM2Service;

final class CobranzaRrllStrategy implements RegistroStrategy
{
    public function __construct(
        private readonly CobranzaRrllM2Service $svc
    ) {}

    public function supports(string $tipo): bool
    {
        return $tipo === 'RRLL';
    }

    public function handle(Registro $registro, ImportContext $ctx): void
    {
        $this->svc->upsertDesdeRrll($registro->campos);
    }
}
