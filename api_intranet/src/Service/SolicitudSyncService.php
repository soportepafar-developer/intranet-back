<?php

namespace App\Service;

use App\Entity\Solicitud;
use App\Repository\SolicitudRepository;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Cache\CacheItemPoolInterface;
use Psr\Log\LoggerInterface;

/**
 * Handles incremental synchronization and on-demand detail hydration from CorreosApiService.
 */
class SolicitudSyncService
{
    private const SYNC_COOLDOWN_SECONDS = 60;
    private const SYNC_CACHE_KEY = 'solicitudes_last_sync_ts';
    private const MAX_PAGES_PER_SYNC = 50;
    private const PER_PAGE = 100;

    private CorreosApiService $correosApi;
    private SolicitudRepository $solicitudRepository;
    private EntityManagerInterface $em;
    private AuditLogger $auditLogger;
    private CacheItemPoolInterface $cache;
    private LoggerInterface $logger;

    public function __construct(
        CorreosApiService $correosApi,
        SolicitudRepository $solicitudRepository,
        EntityManagerInterface $em,
        AuditLogger $auditLogger,
        CacheItemPoolInterface $cache,
        LoggerInterface $logger
    ) {
        $this->correosApi = $correosApi;
        $this->solicitudRepository = $solicitudRepository;
        $this->em = $em;
        $this->auditLogger = $auditLogger;
        $this->cache = $cache;
        $this->logger = $logger;
    }

    /**
     * Maps initial category, classification, and SLA day limit based on sitio, tipo, and text.
     *
     * @return array{categoria: string, clasificacion: string, limiteDias: int}
     */
    public function determineInitialMapping(string $sitio, string $tipo, ?string $asunto, ?string $texto): array
    {
        if (in_array($tipo, [Solicitud::TIPO_EMPLEO, Solicitud::TIPO_TRABAJO], true)) {
            return [
                'categoria'     => Solicitud::CATEGORIA_CV,
                'clasificacion' => Solicitud::CLASIFICACION_POSTULANTE,
                'limiteDias'    => 3,
            ];
        }

        if ($sitio === Solicitud::SITIO_3D3 && $tipo === Solicitud::TIPO_PEDIDO) {
            return [
                'categoria'     => Solicitud::CATEGORIA_CLIENTE,
                'clasificacion' => Solicitud::CLASIFICACION_LEAD,
                'limiteDias'    => 2,
            ];
        }

        if ($sitio === Solicitud::SITIO_JPL && $tipo === Solicitud::TIPO_SERVICIO) {
            $isFormacion = $this->matchesFormacionKeywords(trim(($asunto ?? '') . ' ' . ($texto ?? '')));
            return [
                'categoria'     => $isFormacion ? Solicitud::CATEGORIA_FORMACION : Solicitud::CATEGORIA_CLIENTE,
                'clasificacion' => Solicitud::CLASIFICACION_LEAD,
                'limiteDias'    => 2,
            ];
        }

        return [
            'categoria'     => Solicitud::CATEGORIA_CLIENTE,
            'clasificacion' => Solicitud::CLASIFICACION_LEAD,
            'limiteDias'    => 2,
        ];
    }

