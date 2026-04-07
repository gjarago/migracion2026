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
use Illuminate\Support\Facades\Storage;

class ImportFtpCobranzas extends Command
{
    // protected $signature = 'migracion:import-ftp
    // {cliente}
    // {anio}
    // {--file= : Nombre exacto del archivo a procesar (nombre o ruta completa)}
    // {--dry-run}';

    protected $signature = 'migracion:import-ftp
    {cliente}
    {anio}
    {--file= : Nombre exacto del archivo a procesar (nombre o ruta completa)}
    {--manifest= : Archivo de texto con la lista de fichas a procesar}
    {--dry-run}';

    protected $description = 'Lee archivos desde FTP por cliente/año e inserta en BD';

    public function handle(): int
    {
        $clienteArg = (string) $this->argument('cliente');
        $anioArg    = (string) $this->argument('anio');

        $clienteUpper = strtoupper($clienteArg);

        $disk = Storage::disk('ftp');

        // Nueva lógica de carpeta:
        // - Si cliente es "Pruebas" => carpeta "Pruebas" (archivos en la raíz)
        // - Si no => "{cliente}/A_{anio}"
        // $baseDir = (strcasecmp($clienteArg, 'Pruebas') === 0)
        //     ? 'Pruebas'
        //     : trim($clienteArg) . '/A_' . trim($anioArg);

        $baseDir = (strcasecmp($clienteArg, 'Pruebas') === 0)
            ? '' // root del disco ftp ya apunta a /NASVMS/Migracion/Pruebas
            : trim($clienteArg) . '/A_' . trim($anioArg);


        if (! $disk->exists($baseDir)) {
            $this->error("No existe la carpeta FTP: {$baseDir}");
            return self::FAILURE;
        }

        // $fileOpt = $this->option('file');

        // if ($fileOpt) {
        //     $fileOpt = ltrim((string) $fileOpt, '/');

        //     // Permite:
        //     // --file=FICHA_XXXX.TXT  (se asume dentro de $baseDir)
        //     // --file=Cliente/A_2026/FICHA_XXXX.TXT (ruta completa)
        //     $path = str_contains($fileOpt, '/')
        //         ? $fileOpt
        //         : "{$baseDir}/{$fileOpt}";

        //     // if (! $disk->exists($path)) {
        //     //     $this->error("No existe el archivo en FTP: {$path}");
        //     //     return self::FAILURE;
        //     // }

        //     if ($baseDir !== '' && ! $disk->exists($baseDir)) {
        //         $this->error("No existe la carpeta FTP: {$baseDir}");
        //         return self::FAILURE;
        //     }


        //     if (! preg_match('/\.TXT$/i', $path)) {
        //         $this->error("Solo se permite cargar .TXT. Archivo recibido: {$path}");
        //         return self::FAILURE;
        //     }

        //     $files = collect([$path]);
        //     // } else {
        //     //     // Si no se indica archivo => todos los TXT de la carpeta año
        //     //     $files = collect($disk->files($baseDir))
        //     //         ->filter(fn($p) => preg_match('/\.TXT$/i', $p))
        //     //         ->values();
        //     // }
        // } else {
        //     // Si no se indica archivo => todos los TXT de la carpeta año (FTP seguro)
        //     $paths = [];

        //     foreach ($disk->listContents($baseDir, false) as $item) { // false = no recursivo
        //         if ($item->isFile()) {
        //             $p = $item->path();
        //             if (preg_match('/\.TXT$/i', $p)) {
        //                 $paths[] = $p;
        //             }
        //         }
        //     }

        //     $files = collect($paths)->values();
        // }

        $fileOpt = $this->option('file');
        $manifest = $this->option('manifest');

        if ($fileOpt) {
            $fileOpt = ltrim((string) $fileOpt, '/');

            $path = str_contains($fileOpt, '/')
                ? $fileOpt
                : "{$baseDir}/{$fileOpt}";

            if (! preg_match('/\.TXT$/i', $path)) {
                $this->error("Solo se permite cargar .TXT. Archivo recibido: {$path}");
                return self::FAILURE;
            }

            $files = collect([$path]);
        } elseif ($manifest) {
            if (! is_file($manifest)) {
                $this->error("No existe el manifest: {$manifest}");
                return self::FAILURE;
            }

            $files = collect(file($manifest, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES))
                ->map(fn($p) => ltrim(trim($p), '/'))
                ->map(fn($p) => str_contains($p, '/') ? $p : "{$baseDir}/{$p}")
                ->filter(fn($p) => preg_match('/\.TXT$/i', $p))
                ->values();
        } else {
            $paths = [];
            foreach ($disk->listContents($baseDir, false) as $item) {
                if ($item->isFile()) {
                    $p = $item->path();
                    if (preg_match('/\.TXT$/i', $p)) {
                        $paths[] = $p;
                    }
                }
            }
            $files = collect($paths)->values();
        }


        $this->info("Carpeta base: {$baseDir}");
        $this->info("Archivos encontrados: " . $files->count());
        $this->line("Ejemplo primer archivo: " . ($files->first() ?? '(ninguno)'));
        $this->line("Ejemplo último archivo: " . ($files->last() ?? '(ninguno)'));


        $parser = new RegistroParser();

        $clientesRepo = new ClienteRepository();
        $empleadorRepo = new EmpleadorRepository();
        $rrllRepo = new RrllRepository();
        $resRepo = new ResolucionRepository();

        $afiRepo = new AfiliadoM2Repository();
        $deudaRepo = new DeudaM2Repository();
        $cobDeudaRepo = new CobranzaDeudaM2Repository();

        // Evitar duplicados: una sola instancia
        $guiDocRepo = new GuiCobranzaDocumentoRepository();

        $resSvc = new \App\Import\Migracion2\Services\ResolucionM2Service($clientesRepo, $resRepo, $guiDocRepo);
        $afiSvc = new AfiliadoM2Service($clientesRepo, $afiRepo);

        $deudaEstadoRepo = new DeudaEstadoM2Repository();
        $deudaEstadoSvc = new DeudaEstadoM2Service($guiDocRepo, $deudaEstadoRepo);

        $prodApertRepo = new ProductoAperturacionRepository();
        $apertRepo = new AperturacionM2Repository();
        $apertSvc = new AperturacionM2Service($prodApertRepo, $apertRepo);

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

        $ritRepo = new CobranzaRitM2Repository();
        $ritSvc  = new CobranzaRitM2Service($ritRepo);

        $usuarioSicobRepo = new UsuarioSicobRepository();

        $comentariosRepo = new CobranzaComentariosM2Repository();
        $comentariosSvc  = new CobranzaComentariosM2Service(
            $comentariosRepo,
            $usuarioSicobRepo
        );

        // Evitar duplicados: una sola instancia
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

            // Registro en BD (fuera de la transacción del import)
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

            $stream = $disk->readStream($path);
            if ($stream === false) {
                DB::table('paso.import_ftp_cargas')->where('id', $logId)->update([
                    'estado'        => 'ERROR',
                    'mensaje_error' => 'No pude abrir stream del archivo',
                    'finished_at'   => now(),
                    'updated_at'    => now(),
                ]);
                $this->error("No pude abrir stream: {$path}");
                continue;
            }

            $ctx = new ImportContext($clienteUpper, $anioArg, $path);

            $lineNo = 0;
            $processed = 0;

            DB::beginTransaction();
            try {
                while (($line = fgets($stream)) !== false) {
                    $lineNo++;

                    $registro = $parser->parse($line);
                    if (!$registro) {
                        continue;
                    }

                    $processed++;
                    $router->dispatch($registro, $ctx);
                }

                // $deudaSvc->flushDeudasDocPendientes($ctx);

                $actSvc->flushPendiente($ctx);
                $deudaSvc->flushDeudasDocPendientes($ctx);


                if (is_resource($stream)) {
                    fclose($stream);
                }

                if ($this->option('dry-run')) {
                    DB::rollBack();

                    DB::table('paso.import_ftp_cargas')->where('id', $logId)->update([
                        'estado'            => 'DRY_RUN',
                        'lineas_total'      => $lineNo,
                        'lineas_procesadas' => $processed,
                        'finished_at'       => now(),
                        'updated_at'        => now(),
                    ]);
                } else {
                    DB::commit();

                    DB::table('paso.import_ftp_cargas')->where('id', $logId)->update([
                        'estado'            => 'OK',
                        'lineas_total'      => $lineNo,
                        'lineas_procesadas' => $processed,
                        'finished_at'       => now(),
                        'updated_at'        => now(),
                    ]);
                }
            } catch (\Throwable $e) {
                if (is_resource($stream)) {
                    fclose($stream);
                }
                DB::rollBack();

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
            }
        }

        return self::SUCCESS;
    }
}
