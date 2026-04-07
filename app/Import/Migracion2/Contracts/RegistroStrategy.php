<?php

namespace App\Import\Migracion2\Contracts;

use App\Import\Migracion2\DTO\Registro;
use App\Import\Migracion2\Services\ImportContext;

interface RegistroStrategy
{
    public function supports(string $tipo): bool;

    public function handle(Registro $registro, ImportContext $ctx): void;
}