    /**
     * Incrementally fetches new messages from Correos API using desde_id.
     *
     * @return array{synced: int, skipped: bool, error: ?string}
     */
    public function syncIncremental(bool $force = false): array
    {
        if (!$force) {
            $cacheItem = $this->cache->getItem(self::SYNC_CACHE_KEY);
            if ($cacheItem->isHit()) {
                $lastTs = (int) $cacheItem->get();
                if ((time() - $lastTs) < self::SYNC_COOLDOWN_SECONDS) {
                    return [
                        'synced'  => 0,
                        'skipped' => true,
                        'error'   => null,
                    ];
                }
            }
        }

        $lastCorreoId = $this->solicitudRepository->findMaxCorreoId();
        $page = 1;
        $totalPages = 1;
        $syncedCount = 0;
        $sampleData = [];
        $seenInBatch = [];

        $this->auditLogger->mute();
        try {
            do {
                $filters = [
                    'page'     => $page,
                    'per_page' => self::PER_PAGE,
                ];
                if ($lastCorreoId > 0) {
                    $filters['desde_id'] = $lastCorreoId;
                }

                $response = $this->correosApi->listMessages($filters);
                $items = $response['data'];
                $meta = $response['meta'];

                if (isset($meta['pages'])) {
                    $totalPages = max(1, (int) $meta['pages']);
                }

                if (empty($items)) {
                    break;
                }

                $pageCorreoIds = [];
                foreach ($items as $item) {
                    if (isset($item['id'])) {
                        $pageCorreoIds[] = (int) $item['id'];
                    }
                }

                $existingMap = $this->solicitudRepository->findExistingCorreoIds($pageCorreoIds);

                foreach ($items as $item) {
                    if (!is_array($item) || empty($item['id'])) {
                        continue;
                    }

                    $correoId = (int) $item['id'];
                    if (isset($existingMap[$correoId]) || isset($seenInBatch[$correoId])) {
                        continue;
                    }

                    $solicitud = $this->buildSolicitudFromListItem($item);
                    $this->em->persist($solicitud);

                    $seenInBatch[$correoId] = true;
                    $syncedCount++;

                    if (count($sampleData) < 5) {
                        $sampleData[] = [
                            'correoId'  => $correoId,
                            'sitio'     => $solicitud->getSitio(),
                            'tipo'      => $solicitud->getTipo(),
                            'categoria' => $solicitud->getCategoria(),
                        ];
                    }
                }

                $this->em->flush();
                $page++;
            } while ($page <= $totalPages && $page <= self::MAX_PAGES_PER_SYNC);

            $cacheItem = $this->cache->getItem(self::SYNC_CACHE_KEY);
            $cacheItem->set(time());
            $cacheItem->expiresAfter(self::SYNC_COOLDOWN_SECONDS * 2);
            $this->cache->save($cacheItem);
        } catch (\Throwable $e) {
            $this->logger->error('Error during incremental solicitud sync.', [
                'message' => $e->getMessage(),
            ]);

            return [
                'synced'  => $syncedCount,
                'skipped' => false,
                'error'   => $e->getMessage(),
            ];
        } finally {
            $this->auditLogger->unmute();
        }

        if ($syncedCount > 0) {
            $this->auditLogger->logBulk(Solicitud::class, $syncedCount, $sampleData, 'BULK_SYNC');
        }

        return [
            'synced'  => $syncedCount,
            'skipped' => false,
            'error'   => null,
        ];
    }

    /**
     * Fetches and persists full message details (mensaje, datosExtra, errorEnvio, adjuntos) on first open.
     */
    public function hydrateDetail(Solicitud $solicitud): Solicitud
    {
        if ($solicitud->getDetalleCargado()) {
            return $solicitud;
        }

        $detail = $this->correosApi->getMessage((int) $solicitud->getCorreoId());

        $mensaje = isset($detail['mensaje']) ? (string) $detail['mensaje'] : null;
        $solicitud->setMensaje($mensaje);

        if (isset($detail['datos_extra']) && is_array($detail['datos_extra'])) {
            $solicitud->setDatosExtra($detail['datos_extra']);
        } else {
            $solicitud->setDatosExtra(null);
        }

        if (array_key_exists('correo_enviado', $detail)) {
            $solicitud->setCorreoEnviado((bool) $detail['correo_enviado']);
        }

        if (array_key_exists('error_envio', $detail)) {
            $solicitud->setErrorEnvio($detail['error_envio'] !== null ? (string) $detail['error_envio'] : null);
        }

        $normalizedAdjuntos = [];
        if (isset($detail['adjuntos']) && is_array($detail['adjuntos'])) {
            foreach ($detail['adjuntos'] as $adj) {
                if (!is_array($adj) || !isset($adj['id'])) {
                    continue;
                }
                $normalizedAdjuntos[] = [
                    'id'             => (int) $adj['id'],
                    'campo'          => isset($adj['campo']) ? (string) $adj['campo'] : null,
                    'nombreOriginal' => isset($adj['nombre_original']) ? (string) $adj['nombre_original'] : 'adjunto',
                    'mime'           => isset($adj['mime']) ? (string) $adj['mime'] : 'application/octet-stream',
                    'tamano'         => isset($adj['tamano']) ? (int) $adj['tamano'] : 0,
                ];
            }
        }

        $solicitud->setAdjuntos($normalizedAdjuntos);
        $solicitud->setNAdjuntos(count($normalizedAdjuntos));
        $solicitud->setDetalleCargado(true);

        // Re-evaluate jpl+servicio keywords on full message if still untouched
        if (
            $solicitud->getEstado() === Solicitud::ESTADO_NUEVO &&
            $solicitud->getEventos()->isEmpty() &&
            $solicitud->getSitio() === Solicitud::SITIO_JPL &&
            $solicitud->getTipo() === Solicitud::TIPO_SERVICIO &&
            $solicitud->getCategoria() === Solicitud::CATEGORIA_CLIENTE &&
            $mensaje !== null
        ) {
            $mapping = $this->determineInitialMapping(
                (string) $solicitud->getSitio(),
                (string) $solicitud->getTipo(),
                $solicitud->getAsunto(),
                $mensaje
            );
            $solicitud->setCategoria($mapping['categoria']);
        }

        $this->auditLogger->mute();
        try {
            $this->em->flush();
        } finally {
            $this->auditLogger->unmute();
        }

        return $solicitud;
    }

