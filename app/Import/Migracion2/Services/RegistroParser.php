<?php

namespace App\Import\Migracion2\Services;

use App\Import\Migracion2\DTO\Registro;

final class RegistroParser
{
    public function parse(string $line): ?Registro
    {
        $line = rtrim($line, "\r\n");
        if ($line === '') {
            return null;
        }

        $campos = array_map(static fn ($v) => trim($v), explode('|', $line));
        $tipo = $campos[0] ?? null;

        if (!$tipo) {
            return null;
        }

        return new Registro($tipo, $campos);
    }
}
