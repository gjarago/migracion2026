<?php

namespace App\Import\Migracion2\Strategies;

use App\Import\Migracion2\Contracts\RegistroStrategy;
use App\Import\Migracion2\DTO\Registro;
use App\Import\Migracion2\Services\CobranzaGastosM2Service;
use App\Import\Migracion2\Services\ImportContext;

final class GasStrategy implements RegistroStrategy
{
    public function __construct(
        private readonly CobranzaGastosM2Service $svc
    ) {}

    public function supports(string $tipo): bool
    {
        return $tipo === 'GAS';
    }

    public function handle(Registro $registro, ImportContext $ctx): void
    {
        $this->svc->insertarDesdeGas($registro->campos, $ctx);
    }
}
