<?php

namespace App\Entity;

use App\Repository\SolicitudRepository;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Validator\Constraints\UniqueEntity;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * @ORM\Entity(repositoryClass=SolicitudRepository::class)
 * @ORM\Table(
 *     name="solicitudes",
 *     uniqueConstraints={
 *         @ORM\UniqueConstraint(name="uniq_solicitudes_correo_id", columns={"correo_id"})
 *     },
 *     indexes={
 *         @ORM\Index(name="idx_solicitudes_estado", columns={"estado"}),
 *         @ORM\Index(name="idx_solicitudes_categoria", columns={"categoria"}),
 *         @ORM\Index(name="idx_solicitudes_sitio", columns={"sitio"}),
 *         @ORM\Index(name="idx_solicitudes_creado_en", columns={"creado_en"}),
 *         @ORM\Index(name="idx_solicitudes_responsable", columns={"responsable_id"})
 *     }
 * )
 * @ORM\HasLifecycleCallbacks
 * @UniqueEntity(fields={"correoId"}, message="Ya existe una solicitud registrada para este correoId.")
 */
class Solicitud
{
    public const ESTADO_NUEVO = 'Nuevo';
    public const ESTADO_EN_REVISION = 'En revisión';
    public const ESTADO_RESPONDIDO = 'Respondido';
    public const ESTADO_CERRADO = 'Cerrado';

    public const ESTADOS_VALIDOS = [
        self::ESTADO_NUEVO,
        self::ESTADO_EN_REVISION,
        self::ESTADO_RESPONDIDO,
        self::ESTADO_CERRADO,
    ];

    public const CATEGORIA_CLIENTE = 'CLIENTE';
    public const CATEGORIA_FORMACION = 'FORMACION';
    public const CATEGORIA_CV = 'CV';

    public const CATEGORIAS_VALIDAS = [
        self::CATEGORIA_CLIENTE,
        self::CATEGORIA_FORMACION,
        self::CATEGORIA_CV,
    ];

    public const CLASIFICACION_LEAD = 'Lead';
    public const CLASIFICACION_CLIENTE_EXISTENTE = 'Cliente Existente';
    public const CLASIFICACION_POSTULANTE = 'Postulante';

    public const CLASIFICACIONES_VALIDAS = [
        self::CLASIFICACION_LEAD,
        self::CLASIFICACION_CLIENTE_EXISTENTE,
        self::CLASIFICACION_POSTULANTE,
    ];

    public const SITIO_JPL = 'jpl';
    public const SITIO_3D3 = '3d3';

    public const SITIOS_VALIDOS = [
        self::SITIO_JPL,
        self::SITIO_3D3,
    ];

    public const TIPO_SERVICIO = 'servicio';
    public const TIPO_EMPLEO = 'empleo';
    public const TIPO_PEDIDO = 'pedido';
    public const TIPO_TRABAJO = 'trabajo';

    public const TIPOS_VALIDOS = [
        self::TIPO_SERVICIO,
        self::TIPO_EMPLEO,
        self::TIPO_PEDIDO,
        self::TIPO_TRABAJO,
    ];

    /**
     * @ORM\Id
     * @ORM\GeneratedValue
     * @ORM\Column(type="integer")
     */
    private $id;

    /**
     * @ORM\Column(name="correo_id", type="integer", unique=true)
     * @Assert\NotNull(message="El correoId es obligatorio")
     */
    private $correoId;

    /**
     * @ORM\Column(type="string", length=20)
     * @Assert\Choice(choices=Solicitud::SITIOS_VALIDOS, message="Sitio inválido")
     */
    private $sitio;

    /**
     * @ORM\Column(type="string", length=30)
     * @Assert\Choice(choices=Solicitud::TIPOS_VALIDOS, message="Tipo inválido")
     */
    private $tipo;

    /**
     * @ORM\Column(type="string", length=255, nullable=true)
     */
    private $asunto;

    /**
     * @ORM\Column(type="string", length=255)
     * @Assert\NotBlank(message="El nombre es obligatorio")
     */
    private $nombre;

    /**
     * @ORM\Column(type="string", length=255)
     * @Assert\NotBlank(message="El correo es obligatorio")
     */
    private $correo;

    /**
     * @ORM\Column(type="string", length=100, nullable=true)
     */
    private $telefono;

