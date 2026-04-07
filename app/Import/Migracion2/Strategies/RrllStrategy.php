<?php

namespace App\Import\Migracion2\Strategies;

use App\Import\Migracion2\Contracts\RegistroStrategy;
use App\Import\Migracion2\DTO\Registro;
use App\Import\Migracion2\Repositories\ClienteRepository;
use App\Import\Migracion2\Repositories\RrllRepository;
use App\Import\Migracion2\Services\ImportContext;
use App\Import\Migracion2\Services\CobranzaRrllM2Service;

final class RrllStrategy implements RegistroStrategy
{
    public function __construct(
        private readonly ClienteRepository $clientes,
        private readonly RrllRepository $rrll,
        private readonly CobranzaRrllM2Service $cobranzaRrll

    ) {}

    public function supports(string $tipo): bool
    {
        return $tipo === 'COB';
    }

    public function handle(Registro $registro, ImportContext $ctx): void
    {
        $c = $registro->campos;

        $rutEmpleador = $this->get($c, 2);
        $clienteId = $this->get($c, 7);
        $resolucion = $this->get($c, 10);

        $rutRrll = $this->get($c, 13);
        $dvRrll = $this->get($c, 14);
        $nombreCompleto = $this->normalizeText($this->get($c, 15));

        if ($rutEmpleador === null || $clienteId === null || $resolucion === null || $rutRrll === null || $dvRrll === null || $nombreCompleto === null) {
            return;
        }

        [$nombre, $apPaterno, $apMaterno] = $this->splitNombre($nombreCompleto);

        // Por si splitNombre produce strings, normaliza también
        $nombre    = $this->normalizeText($nombre);
        $apPaterno = $this->normalizeText($apPaterno);
        $apMaterno = $this->normalizeText($apMaterno);


        $remesaId = $ctx->getCachedSpId($clienteId);
        if ($remesaId === null) {
            $remesaId = $this->clientes->getSpIdByCodCliente($clienteId);
            $ctx->setCachedSpId($clienteId, $remesaId);
        }

        if ($remesaId === null) {
            return;
        }

        $payloadRrll = [
            'rut' => $rutRrll,
            'dv' => $dvRrll,
            'nombre' => $nombreCompleto,
            'remesa_id' => $remesaId,
            'resolucion_id' => $resolucion ?? null, // si aplica en tu tabla
        ];

        $this->rrll->upsert([
            'rut' => ltrim($rutRrll, '0') ?: '0',
            'dv' => $dvRrll,
            'nombre' => $nombreCompleto,
            'ap_paterno' => null,
            'ap_materno' => null,
            'resolucion' => $resolucion,
            'rut_empleador' => ltrim($rutEmpleador, '0') ?: '0',
            'remesa_id' => $remesaId,
        ]);

        // $this->cobranzaRrll->upsertDesdeRrll($c);
    }

    private function splitNombre(string $full): array
    {
        $full = preg_replace('/\s+/', ' ', trim($full));
        if ($full === '') return [null, null, null];

        $parts = explode(' ', $full);

        if (count($parts) === 1) {
            return [$parts[0], null, null];
        }

        if (count($parts) === 2) {
            return [$parts[0], $parts[1], null];
        }

        $apMaterno = array_pop($parts);
        $apPaterno = array_pop($parts);
        $nombre = implode(' ', $parts);

        return [$nombre ?: null, $apPaterno ?: null, $apMaterno ?: null];
    }

    private function get(array $campos, int $idx): ?string
    {
        $v = $campos[$idx] ?? null;
        if ($v === null) return null;
        $v = trim((string) $v);
        return $v === '' ? null : $v;
    }

    private function normalizeText(?string $value): ?string
    {
        if ($value === null) return null;

        $value = trim($value);
        if ($value === '') return null;

        if (mb_check_encoding($value, 'UTF-8')) {
            return $value;
        }

        $value = @mb_convert_encoding($value, 'UTF-8', ['Windows-1252', 'ISO-8859-1']);

        if (!mb_check_encoding($value, 'UTF-8')) {
            $value = @iconv('Windows-1252', 'UTF-8//IGNORE', $value);
        }

        return $value === '' ? null : $value;
    }
}
