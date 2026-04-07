<?php

namespace App\Import\Migracion2\Strategies;

use App\Import\Migracion2\Contracts\RegistroStrategy;
use App\Import\Migracion2\DTO\Registro;
use App\Import\Migracion2\Services\CobranzaComentariosM2Service;
use App\Import\Migracion2\Services\ImportContext;

final class ComStrategy implements RegistroStrategy
{
    public function __construct(
        private readonly CobranzaComentariosM2Service $svc
    ) {}

    public function supports(string $tipo): bool
    {
        return $tipo === 'COM';
    }

    public function handle(Registro $registro, ImportContext $ctx): void
    {
        $this->svc->insertarDesdeCom($registro->campos, $ctx);
    }
}
