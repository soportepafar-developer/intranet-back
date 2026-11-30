<?php

namespace App\Controller;

use App\Dto\SolicitudFilterInput;
use App\Dto\SolicitudResponderInput;
use App\Dto\SolicitudUpdateInput;
use App\Entity\Solicitud;
use App\Entity\SolicitudEvento;
use App\Entity\User;
use App\Repository\SolicitudRepository;
use App\Repository\UserRepository;
use App\Security\Voter\SolicitudVoter;
use App\Service\AuditLogger;
use App\Service\CorreosApiException;
use App\Service\CorreosApiService;
use App\Service\SolicitudSyncService;
use Doctrine\ORM\EntityManagerInterface;
use OpenApi\Annotations as OA;
use Psr\Log\LoggerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Annotation\Route;
use Symfony\Component\Validator\Validator\ValidatorInterface;

/**
 * Controller for managing incoming contact/service requests synchronized from Correos API.
 *
 * @Route("/api/solicitudes", name="api_solicitudes_")
 */
class SolicitudController extends AbstractController
{
    /**
     * @Route("", name="list", methods={"GET"})
     * @OA\Get(
     *     path="/api/solicitudes",
     *     summary="Lists contact/service requests with incremental sync, filters, pagination, and KPIs",
     *     tags={"Solicitudes"},
     *     @OA\Parameter(name="sitio", in="query", description="Filter by origin site (jpl, 3d3)", @OA\Schema(type="string")),
     *     @OA\Parameter(name="tipo", in="query", description="Filter by type (servicio, empleo, pedido, trabajo)", @OA\Schema(type="string")),
     *     @OA\Parameter(name="categoria", in="query", description="Filter by category (CLIENTE, FORMACION, CV)", @OA\Schema(type="string")),
     *     @OA\Parameter(name="estado", in="query", description="Filter by status (Nuevo, En revisión, Respondido, Cerrado)", @OA\Schema(type="string")),
     *     @OA\Parameter(name="clasificacion", in="query", description="Filter by classification (Lead, Cliente Existente, Postulante)", @OA\Schema(type="string")),
     *     @OA\Parameter(name="responsableId", in="query", description="Filter by assigned user ID (0 for unassigned)", @OA\Schema(type="integer")),
     *     @OA\Parameter(name="q", in="query", description="Search text in name, email, phone, subject, or message", @OA\Schema(type="string")),
     *     @OA\Parameter(name="desde", in="query", description="Start date YYYY-MM-DD (UTC)", @OA\Schema(type="string", format="date")),
     *     @OA\Parameter(name="hasta", in="query", description="End date YYYY-MM-DD (UTC)", @OA\Schema(type="string", format="date")),
     *     @OA\Parameter(name="page", in="query", description="Page number", @OA\Schema(type="integer", default=1)),
     *     @OA\Parameter(name="perPage", in="query", description="Items per page (1-100)", @OA\Schema(type="integer", default=25)),
     *     @OA\Parameter(name="sort", in="query", description="Sort field (creadoEn, id, correoId, estado, categoria, limiteDias)", @OA\Schema(type="string", default="creadoEn")),
     *     @OA\Parameter(name="order", in="query", description="Sort order (ASC, DESC)", @OA\Schema(type="string", default="DESC")),
     *     @OA\Parameter(name="sync", in="query", description="Force incremental sync bypassing cooldown", @OA\Schema(type="boolean", default=false)),
     *     @OA\Response(response=200, description="Paginated list of requests with meta and KPIs")
     * )
     */
    public function list(
        Request $request,
        SolicitudRepository $repository,
        SolicitudSyncService $syncService,
        LoggerInterface $logger
    ): JsonResponse {
        $this->denyAccessUnlessGranted(SolicitudVoter::VIEW);

        $filter = SolicitudFilterInput::fromRequest($request);

        try {
            $syncService->syncIncremental($filter->sync);
        } catch (\Throwable $e) {
            $logger->warning('Incremental sync failed on solicitudes list; serving local data.', [
                'error' => $e->getMessage(),
            ]);
        }

        $result = $repository->searchAndPaginate($filter->toArray());

        return $this->json($result, 200);
    }

