<?php

namespace App\Import\Migracion2\Strategies;

use App\Import\Migracion2\Contracts\RegistroStrategy;
use App\Import\Migracion2\DTO\Registro;
use App\Import\Migracion2\Services\AperturacionM2Service;
use App\Import\Migracion2\Services\ImportContext;

final class ApeStrategy implements RegistroStrategy
{
    public function __construct(
        private readonly AperturacionM2Service $svc
    ) {}

    public function supports(string $tipo): bool
    {
        return $tipo === 'APE';
    }

    public function handle(Registro $registro, ImportContext $ctx): void
    {
        $c = $registro->campos;

        $cobranza   = $this->get($c, 1);
        $periodo    = $this->get($c, 9);
        $resolucion = $this->get($c, 10);
        $planilla   = $this->get($c, 11);

        // ✅ FIX: si planilla viene vacía, usar "0" y persistirlo en el array
        if ($planilla === null) {
            $planilla = '0';
            $c[11] = '0';
        }

        if (!$cobranza || !$periodo || !$resolucion) {
            return;
        }

        $key = $ctx->makeKey($cobranza, $periodo, $resolucion, $planilla);

        $rutAfi = $this->rutFromApe($c);
        if ($rutAfi !== null) {
            $deudaByRut = $ctx->getDeudaIdForKeyRut($key, $rutAfi);
            if ($deudaByRut !== null) {
                $this->svc->insertarDesdeApe($c, $ctx, $deudaByRut);
                return;
            }
        }

        $deudaIdUnica = $ctx->getDeudaIdForKey($key);
        if ($deudaIdUnica !== null) {
            $this->svc->insertarDesdeApe($c, $ctx, $deudaIdUnica);
            return;
        }

        $deudas = $ctx->getDeudaIdsForKey($key);
        if (!empty($deudas)) {
            $deudaId = (int) $deudas[0];
            $this->svc->insertarDesdeApe($c, $ctx, $deudaId);
            return;
        }

        $ctx->addApePendiente($key, $c);
    }

    private function rutFromApe(array $campos): ?int
    {
        $v = $campos[2] ?? null;
        if ($v === null) return null;

        $s = trim((string) $v);
        if ($s === '') return null;

        $s = preg_replace('/[^0-9]/', '', $s);
        $s = ltrim($s, '0');
        if ($s === '') return null;

        return (int) $s;
    }

    private function get(array $campos, int $idx): ?string
    {
        $v = $campos[$idx] ?? null;
        if ($v === null) return null;
        $v = trim((string) $v);
        return $v === '' ? null : $v;
    }
}