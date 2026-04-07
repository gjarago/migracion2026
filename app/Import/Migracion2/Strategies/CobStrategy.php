<?php

namespace App\Import\Migracion2\Strategies;

use App\Import\Migracion2\Contracts\RegistroStrategy;
use App\Import\Migracion2\DTO\Registro;
use App\Import\Migracion2\Repositories\ClienteRepository;
use App\Import\Migracion2\Repositories\EmpleadorRepository;
use App\Import\Migracion2\Services\AfiliadoM2Service;
use App\Import\Migracion2\Services\ImportContext;
use App\Import\Migracion2\Services\ResolucionM2Service;
use App\Import\Migracion2\Services\DeudaM2Service;
use App\Import\Migracion2\Services\CobranzaM2Service;
use App\Import\Migracion2\Services\CobranzaEstadoM2Service;
use App\Import\Migracion2\Services\CobranzaAgenciaM2Service;

final class CobStrategy implements RegistroStrategy
{
    public function __construct(
        private readonly ClienteRepository $clientes,
        private readonly EmpleadorRepository $empleadores,
        private readonly ResolucionM2Service $resolucionSvc,
        private readonly AfiliadoM2Service $afiliados,
        private readonly DeudaM2Service $deudas,
        private readonly CobranzaM2Service $cobranzas,
        private readonly CobranzaEstadoM2Service $cobranzaEstados,
        private readonly CobranzaAgenciaM2Service $cobranzaAgencia

    ) {}

    public function supports(string $tipo): bool
    {
        return $tipo === 'COB';
    }

    public function handle(Registro $registro, ImportContext $ctx): void
    {
        $c = $registro->campos;

        $rut = $this->get($c, 2);
        $dv = $this->get($c, 3);
        $razonSocial = $this->get($c, 4);
        $clienteId = $this->get($c, 7);
        $resolucion = $this->get($c, 10);

        if ($rut === null || $dv === null || $razonSocial === null || $clienteId === null || $resolucion === null) {
            return;
        }

        $rut = ltrim($rut, '0');
        if ($rut === '') {
            $rut = '0';
        }

        $remesaId = $ctx->getCachedSpId($clienteId);
        if ($remesaId === null) {
            $remesaId = $this->clientes->getSpIdByCodCliente($clienteId);
            $ctx->setCachedSpId($clienteId, $remesaId);
        }

        if ($remesaId === null) {
            return;
        }

        $payloadEmpleador = [
            'rut' => $rut,
            'dv' => $dv,
            'razon_social' => $razonSocial,
            'resolucion_id' => $resolucion,
            'remesa_id' => $remesaId,
        ];

        $this->empleadores->upsert([
            'rut' => $rut,
            'dv' => $dv,
            'razon_social' => $razonSocial,
            'resolucion_id' => $resolucion,
            'remesa_id' => $remesaId,
        ]);

        $ficha = $this->get($c, 1);
        $producto = $this->get($c, 7);
        $rutEmpleador = $this->get($c, 2);
        $rutRrll = $this->get($c, 13);

        // if ($ficha && $clienteId && $producto && $rutEmpleador && $rutRrll) {
        if ($ficha && $clienteId && $producto && $rutEmpleador) {
            $ctx->setCobForFicha($ficha, [
                'cliente_id' => $clienteId,
                'producto' => $producto,
                'rut_empleador' => ltrim($rutEmpleador, '0') ?: '0',
                'rut_rrll'      => $rutRrll !== null
                        ? (ltrim($rutRrll, '0') ?: '0')
                        : null,
            ]);

            foreach ($ctx->pullDocPendientes($ficha) as $docCampos) {
                $this->resolucionSvc->insertarDesdeDoc($docCampos, $ctx);
            }

            $keys = $ctx->pullAfiKeysForFicha($ficha);
            foreach ($keys as $key) {
                if ($ctx->hasDocForKey($key)) {
                    $afiRows = $ctx->pullAfiPendientes($key);
                    foreach ($afiRows as $afiCampos) {
                        $this->afiliados->insertarDesdeAfi($afiCampos, $ctx);
                        $this->deudas->insertarDesdeAfi($afiCampos, $ctx);
                    }
                }
            }
        }

        $this->cobranzas->insertarDesdeCob($c, $ctx);

        $this->cobranzaEstados->upsertDesdeCob($c);

        $this->cobranzaAgencia->upsertDesdeCob($c);
    }

    // private function get(array $campos, int $idx): ?string
    // {
    //     $v = $campos[$idx] ?? null;
    //     if ($v === null) return null;
    //     $v = trim((string) $v);
    //     return $v === '' ? null : $v;
    // }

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

    private function get(array $campos, int $idx): ?string
    {
        $v = $campos[$idx] ?? null;
        if ($v === null) return null;

        $v = trim((string) $v);
        if ($v === '') return null;

        if (mb_check_encoding($v, 'UTF-8')) {
            return $v;
        }

        $v2 = @mb_convert_encoding($v, 'UTF-8', ['Windows-1252', 'ISO-8859-1']);
        if (!mb_check_encoding($v2, 'UTF-8')) {
            $v2 = @iconv('Windows-1252', 'UTF-8//IGNORE', $v);
        }

        $v2 = trim((string) $v2);
        return $v2 === '' ? null : $v2;
    }
}