    /**
     * @Route("/adjuntos/{adjuntoId}", name="download_adjunto", methods={"GET"}, requirements={"adjuntoId"="\d+"})
     * @OA\Get(
     *     path="/api/solicitudes/adjuntos/{adjuntoId}",
     *     summary="Downloads an attachment file through the backend proxy",
     *     tags={"Solicitudes"},
     *     @OA\Parameter(name="adjuntoId", in="path", required=true, description="Attachment ID from Correos API", @OA\Schema(type="integer")),
     *     @OA\Response(response=200, description="Binary attachment stream"),
     *     @OA\Response(response=404, description="Attachment not found"),
     *     @OA\Response(response=502, description="External API authentication error"),
     *     @OA\Response(response=503, description="External API unavailable")
     * )
     */
    public function downloadAttachment(
        int $adjuntoId,
        CorreosApiService $correosApi,
        AuditLogger $auditLogger
    ): Response {
        $this->denyAccessUnlessGranted(SolicitudVoter::DOWNLOAD_ADJUNTO);

        try {
            $file = $correosApi->downloadAttachment($adjuntoId);
        } catch (CorreosApiException $e) {
            $status = $e->getHttpStatus();
            if ($status === 404) {
                return $this->json(['error' => 'Adjunto no encontrado'], 404);
            }
            if ($status === 401) {
                return $this->json(['error' => 'Error de autenticación con el servicio de correos'], 502);
            }

            return $this->json(['error' => 'No se pudo descargar el adjunto en este momento'], 503);
        }

        $rawName = $file['filename'] ?: ('adjunto_' . $adjuntoId);
        $sanitized = basename($rawName);
        $sanitized = preg_replace('/[\r\n"\\\\\x00-\x1F\x7F]/', '', $sanitized);
        $sanitized = trim((string) $sanitized);
        if ($sanitized === '' || $sanitized === '.' || $sanitized === '..') {
            $sanitized = 'adjunto_' . $adjuntoId;
        }

        $auditLogger->log(
            'SOLICITUD_ADJUNTO_DOWNLOAD',
            Solicitud::class,
            (string) $adjuntoId,
            [
                'adjuntoId'   => $adjuntoId,
                'filename'    => $sanitized,
                'contentType' => $file['contentType'],
            ]
        );

        $response = new Response($file['content'], 200);
        $response->headers->set('Content-Type', $file['contentType']);
        $response->headers->set('Content-Disposition', 'attachment; filename="' . $sanitized . '"');
        $response->headers->set('Content-Length', (string) ($file['contentLength'] ?? strlen($file['content'])));
        $response->headers->set('X-Content-Type-Options', 'nosniff');
        $response->headers->set('Cache-Control', 'private, no-store');

        return $response;
    }

    /**
     * @Route("/{id}", name="show", methods={"GET"}, requirements={"id"="\d+"})
     * @OA\Get(
     *     path="/api/solicitudes/{id}",
     *     summary="Retrieves complete details of a single request including attachments and interaction history",
     *     tags={"Solicitudes"},
     *     @OA\Parameter(name="id", in="path", required=true, description="Internal Solicitud ID", @OA\Schema(type="integer")),
     *     @OA\Response(response=200, description="Request details"),
     *     @OA\Response(response=404, description="Request not found")
     * )
     */
    public function show(
        int $id,
        SolicitudRepository $repository,
        SolicitudSyncService $syncService,
        LoggerInterface $logger
    ): JsonResponse {
        $this->denyAccessUnlessGranted(SolicitudVoter::VIEW);

        $solicitud = $repository->find($id);
        if (!$solicitud) {
            return $this->json(['error' => 'Solicitud no encontrada'], 404);
        }

        try {
            $syncService->hydrateDetail($solicitud);
        } catch (\Throwable $e) {
            $logger->warning('Detail hydration failed; serving stored solicitud data.', [
                'solicitud_id' => $id,
                'error'        => $e->getMessage(),
            ]);
        }

        return $this->json($solicitud->toArray(true), 200);
    }