    /**
     * @ORM\Column(type="text", nullable=true)
     */
    private $extracto;

    /**
     * @ORM\Column(type="text", nullable=true)
     */
    private $mensaje;

    /**
     * @ORM\Column(name="datos_extra", type="json", nullable=true)
     */
    private $datosExtra;

    /**
     * @ORM\Column(name="correo_enviado", type="boolean", options={"default": true})
     */
    private $correoEnviado = true;

    /**
     * @ORM\Column(name="error_envio", type="text", nullable=true)
     */
    private $errorEnvio;

    /**
     * @ORM\Column(name="creado_en", type="datetime")
     * @Assert\NotNull(message="La fecha de creación es obligatoria")
     */
    private $creadoEn;

    /**
     * @ORM\Column(name="n_adjuntos", type="integer", options={"default": 0})
     */
    private $nAdjuntos = 0;

    /**
     * @ORM\Column(type="json", nullable=true)
     */
    private $adjuntos;

    /**
     * @ORM\Column(name="detalle_cargado", type="boolean", options={"default": false})
     */
    private $detalleCargado = false;

    /**
     * @ORM\Column(type="string", length=20, options={"default": "Nuevo"})
     * @Assert\Choice(choices=Solicitud::ESTADOS_VALIDOS, message="Estado inválido")
     */
    private $estado = self::ESTADO_NUEVO;

    /**
     * @ORM\Column(type="string", length=20, options={"default": "CLIENTE"})
     * @Assert\Choice(choices=Solicitud::CATEGORIAS_VALIDAS, message="Categoría inválida")
     */
    private $categoria = self::CATEGORIA_CLIENTE;

    /**
     * @ORM\Column(type="string", length=30, options={"default": "Lead"})
     * @Assert\Choice(choices=Solicitud::CLASIFICACIONES_VALIDAS, message="Clasificación inválida")
     */
    private $clasificacion = self::CLASIFICACION_LEAD;

    /**
     * @ORM\ManyToOne(targetEntity=User::class)
     * @ORM\JoinColumn(name="responsable_id", referencedColumnName="id", nullable=true, onDelete="SET NULL")
     */
    private $responsable;

    /**
     * @ORM\Column(name="limite_dias", type="smallint", options={"default": 2})
     * @Assert\Choice(choices={2, 3}, message="El límite de días debe ser 2 o 3")
     */
    private $limiteDias = 2;

    /**
     * @ORM\Column(name="atendido_en", type="datetime", nullable=true)
     */
    private $atendidoEn;

    /**
     * @ORM\Column(name="intranet_notificada", type="boolean", options={"default": false})
     */
    private $intranetNotificada = false;

    /**
     * @ORM\Column(name="updated_at", type="datetime", nullable=true)
     */
    private $updatedAt;

    /**
     * @ORM\OneToMany(targetEntity=SolicitudEvento::class, mappedBy="solicitud", cascade={"persist", "remove"}, orphanRemoval=true)
     * @ORM\OrderBy({"creadoEn" = "ASC", "id" = "ASC"})
     */
    private $eventos;

