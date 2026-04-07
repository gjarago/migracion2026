<?php

namespace App\Import\Migracion2\DTO;

final class Registro
{
    public function __construct(
        public readonly string $tipo,
        public readonly array $campos
    ) {}
}