    /**
     * @Route("/{id}", name="update", methods={"PATCH"}, requirements={"id"="\d+"})
     * @OA\Patch(
     *     path="/api/solicitudes/{id}",
     *     summary="Updates management fields of a request (status, category, classification, assignee, notification)",
     *     tags={"Solicitudes"},
     *     @OA\Parameter(name="id", in="path", required=true, description="Internal Solicitud ID", @OA\Schema(type="integer")),
     *     @OA\RequestBody(
     *         required=true,
     *         @OA\JsonContent(
     *             type="object",
     *             @OA\Property(property="estado", type="string", example="En revisión"),
     *             @OA\Property(property="categoria", type="string", example="FORMACION"),
     *             @OA\Property(property="clasificacion", type="string", example="Cliente Existente"),
     *             @OA\Property(property="responsableId", type="integer", nullable=true, example=2),
     *             @OA\Property(property="intranetNotificada", type="boolean", example=true)
     *         )
     *     ),
     *     @OA\Response(response=200, description="Updated request with history"),
     *     @OA\Response(response=400, description="Invalid payload or validation error"),
     *     @OA\Response(response=404, description="Request or assignee user not found")
     * )
     */
    public function update(
        int $id,
        Request $request,
        SolicitudRepository $repository,
        UserRepository $userRepository,
        EntityManagerInterface $em,
        ValidatorInterface $validator
    ): JsonResponse {
        $solicitud = $repository->find($id);
        if (!$solicitud) {
            return $this->json(['error' => 'Solicitud no encontrada'], 404);
        }

        $this->denyAccessUnlessGranted(SolicitudVoter::MANAGE, $solicitud);

        $content = $request->getContent();
        $data = json_decode($content, true);
        if ($content && $data === null) {
            return $this->json(['error' => 'Formato JSON inválido'], 400);
        }
        $data = is_array($data) ? $data : [];

        $dto = SolicitudUpdateInput::fromArray($data);
        if (empty($dto->getProvidedFields())) {
            return $this->json(['error' => 'No se proporcionaron campos válidos para actualizar.'], 400);
        }

        $changeNotes = [];

        if ($dto->hasField('estado')) {
            if (!in_array($dto->estado, Solicitud::ESTADOS_VALIDOS, true)) {
                return $this->json(['error' => 'Estado inválido. Valores permitidos: ' . implode(', ', Solicitud::ESTADOS_VALIDOS)], 400);
            }

            $oldEstado = $solicitud->getEstado();
            if ($dto->estado !== $oldEstado) {
                $changeNotes[] = sprintf('Estado: %s → %s', $oldEstado, $dto->estado);
            }
            $solicitud->setEstado((string) $dto->estado);

            if (in_array($dto->estado, [Solicitud::ESTADO_RESPONDIDO, Solicitud::ESTADO_CERRADO], true)) {
                if ($solicitud->getAtendidoEn() === null) {
                    $solicitud->setAtendidoEn(new \DateTime('now', new \DateTimeZone('UTC')));
                }
            } else {
                $solicitud->setAtendidoEn(null);
            }
        }

        if ($dto->hasField('categoria')) {
            if (!in_array($dto->categoria, Solicitud::CATEGORIAS_VALIDAS, true)) {
                return $this->json(['error' => 'Categoría inválida. Valores permitidos: ' . implode(', ', Solicitud::CATEGORIAS_VALIDAS)], 400);
            }

            $oldCategoria = $solicitud->getCategoria();
            if ($dto->categoria !== $oldCategoria) {
                $changeNotes[] = sprintf('Categoría: %s → %s', $oldCategoria, $dto->categoria);
            }
            $solicitud->setCategoria((string) $dto->categoria);
            $solicitud->setLimiteDias($dto->categoria === Solicitud::CATEGORIA_CV ? 3 : 2);
        }

        if ($dto->hasField('clasificacion')) {
            if (!in_array($dto->clasificacion, Solicitud::CLASIFICACIONES_VALIDAS, true)) {
                return $this->json(['error' => 'Clasificación inválida. Valores permitidos: ' . implode(', ', Solicitud::CLASIFICACIONES_VALIDAS)], 400);
            }

            $oldClasificacion = $solicitud->getClasificacion();
            if ($dto->clasificacion !== $oldClasificacion) {
                $changeNotes[] = sprintf('Clasificación: %s → %s', $oldClasificacion, $dto->clasificacion);
            }
            $solicitud->setClasificacion((string) $dto->clasificacion);
        }

        if ($dto->hasField('responsableId')) {
            $oldResponsable = $solicitud->getResponsable();

            if ($dto->responsableId === null) {
                if ($oldResponsable !== null) {
                    $changeNotes[] = sprintf('Responsable: %s → Sin asignar', $oldResponsable->getDisplayName());
                }
                $solicitud->setResponsable(null);
            } else {
                if ($dto->responsableId <= 0) {
                    return $this->json(['error' => 'ID de responsable inválido'], 400);
                }

                $responsable = $userRepository->find($dto->responsableId);
                if (!$responsable || !$responsable->isActive()) {
                    return $this->json(['error' => 'Usuario responsable no encontrado o inactivo'], 404);
                }

                if ($oldResponsable === null || $oldResponsable->getId() !== $responsable->getId()) {
                    $oldName = $oldResponsable !== null ? $oldResponsable->getDisplayName() : 'Sin asignar';
                    $changeNotes[] = sprintf('Responsable: %s → %s', $oldName, $responsable->getDisplayName());
                }
                $solicitud->setResponsable($responsable);
            }
        }

        if ($dto->hasField('intranetNotificada')) {
            $solicitud->setIntranetNotificada((bool) $dto->intranetNotificada);
        }

        $errors = $validator->validate($solicitud);
        if (count($errors) > 0) {
            $errorMessages = [];
            foreach ($errors as $error) {
                $errorMessages[] = $error->getMessage();
            }
            return $this->json(['error' => implode(' ', $errorMessages)], 400);
        }

        if (!empty($changeNotes)) {
            $user = $this->getUser();
            $evento = new SolicitudEvento();
            $evento->setTipo(SolicitudEvento::TIPO_CAMBIO_ESTADO);
            $evento->setDetalle(implode(' | ', $changeNotes));
            $evento->setUsuario($user instanceof User ? $user : null);
            $solicitud->addEvento($evento);
            $em->persist($evento);
        }

        $em->flush();

        return $this->json($solicitud->toArray(true), 200);
    }

