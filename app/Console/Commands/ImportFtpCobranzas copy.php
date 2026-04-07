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
use App\Import\Migracion2\Repositories\ActividadVariableM2Repository;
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

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

class ImportFtpCobranzas extends Command
{
    protected $signature = 'migracion:import-ftp 
    {cliente} 
    {anio} 
    {--file= : Nombre exacto del archivo a procesar}
    {--dry-run}';

    protected $description = 'Lee archivos desde FTP por cliente/año e inserta en BD';

    public function handle(): int
    {
        $cliente = strtoupper((string) $this->argument('cliente'));
        $anio = (string) $this->argument('anio');

        $disk = Storage::disk('ftp');
        $baseDir = '';

        if (!$disk->exists($baseDir)) {
            $this->error("No existe la carpeta FTP: {$baseDir}");
            return self::FAILURE;
        }

        $file = $this->option('file');

        if ($file) {

            $path = ltrim($file, '/');

            if (! $disk->exists($path)) {
                $this->error("No existe el archivo en FTP: {$path}");
                return self::FAILURE;
            }

            $files = collect([$path]);
        } else {

            $files = collect($disk->files($baseDir))
                ->filter(
                    fn($p) =>
                    str_ends_with(strtoupper($p), '.TXT') ||
                        str_ends_with(strtoupper($p), '.DAT')
                )
                ->values();
        }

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

        $guiDocRepo = new GuiCobranzaDocumentoRepository();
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

        $varRepo   = new VariableM2Repository();
        $actVarSvc = new ActividadVariableM2Service($varRepo);

        $actRepo = new ActividadM2Repository();
        $actSvc  = new ActividadM2Service($actRepo, $actVarSvc, $usuarioSicobRepo);

        $varRepo = new VariableM2Repository();
        $actVarSvc = new ActividadVariableM2Service($varRepo);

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

            $stream = $disk->readStream($path);
            if ($stream === false) {
                $this->error("No pude abrir stream: {$path}");
                continue;
            }

            $ctx = new ImportContext($cliente, $anio, $path);

            DB::beginTransaction();
            try {
                while (($line = fgets($stream)) !== false) {
                    $registro = $parser->parse($line);
                    if (!$registro) {
                        continue;
                    }

                    $router->dispatch($registro, $ctx);
                }

                if (is_resource($stream)) {
                    fclose($stream);
                }

                if ($this->option('dry-run')) {
                    DB::rollBack();
                } else {
                    DB::commit();
                }
            } catch (\Throwable $e) {
                if (is_resource($stream)) {
                    fclose($stream);
                }
                DB::rollBack();
                $this->error("Error en {$path}: " . $e->getMessage());
            }
        }

        return self::SUCCESS;
    }
}
