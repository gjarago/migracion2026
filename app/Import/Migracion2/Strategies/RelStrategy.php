<?php

namespace App\Import\Migracion2\Strategies;

use App\Import\Migracion2\Contracts\RegistroStrategy;
use App\Import\Migracion2\DTO\Registro;
use App\Import\Migracion2\Services\ImportContext;
use App\Import\Migracion2\Services\RelacionadasM2Service;

final class RelStrategy implements RegistroStrategy
{
    public function __construct(
        private readonly RelacionadasM2Service $svc
    ) {}

    public function supports(string $tipo): bool
    {
        return $tipo === 'REL';
    }

    public function handle(Registro $registro, ImportContext $ctx): void
    {
        $this->svc->insertarDesdeRel($registro->campos);
    }
}