    /**
     * @Route("/{id}/responder", name="responder", methods={"POST"}, requirements={"id"="\d+"})
     * @OA\Post(
     *     path="/api/solicitudes/{id}/responder",
     *     summary="Logs a manual response or internal note in the request history",
     *     tags={"Solicitudes"},
     *     @OA\Parameter(name="id", in="path", required=true, description="Internal Solicitud ID", @OA\Schema(type="integer")),
     *     @OA\RequestBody(
     *         required=true,
     *         @OA\JsonContent(
     *             type="object",
     *             required={"detalle"},
     *             @OA\Property(property="detalle", type="string", example="Se envió cotización formal al correo del cliente."),
     *             @OA\Property(property="tipo", type="string", enum={"respuesta", "nota"}, example="respuesta")
     *         )
     *     ),
     *     @OA\Response(response=201, description="Event recorded and updated request returned"),
     *     @OA\Response(response=400, description="Validation error"),
     *     @OA\Response(response=404, description="Request not found")
     * )
     */
    public function responder(
        int $id,
        Request $request,
        SolicitudRepository $repository,
        EntityManagerInterface $em,
        ValidatorInterface $validator
    ): JsonResponse {
        $solicitud = $repository->find($id);
        if (!$solicitud) {
            return $this->json(['error' => 'Solicitud no encontrada'], 404);
        }

        $this->denyAccessUnlessGranted(SolicitudVoter::RESPOND, $solicitud);

        $content = $request->getContent();
        $data = json_decode($content, true);
        if ($content && $data === null) {
            return $this->json(['error' => 'Formato JSON inválido'], 400);
        }
        $data = is_array($data) ? $data : [];

        $dto = SolicitudResponderInput::fromArray($data);
        $errors = $validator->validate($dto);
        if (count($errors) > 0) {
            $errorMessages = [];
            foreach ($errors as $error) {
                $errorMessages[] = $error->getMessage();
            }
            return $this->json(['error' => implode(' ', $errorMessages)], 400);
        }

        $user = $this->getUser();
        $evento = new SolicitudEvento();
        $evento->setTipo($dto->tipo);
        $evento->setDetalle($dto->detalle);
        $evento->setUsuario($user instanceof User ? $user : null);

        $solicitud->addEvento($evento);

        if ($dto->tipo === SolicitudEvento::TIPO_RESPUESTA) {
            $solicitud->setEstado(Solicitud::ESTADO_RESPONDIDO);
            if ($solicitud->getAtendidoEn() === null) {
                $solicitud->setAtendidoEn(new \DateTime('now', new \DateTimeZone('UTC')));
            }
        }

        $em->persist($evento);
        $em->flush();

        return $this->json($solicitud->toArray(true), 201);
    }
}
