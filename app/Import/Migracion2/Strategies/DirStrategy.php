<?php

namespace App\Import\Migracion2\Strategies;

use App\Import\Migracion2\Contracts\RegistroStrategy;
use App\Import\Migracion2\DTO\Registro;
use App\Import\Migracion2\Services\CobranzaDireccionM2Service;
use App\Import\Migracion2\Services\ImportContext;

final class DirStrategy implements RegistroStrategy
{
    public function __construct(
        private readonly CobranzaDireccionM2Service $svc
    ) {}

    public function supports(string $tipo): bool
    {
        return $tipo === 'DIR';
    }

    public function handle(Registro $registro, ImportContext $ctx): void
    {
        $this->svc->insertarDesdeDir($registro->campos);
    }
}
