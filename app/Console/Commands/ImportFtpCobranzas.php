<?php

namespace App\Console\Commands;

use App\Import\Migracion2\Repositories\ClienteRepository;
use App\Import\Migracion2\Repositories\EmpleadorRepository;
use App\Import\Migracion2\Repositories\RrllRepository;
use App\Import\Migracion2\Repositories\ResolucionRepository;
use App\Import\Migracion2\Repositories\AfiliadoM2Repository;
use App\Import\Migracion2\Repositories\DeudaM2Repository;
use App\Import\Migracion2\Repositories\CobranzaDeudaM2Repository;
use App\Import\Migracion2\Repositories\GuiCobranzaDocumentoRepository;
use App\Import\Migracion2\Repositories\DeudaEstadoM2Repository;
use App\Import\Migracion2\Repositories\CobranzaM2Repository;
use App\Import\Migracion2\Repositories\EstadoCobranzaRepository;
use App\Import\Migracion2\Repositories\CobranzaEstadoM2Repository;
use App\Import\Migracion2\Repositories\ProductoAperturacionRepository;
use App\Import\Migracion2\Repositories\AperturacionM2Repository;
use App\Import\Migracion2\Repositories\CobranzaAgenciaM2Repository;
use App\Import\Migracion2\Repositories\CobranzaRrllM2Repository;
use App\Import\Migracion2\Repositories\RelacionadasM2Repository;
use App\Import\Migracion2\Repositories\CobranzaDireccionM2Repository;
use App\Import\Migracion2\Repositories\UsuarioSicobRepository;
use App\Import\Migracion2\Repositories\ActividadM2Repository;
use App\Import\Migracion2\Repositories\VariableM2Repository;
use App\Import\Migracion2\Repositories\CobranzaComentariosM2Repository;
use App\Import\Migracion2\Repositories\CobranzaGastosM2Repository;
use App\Import\Migracion2\Repositories\CobranzaRitM2Repository;
use App\Import\Migracion2\Repositories\CobranzaCausaHistoriaM2Repository;

use App\Import\Migracion2\Services\ImportContext;
use App\Import\Migracion2\Services\RegistroParser;
use App\Import\Migracion2\Services\RegistroRouter;
use App\Import\Migracion2\Services\AfiliadoM2Service;
use App\Import\Migracion2\Services\DeudaM2Service;
use App\Import\Migracion2\Services\DeudaEstadoM2Service;
use App\Import\Migracion2\Services\CobranzaM2Service;
use App\Import\Migracion2\Services\CobranzaEstadoM2Service;
use App\Import\Migracion2\Services\AperturacionM2Service;
use App\Import\Migracion2\Services\CobranzaAgenciaM2Service;
use App\Import\Migracion2\Services\CobranzaRrllM2Service;
use App\Import\Migracion2\Services\RelacionadasM2Service;
use App\Import\Migracion2\Services\CobranzaDireccionM2Service;
use App\Import\Migracion2\Services\ActividadM2Service;
use App\Import\Migracion2\Services\ActividadVariableM2Service;
use App\Import\Migracion2\Services\CobranzaComentariosM2Service;
use App\Import\Migracion2\Services\CobranzaGastosM2Service;
use App\Import\Migracion2\Services\CobranzaRitM2Service;
use App\Import\Migracion2\Services\CobranzaCausaHistoriaM2Service;

use App\Import\Migracion2\Strategies\CobStrategy;
use App\Import\Migracion2\Strategies\RrllStrategy;
use App\Import\Migracion2\Strategies\DocResolucionStrategy;
use App\Import\Migracion2\Strategies\AfiStrategy;
use App\Import\Migracion2\Strategies\ApeStrategy;
use App\Import\Migracion2\Strategies\RelStrategy;
use App\Import\Migracion2\Strategies\DirStrategy;
use App\Import\Migracion2\Strategies\ActStrategy;
use App\Import\Migracion2\Strategies\VarStrategy;
use App\Import\Migracion2\Strategies\ComStrategy;
use App\Import\Migracion2\Strategies\GasStrategy;
use App\Import\Migracion2\Strategies\RitStrategy;
use App\Import\Migracion2\Strategies\CobranzaRrllStrategy;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

