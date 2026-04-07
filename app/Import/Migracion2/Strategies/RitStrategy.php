<?php

namespace App\Import\Migracion2\Strategies;

use App\Import\Migracion2\Contracts\RegistroStrategy;
use App\Import\Migracion2\DTO\Registro;
use App\Import\Migracion2\Services\CobranzaRitM2Service;
use App\Import\Migracion2\Services\ImportContext;

final class RitStrategy implements RegistroStrategy
{
    public function __construct(
        private readonly CobranzaRitM2Service $svc
    ) {}

    public function supports(string $tipo): bool
    {
        return $tipo === 'RIT';
    }

    public function handle(Registro $registro, ImportContext $ctx): void
    {
        $this->svc->insertarDesdeRit($registro->campos, $ctx);
    }
}
