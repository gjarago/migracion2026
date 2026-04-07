<?php

namespace App\Import\Migracion2\Strategies;

use App\Import\Migracion2\Contracts\RegistroStrategy;
use App\Import\Migracion2\DTO\Registro;
use App\Import\Migracion2\Services\ActividadM2Service;
use App\Import\Migracion2\Services\ImportContext;

final class VarStrategy implements RegistroStrategy
{
    public function __construct(
        private readonly ActividadM2Service $svc
    ) {}

    public function supports(string $tipo): bool
    {
        return $tipo === 'VAR';
    }

    public function handle(Registro $registro, ImportContext $ctx): void
    {
        $this->svc->registrarVarDesdeVar($registro->campos, $ctx);
    }
}