final class ImportFtpCobranzas extends Command
{
    protected $signature = 'migracion:import-ftp
    {cliente}
    {anio}
    {subcarpeta?}
    {--file= : Nombre exacto del archivo a procesar (nombre o ruta completa)}
    {--dry-run}';

    protected $description = 'Lee archivos desde DISCO LOCAL por cliente/año e inserta en BD';

    private const LOCAL_ROOT = '/home/orpro7041142/Documentos/MIGRACION2026_LOCAL';

    public function handle(): int
    {
        $clienteArg = (string) $this->argument('cliente');
        $anioArg    = (string) $this->argument('anio');
        $subcarpeta = $this->argument('subcarpeta');

        DB::disableQueryLog();

        $clienteUpper = strtoupper($clienteArg);

        $baseDir = (strcasecmp($clienteArg, 'Pruebas') === 0)
            ? self::LOCAL_ROOT
            : rtrim(self::LOCAL_ROOT, '/') . '/' . trim($clienteArg) . '/A_' . trim($anioArg);

        if ($subcarpeta !== null && $subcarpeta !== '') {
            $baseDir = rtrim($baseDir, '/') . '/' . trim($subcarpeta);
        }

        if (! is_dir($baseDir)) {
            $this->error("No existe la carpeta LOCAL: {$baseDir}");
            return self::FAILURE;
        }

        $fileOpt = $this->option('file');

        if ($fileOpt) {
            $fileOpt = ltrim((string) $fileOpt, '/');

            // Permite:
            // --file=ficha_XXXX.txt  (se asume dentro de $baseDir)
            // --file=/ruta/completa/ficha_XXXX.txt (ruta completa)
            // --file=Cliente/A_2025/ficha_XXXX.txt (ruta relativa a LOCAL_ROOT)
            if (str_starts_with($fileOpt, '/')) {
                $path = $fileOpt;
            } elseif (str_contains($fileOpt, '/')) {
                $path = rtrim(self::LOCAL_ROOT, '/') . '/' . $fileOpt;
            } else {
                $path = rtrim($baseDir, '/') . '/' . $fileOpt;
            }

            if (! preg_match('/\.TXT$/i', $path)) {
                $this->error("Solo se permite cargar .TXT. Archivo recibido: {$path}");
                return self::FAILURE;
            }

            if (! is_file($path)) {
                $this->error("No existe el archivo LOCAL: {$path}");
                return self::FAILURE;
            }

            $files = collect([$path]);
        } else {
            $files = collect(glob(rtrim($baseDir, '/') . '/*.txt', GLOB_NOSORT) ?: [])
                ->merge(glob(rtrim($baseDir, '/') . '/*.TXT', GLOB_NOSORT) ?: [])
                ->unique()
                ->values();
        }

        $this->info("Carpeta base (LOCAL): {$baseDir}");
        $this->info("Archivos encontrados: " . $files->count());

        $parser = new RegistroParser();

        $clientesRepo = new ClienteRepository();
        $empleadorRepo = new EmpleadorRepository();
        $rrllRepo = new RrllRepository();
        $resRepo = new ResolucionRepository();

        $afiRepo = new AfiliadoM2Repository();
        $deudaRepo = new DeudaM2Repository();
        $cobDeudaRepo = new CobranzaDeudaM2Repository();

        $guiDocRepo = new GuiCobranzaDocumentoRepository();

        $resSvc = new \App\Import\Migracion2\Services\ResolucionM2Service($clientesRepo, $resRepo, $guiDocRepo);
        $afiSvc = new AfiliadoM2Service($clientesRepo, $afiRepo);

        $deudaEstadoRepo = new DeudaEstadoM2Repository();
        $deudaEstadoSvc = new DeudaEstadoM2Service($guiDocRepo, $deudaEstadoRepo);

        $prodApertRepo = new ProductoAperturacionRepository();
        $apertRepo = new AperturacionM2Repository();
        $apertSvc = new AperturacionM2Service($prodApertRepo, $apertRepo, $clientesRepo);

        $deudaSvc = new DeudaM2Service(
            $clientesRepo,
            $deudaRepo,
            $cobDeudaRepo,
            $deudaEstadoSvc,
            $apertSvc
        );

        $cobranzaRepo = new CobranzaM2Repository();
        $cobranzaSvc = new CobranzaM2Service($clientesRepo, $cobranzaRepo);

        $estadoCobRepo = new EstadoCobranzaRepository();
        $cobranzaEstadoRepo = new CobranzaEstadoM2Repository();
        $cobranzaEstadoSvc = new CobranzaEstadoM2Service($estadoCobRepo, $cobranzaEstadoRepo);

        $cobAgRepo = new CobranzaAgenciaM2Repository();
        $cobAgSvc = new CobranzaAgenciaM2Service($cobAgRepo);

        $cobRrllRepo = new CobranzaRrllM2Repository();
        $cobRrllSvc  = new CobranzaRrllM2Service($cobRrllRepo);

        $relRepo = new RelacionadasM2Repository();
        $relSvc = new RelacionadasM2Service($relRepo);

        $dirRepo = new CobranzaDireccionM2Repository();
        $dirSvc = new CobranzaDireccionM2Service($dirRepo);

        $gastosRepo = new CobranzaGastosM2Repository();
        $gastosSvc  = new CobranzaGastosM2Service($gastosRepo);

        // $ritRepo = new CobranzaRitM2Repository();
        // $ritSvc  = new CobranzaRitM2Service($ritRepo);

        $causaHistoriaRepo = new CobranzaCausaHistoriaM2Repository();
        $causaHistoriaSvc  = new CobranzaCausaHistoriaM2Service($causaHistoriaRepo);

        $ritRepo = new CobranzaRitM2Repository();
        $ritSvc  = new CobranzaRitM2Service(
            $ritRepo,
            $causaHistoriaSvc
        );

        $usuarioSicobRepo = new UsuarioSicobRepository();

        $comentariosRepo = new CobranzaComentariosM2Repository();
        $comentariosSvc  = new CobranzaComentariosM2Service(
            $comentariosRepo,
            $usuarioSicobRepo
        );

        $varRepo   = new VariableM2Repository();
        $actVarSvc = new ActividadVariableM2Service($varRepo);

        $actRepo = new ActividadM2Repository();
        $actSvc  = new ActividadM2Service($actRepo, $actVarSvc, $usuarioSicobRepo);

        $router = new RegistroRouter([
            new CobStrategy(
                $clientesRepo,
                $empleadorRepo,
                $resSvc,
                $afiSvc,
                $deudaSvc,
                $cobranzaSvc,
                $cobranzaEstadoSvc,
                $cobAgSvc,
            ),
            new RrllStrategy($clientesRepo, $rrllRepo, $cobRrllSvc),
            new CobranzaRrllStrategy($cobRrllSvc),

            new DocResolucionStrategy($resSvc, $afiSvc, $deudaSvc, $deudaEstadoSvc),
            new AfiStrategy($afiSvc, $deudaSvc),
            new ApeStrategy($apertSvc),
            new RelStrategy($relSvc),
            new DirStrategy($dirSvc),
            new ActStrategy($actSvc),
            new VarStrategy($actSvc),
            new ComStrategy($comentariosSvc),
            new GasStrategy($gastosSvc),
            new RitStrategy($ritSvc),
        ]);

        foreach ($files as $path) {
            $this->line("Procesando: {$path}");

            $archivo = basename($path);

            $logId = DB::table('paso.import_ftp_cargas')->insertGetId([
                'cliente'    => $clienteUpper,
                'anio'       => ctype_digit($anioArg) ? (int) $anioArg : null,
                'carpeta'    => $baseDir,
                'archivo'    => $archivo,
                'path'       => $path,
                'estado'     => 'PROCESSING',
                'started_at' => now(),
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            $stream = @fopen($path, 'r');
            if (! is_resource($stream)) {
                DB::table('paso.import_ftp_cargas')->where('id', $logId)->update([
                    'estado'        => 'ERROR',
                    'mensaje_error' => 'No pude abrir archivo local (fopen)',
                    'finished_at'   => now(),
                    'updated_at'    => now(),
                ]);
                $this->error("No pude abrir archivo local: {$path}");
                continue;
            }

            // ==========================
            // CHUNKING DE TRANSACCIONES
            // ==========================
            $ctx = new ImportContext($clienteUpper, $anioArg, $path);

            $lineNo = 0;
            $processed = 0;

            // Por VPN conviene reducir commits => 10000.
            // En --dry-run mantenemos UNA sola transacción para poder hacer rollback total al final.
            $chunkSize = $this->option('dry-run') ? PHP_INT_MAX : 10000;

            $inTx = false;
            $processedInChunk = 0;

            $beginTx = function () use (&$inTx) {
                if (! $inTx) {
                    DB::beginTransaction();
                    DB::statement("SET LOCAL synchronous_commit = OFF");
                    $inTx = true;
                }
            };

            $commitChunk = function () use (&$inTx, $ctx, $actSvc, $deudaSvc) {
                if (! $inTx) {
                    return;
                }

                // Asegura consistencia de pendientes antes de commitear
                $actSvc->flushPendiente($ctx);
                $deudaSvc->flushDeudasDocPendientes($ctx);

                DB::commit();
                $inTx = false;
            };

            $rollbackTx = function () use (&$inTx) {
                if ($inTx) {
                    DB::rollBack();
                    $inTx = false;
                }
            };

            try {
                $beginTx();

                while (($line = fgets($stream)) !== false) {
                    $lineNo++;

                    $registro = $parser->parse($line);
                    if (! $registro) {
                        continue;
                    }

                    $processed++;
                    $processedInChunk++;

                    $router->dispatch($registro, $ctx);

                    if ($processedInChunk >= $chunkSize) {
                        $commitChunk();
                        $processedInChunk = 0;
                        $beginTx();
                    }
                }

                if ($this->option('dry-run')) {
                    // En dry-run no se persiste nada
                    $actSvc->flushPendiente($ctx);
                    $deudaSvc->flushDeudasDocPendientes($ctx);
                    $rollbackTx();

                    DB::table('paso.import_ftp_cargas')->where('id', $logId)->update([
                        'estado'            => 'DRY_RUN',
                        'lineas_total'      => $lineNo,
                        'lineas_procesadas' => $processed,
                        'finished_at'       => now(),
                        'updated_at'        => now(),
                    ]);
                } else {
                    // Cierra el último chunk (con flush)
                    $commitChunk();

                    DB::table('paso.import_ftp_cargas')->where('id', $logId)->update([
                        'estado'            => 'OK',
                        'lineas_total'      => $lineNo,
                        'lineas_procesadas' => $processed,
                        'finished_at'       => now(),
                        'updated_at'        => now(),
                    ]);
                }
            } catch (\Throwable $e) {
                $rollbackTx();

                DB::table('paso.import_ftp_cargas')->where('id', $logId)->update([
                    'estado'            => 'ERROR',
                    'lineas_total'      => $lineNo,
                    'lineas_procesadas' => $processed,
                    'linea_error'       => $lineNo,
                    'mensaje_error'     => mb_substr($e->getMessage(), 0, 2000),
                    'finished_at'       => now(),
                    'updated_at'        => now(),
                ]);

                $this->error("Error en {$path} (línea {$lineNo}): " . $e->getMessage());
            } finally {
                if (is_resource($stream)) {
                    fclose($stream);
                }
            }
        }

        return self::SUCCESS;
    }
}