    public function __construct()
    {
        $this->creadoEn = new \DateTime('now', new \DateTimeZone('UTC'));
        $this->eventos = new ArrayCollection();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getCorreoId(): ?int
    {
        return $this->correoId;
    }

    public function setCorreoId(int $correoId): self
    {
        $this->correoId = $correoId;
        return $this;
    }

    public function getSitio(): ?string
    {
        return $this->sitio;
    }

    public function setSitio(string $sitio): self
    {
        $this->sitio = $sitio;
        return $this;
    }

    public function getTipo(): ?string
    {
        return $this->tipo;
    }

    public function setTipo(string $tipo): self
    {
        $this->tipo = $tipo;
        return $this;
    }

    public function getAsunto(): ?string
    {
        return $this->asunto;
    }

    public function setAsunto(?string $asunto): self
    {
        $this->asunto = $asunto;
        return $this;
    }

    public function getNombre(): ?string
    {
        return $this->nombre;
    }

    public function setNombre(string $nombre): self
    {
        $this->nombre = $nombre;
        return $this;
    }

    public function getCorreo(): ?string
    {
        return $this->correo;
    }

    public function setCorreo(string $correo): self
    {
        $this->correo = $correo;
        return $this;
    }

    public function getTelefono(): ?string
    {
        return $this->telefono;
    }

    public function setTelefono(?string $telefono): self
    {
        $this->telefono = $telefono;
        return $this;
    }

    public function getExtracto(): ?string
    {
        return $this->extracto;
    }

    public function setExtracto(?string $extracto): self
    {
        $this->extracto = $extracto;
        return $this;
    }

    public function getMensaje(): ?string
    {
        return $this->mensaje;
    }

    public function setMensaje(?string $mensaje): self
    {
        $this->mensaje = $mensaje;
        return $this;
    }

    public function getDatosExtra(): ?array
    {
        return $this->datosExtra;
    }

    public function setDatosExtra(?array $datosExtra): self
    {
        $this->datosExtra = $datosExtra;
        return $this;
    }

    public function getCorreoEnviado(): bool
    {
        return (bool) $this->correoEnviado;
    }

    public function setCorreoEnviado(bool $correoEnviado): self
    {
        $this->correoEnviado = $correoEnviado;
        return $this;
    }

    public function getErrorEnvio(): ?string
    {
        return $this->errorEnvio;
    }

    public function setErrorEnvio(?string $errorEnvio): self
    {
        $this->errorEnvio = $errorEnvio;
        return $this;
    }

    public function getCreadoEn(): ?\DateTimeInterface
    {
        return $this->creadoEn;
    }

    public function setCreadoEn(\DateTimeInterface $creadoEn): self
    {
        $this->creadoEn = $this->normalizeUtcDateTime($creadoEn);
        return $this;
    }

    public function getNAdjuntos(): int
    {
        return (int) $this->nAdjuntos;
    }

    public function setNAdjuntos(int $nAdjuntos): self
    {
        $this->nAdjuntos = max(0, $nAdjuntos);
        return $this;
    }

    public function getAdjuntos(): ?array
    {
        return $this->adjuntos;
    }

    public function setAdjuntos(?array $adjuntos): self
    {
        $this->adjuntos = $adjuntos;
        return $this;
    }

    public function getDetalleCargado(): bool
    {
        return (bool) $this->detalleCargado;
    }

    public function setDetalleCargado(bool $detalleCargado): self
    {
        $this->detalleCargado = $detalleCargado;
        return $this;
    }

    public function getEstado(): string
    {
        return $this->estado;
    }

    public function setEstado(string $estado): self
    {
        $this->estado = $estado;
        return $this;
    }

    public function getCategoria(): string
    {
        return $this->categoria;
    }

    public function setCategoria(string $categoria): self
    {
        $this->categoria = $categoria;
        return $this;
    }

    public function getClasificacion(): string
    {
        return $this->clasificacion;
    }

    public function setClasificacion(string $clasificacion): self
    {
        $this->clasificacion = $clasificacion;
        return $this;
    }

    public function getResponsable(): ?User
    {
        return $this->responsable;
    }

    public function setResponsable(?User $responsable): self
    {
        $this->responsable = $responsable;
        return $this;
    }

    public function getLimiteDias(): int
    {
        return (int) $this->limiteDias;
    }

    public function setLimiteDias(int $limiteDias): self
    {
        $this->limiteDias = $limiteDias;
        return $this;
    }

    public function getAtendidoEn(): ?\DateTimeInterface
    {
        return $this->atendidoEn;
    }

    public function setAtendidoEn(?\DateTimeInterface $atendidoEn): self
    {
        $this->atendidoEn = $atendidoEn !== null ? $this->normalizeUtcDateTime($atendidoEn) : null;
        return $this;
    }

    public function getIntranetNotificada(): bool
    {
        return (bool) $this->intranetNotificada;
    }

    public function setIntranetNotificada(bool $intranetNotificada): self
    {
        $this->intranetNotificada = $intranetNotificada;
        return $this;
    }

    public function getUpdatedAt(): ?\DateTimeInterface
    {
        return $this->updatedAt;
    }

    public function setUpdatedAt(?\DateTimeInterface $updatedAt): self
    {
        $this->updatedAt = $updatedAt !== null ? $this->normalizeUtcDateTime($updatedAt) : null;
        return $this;
    }

    /**
     * @return Collection|SolicitudEvento[]
     */
    public function getEventos(): Collection
    {
        return $this->eventos;
    }

    public function addEvento(SolicitudEvento $evento): self
    {
        if (!$this->eventos->contains($evento)) {
            $this->eventos[] = $evento;
            $evento->setSolicitud($this);
        }

        return $this;
    }

    public function removeEvento(SolicitudEvento $evento): self
    {
        if ($this->eventos->removeElement($evento)) {
            if ($evento->getSolicitud() === $this) {
                $evento->setSolicitud(null);
            }
        }

        return $this;
    }

    /**
     * @ORM\PreUpdate
     */
    public function updateTimestamp(): void
    {
        $this->updatedAt = new \DateTime('now', new \DateTimeZone('UTC'));
    }

    public function isAtendida(): bool
    {
        return $this->atendidoEn !== null
            || $this->estado === self::ESTADO_RESPONDIDO
            || $this->estado === self::ESTADO_CERRADO;
    }

    /**
     * Calculates remaining SLA hours relative to creadoEn + limiteDias (in UTC).
     * Returns null when the request is already attended/closed.
     */
    public function getSlaHorasRestantes(?\DateTimeInterface $now = null): ?float
    {
        if ($this->isAtendida() || $this->creadoEn === null) {
            return null;
        }

        $utc = new \DateTimeZone('UTC');
        $nowUtc = $now !== null
            ? (new \DateTimeImmutable('@' . $now->getTimestamp()))->setTimezone($utc)
            : new \DateTimeImmutable('now', $utc);

        $createdUtc = new \DateTimeImmutable($this->creadoEn->format('Y-m-d H:i:s'), $utc);
        $deadlineUtc = $createdUtc->modify('+' . (int) $this->limiteDias . ' days');

        $diffSeconds = $deadlineUtc->getTimestamp() - $nowUtc->getTimestamp();

        return round($diffSeconds / 3600, 1);
    }

    public function isSlaVencido(?\DateTimeInterface $now = null): bool
    {
        $remaining = $this->getSlaHorasRestantes($now);
        return $remaining !== null && $remaining < 0;
    }

    public function toArray(bool $includeDetail = false): array
    {
        $responsableData = null;
        if ($this->responsable instanceof User) {
            $responsableData = [
                'id'          => $this->responsable->getId(),
                'name'        => $this->responsable->getName(),
                'surname'     => $this->responsable->getSurname(),
                'email'       => $this->responsable->getEmail(),
                'displayName' => $this->responsable->getDisplayName(),
            ];
        }

        $data = [
            'id'                 => $this->id,
            'correoId'           => $this->correoId,
            'sitio'              => $this->sitio,
            'tipo'               => $this->tipo,
            'asunto'             => $this->asunto,
            'nombre'             => $this->nombre,
            'correo'             => $this->correo,
            'telefono'           => $this->telefono,
            'extracto'           => $this->extracto,
            'mensaje'            => $this->mensaje,
            'datosExtra'         => $this->datosExtra,
            'correoEnviado'      => (bool) $this->correoEnviado,
            'errorEnvio'         => $this->errorEnvio,
            'creadoEn'           => self::formatUtcIso($this->creadoEn),
            'nAdjuntos'          => (int) $this->nAdjuntos,
            'adjuntos'           => $this->adjuntos !== null ? $this->adjuntos : [],
            'estado'             => $this->estado,
            'categoria'          => $this->categoria,
            'clasificacion'      => $this->clasificacion,
            'responsable'        => $responsableData,
            'limiteDias'         => (int) $this->limiteDias,
            'slaHorasRestantes'  => $this->getSlaHorasRestantes(),
            'atendidoEn'         => self::formatUtcIso($this->atendidoEn),
            'intranetNotificada' => (bool) $this->intranetNotificada,
        ];

        if ($includeDetail) {
            $historial = [];
            foreach ($this->eventos as $evento) {
                $historial[] = $evento->toArray();
            }
            $data['historial'] = $historial;
        }

        return $data;
    }

    public static function formatUtcIso(?\DateTimeInterface $dt): ?string
    {
        if ($dt === null) {
            return null;
        }

        $utc = new \DateTimeZone('UTC');
        $utcDate = new \DateTimeImmutable($dt->format('Y-m-d H:i:s'), $utc);

        return $utcDate->format(\DateTimeInterface::ATOM);
    }

    private function normalizeUtcDateTime(\DateTimeInterface $dt): \DateTime
    {
        $utc = new \DateTimeZone('UTC');
        return (new \DateTime('@' . $dt->getTimestamp()))->setTimezone($utc);
    }
}
