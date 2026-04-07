<?php

namespace App\Import\Migracion2\Strategies;

use App\Import\Migracion2\Contracts\RegistroStrategy;
use App\Import\Migracion2\DTO\Registro;
use App\Import\Migracion2\Services\AfiliadoM2Service;
use App\Import\Migracion2\Services\DeudaEstadoM2Service;
use App\Import\Migracion2\Services\DeudaM2Service;
use App\Import\Migracion2\Services\ImportContext;
use App\Import\Migracion2\Services\ResolucionM2Service;

final class DocResolucionStrategy implements RegistroStrategy
{
    public function __construct(
        private readonly ResolucionM2Service $svc,
        private readonly AfiliadoM2Service $afiliados,
        private readonly DeudaM2Service $deudas,
        private readonly DeudaEstadoM2Service $deudaEstados
    ) {}

    public function supports(string $tipo): bool
    {
        return $tipo === 'DOC';
    }

    public function handle(Registro $registro, ImportContext $ctx): void
    {
        $c = $registro->campos;

        $docCobranza = $this->get($c, 1);
        $docPeriodo  = $this->get($c, 3);
        $docPlanilla = $this->get($c, 4);
        $docRes      = $this->get($c, 7);
        
        // ✅ FIX REAL: si planilla viene vacía, además de usar '0',
        // la dejamos escrita en el array original para que los Services vean lo mismo.
        if ($docPlanilla === null) {
            $docPlanilla = '0';
            $c[4] = '0';
            // $registro->campos = $c; // opcional, por claridad
        }

        if ($docCobranza && $docPeriodo && $docRes) {

            $key = $ctx->makeKey($docCobranza, $docPeriodo, $docRes, $docPlanilla);

            // Importante: guardamos el DOC ya con planilla normalizada
            $ctx->setDocForKey($key, $c);

            $this->deudaEstados->registrarDesdeDoc($c, $ctx);

            // Aquí DeudaM2Service vuelve a leer c[4], ahora ya es '0'
            $this->deudas->insertarDesdeDoc($c, $ctx);

            if ($ctx->getCobForFicha($docCobranza) !== null) {
                $afiRows = $ctx->pullAfiPendientes($key);
                foreach ($afiRows as $afiCampos) {
                    $this->afiliados->insertarDesdeAfi($afiCampos, $ctx);
                    $this->deudas->actualizarAfiliadoDesdeAfi($afiCampos, $ctx);
                }
            }
        }

        // Resolución M2 (se mantiene como estaba)
        $this->svc->insertarDesdeDoc($c, $ctx);
    }

    private function get(array $campos, int $idx): ?string
    {
        $v = $campos[$idx] ?? null;
        if ($v === null) return null;
        $v = trim((string) $v);
        return $v === '' ? null : $v;
    }
}
