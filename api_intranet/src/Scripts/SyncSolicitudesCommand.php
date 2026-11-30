<?php

namespace App\Scripts;

use App\Service\SolicitudSyncService;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * Synchronizes new contact/service requests incrementally from the external Correos API.
 *
 * Usage:
 *   php bin/console app:sync-solicitudes
 */
class SyncSolicitudesCommand extends Command
{
    protected static $defaultName = 'app:sync-solicitudes';
    protected static $defaultDescription = 'Sincroniza incrementalmente nuevas solicitudes desde la API de Correos.';

    private SolicitudSyncService $syncService;

    public function __construct(SolicitudSyncService $syncService)
    {
        parent::__construct();
        $this->syncService = $syncService;
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $io->title('Sincronización de Solicitudes (API de Correos)');

        $result = $this->syncService->syncIncremental(true);

        if ($result['error'] !== null) {
            $io->error(sprintf(
                'La sincronización terminó con errores (sincronizadas: %d): %s',
                $result['synced'],
                $result['error']
            ));
            return Command::FAILURE;
        }

        $io->success(sprintf('Sincronización completada. Nuevas solicitudes guardadas: %d', $result['synced']));

        return Command::SUCCESS;
    }
}
