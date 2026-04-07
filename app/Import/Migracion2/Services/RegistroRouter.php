<?php

namespace App\Import\Migracion2\Services;

use App\Import\Migracion2\Contracts\RegistroStrategy;
use App\Import\Migracion2\DTO\Registro;

final class RegistroRouter
{
    /** @var RegistroStrategy[] */
    private array $strategies;

    public function __construct(array $strategies)
    {
        $this->strategies = $strategies;
    }

    public function dispatch(Registro $registro, ImportContext $ctx): void
    {
        foreach ($this->strategies as $strategy) {
            if ($strategy->supports($registro->tipo)) {
                $strategy->handle($registro, $ctx);
            }
        }
    }
}
