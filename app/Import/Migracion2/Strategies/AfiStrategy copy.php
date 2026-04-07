<?php

namespace App\Import\Migracion2\Strategies;

use App\Import\Migracion2\Contracts\RegistroStrategy;
use App\Import\Migracion2\DTO\Registro;
use App\Import\Migracion2\Services\AfiliadoM2Service;
use App\Import\Migracion2\Services\DeudaM2Service;
use App\Import\Migracion2\Services\ImportContext;

final class AfiStrategy implements RegistroStrategy
{
    public function __construct(
        private readonly AfiliadoM2Service $afiliados,
        private readonly DeudaM2Service $deudas
    ) {}

    public function supports(string $tipo): bool
    {
        return $tipo === 'AFI';
    }

    public function handle(Registro $registro, ImportContext $ctx): void
    {
        $c = $registro->campos;

        $cobranza   = $this->get($c, 1);
        $resolucion = $this->get($c, 4);
        $planilla   = $this->get($c, 5);
        $periodo    = $this->get($c, 6);

        if (!$cobranza || !$periodo || !$resolucion || !$planilla) {
            return;
        }

        $key = $ctx->makeKey($cobranza, $periodo, $resolucion, $planilla);

        $ctx->markKeyConAfi($key);

        $tieneDoc = $ctx->hasDocForKey($key);
        $tieneCob = $ctx->getCobForFicha($cobranza) !== null;

        // Si ya tengo DOC + COB, inserto afiliado inmediatamente
        if ($tieneDoc && $tieneCob) {
            $this->afiliados->insertarDesdeAfi($c, $ctx);
            // $this->deudas->actualizarAfiliadoDesdeAfi($c, $ctx);
            $this->deudas->insertarDesdeAfi($c, $ctx);

            return;
        }

        // Si no, lo dejo pendiente para que DOC lo “despache” cuando corresponda
        $ctx->addAfiPendiente($cobranza, $key, $c);
    }

    private function get(array $campos, int $idx): ?string
    {
        $v = $campos[$idx] ?? null;
        if ($v === null) return null;
        $v = trim((string) $v);
        return $v === '' ? null : $v;
    }
}