    private function buildSolicitudFromListItem(array $item): Solicitud
    {
        $sitio = isset($item['sitio']) && in_array($item['sitio'], Solicitud::SITIOS_VALIDOS, true)
            ? $item['sitio']
            : Solicitud::SITIO_JPL;

        $tipo = isset($item['tipo']) && in_array($item['tipo'], Solicitud::TIPOS_VALIDOS, true)
            ? $item['tipo']
            : Solicitud::TIPO_SERVICIO;

        $asunto = isset($item['asunto']) && $item['asunto'] !== '' ? (string) $item['asunto'] : null;
        $extracto = isset($item['extracto']) ? (string) $item['extracto'] : null;

        $mapping = $this->determineInitialMapping($sitio, $tipo, $asunto, $extracto);

        $solicitud = new Solicitud();
        $solicitud->setCorreoId((int) $item['id']);
        $solicitud->setSitio($sitio);
        $solicitud->setTipo($tipo);
        $solicitud->setAsunto($asunto);
        $solicitud->setNombre(isset($item['nombre']) && $item['nombre'] !== '' ? (string) $item['nombre'] : 'Sin nombre');
        $solicitud->setCorreo(isset($item['correo']) ? (string) $item['correo'] : '');
        $solicitud->setTelefono(isset($item['telefono']) && $item['telefono'] !== '' ? (string) $item['telefono'] : null);
        $solicitud->setExtracto($extracto);
        $solicitud->setCorreoEnviado(isset($item['correo_enviado']) ? (bool) $item['correo_enviado'] : true);
        $solicitud->setNAdjuntos(isset($item['n_adjuntos']) ? (int) $item['n_adjuntos'] : 0);

        if (!empty($item['creado_en'])) {
            try {
                $solicitud->setCreadoEn(new \DateTimeImmutable((string) $item['creado_en']));
            } catch (\Exception $e) {
                $solicitud->setCreadoEn(new \DateTimeImmutable('now', new \DateTimeZone('UTC')));
            }
        }

        $solicitud->setEstado(Solicitud::ESTADO_NUEVO);
        $solicitud->setCategoria($mapping['categoria']);
        $solicitud->setClasificacion($mapping['clasificacion']);
        $solicitud->setLimiteDias($mapping['limiteDias']);
        $solicitud->setIntranetNotificada(false);
        $solicitud->setDetalleCargado(false);

        return $solicitud;
    }

    private function matchesFormacionKeywords(string $text): bool
    {
        if ($text === '') {
            return false;
        }

        $normalized = mb_strtolower($text, 'UTF-8');
        $normalized = strtr($normalized, [
            'á' => 'a',
            'é' => 'e',
            'í' => 'i',
            'ó' => 'o',
            'ú' => 'u',
            'ü' => 'u',
            'ñ' => 'n',
        ]);

        return preg_match(
            '/\b(curso|cursos|taller|talleres|formacion|capacitacion|capacitaciones|diplomado|diplomados|seminario|seminarios|charla|charlas|entrenamiento|entrenamientos|facilitador|facilitadora|coaching|certificacion|certificaciones)\b/u',
            $normalized
        ) === 1;
    }
}
