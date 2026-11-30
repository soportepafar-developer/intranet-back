<?php

namespace App\Entity;

use App\Repository\SolicitudEventoRepository;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * @ORM\Entity(repositoryClass=SolicitudEventoRepository::class)
 * @ORM\Table(
 *     name="solicitud_eventos",
 *     indexes={
 *         @ORM\Index(name="idx_solicitud_eventos_solicitud", columns={"solicitud_id"}),
 *         @ORM\Index(name="idx_solicitud_eventos_usuario", columns={"usuario_id"}),
 *         @ORM\Index(name="idx_solicitud_eventos_creado_en", columns={"creado_en"})
 *     }
 * )
 */
class SolicitudEvento
{
    public const TIPO_RESPUESTA = 'respuesta';
    public const TIPO_CAMBIO_ESTADO = 'cambio_estado';
    public const TIPO_NOTA = 'nota';

    public const TIPOS_VALIDOS = [
        self::TIPO_RESPUESTA,
        self::TIPO_CAMBIO_ESTADO,
        self::TIPO_NOTA,
    ];

    /**
     * @ORM\Id
     * @ORM\GeneratedValue
     * @ORM\Column(type="integer")
     */
    private $id;

    /**
     * @ORM\ManyToOne(targetEntity=Solicitud::class, inversedBy="eventos")
     * @ORM\JoinColumn(name="solicitud_id", referencedColumnName="id", nullable=false, onDelete="CASCADE")
     */
    private $solicitud;

    /**
     * @ORM\ManyToOne(targetEntity=User::class)
     * @ORM\JoinColumn(name="usuario_id", referencedColumnName="id", nullable=true, onDelete="SET NULL")
     */
    private $usuario;

    /**
     * @ORM\Column(type="string", length=20)
     * @Assert\Choice(choices=SolicitudEvento::TIPOS_VALIDOS, message="Tipo de evento inválido")
     */
    private $tipo;

    /**
     * @ORM\Column(type="text")
     * @Assert\NotBlank(message="El detalle del evento es obligatorio")
     */
    private $detalle;

    /**
     * @ORM\Column(name="creado_en", type="datetime")
     */
    private $creadoEn;

    public function __construct()
    {
        $this->creadoEn = new \DateTime('now', new \DateTimeZone('UTC'));
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getSolicitud(): ?Solicitud
    {
        return $this->solicitud;
    }

    public function setSolicitud(?Solicitud $solicitud): self
    {
        $this->solicitud = $solicitud;
        return $this;
    }

    public function getUsuario(): ?User
    {
        return $this->usuario;
    }

    public function setUsuario(?User $usuario): self
    {
        $this->usuario = $usuario;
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

    public function getDetalle(): ?string
    {
        return $this->detalle;
    }

    public function setDetalle(string $detalle): self
    {
        $this->detalle = $detalle;
        return $this;
    }

    public function getCreadoEn(): ?\DateTimeInterface
    {
        return $this->creadoEn;
    }

    public function setCreadoEn(\DateTimeInterface $creadoEn): self
    {
        $utc = new \DateTimeZone('UTC');
        $this->creadoEn = (new \DateTime('@' . $creadoEn->getTimestamp()))->setTimezone($utc);
        return $this;
    }

    public function toArray(): array
    {
        $usuarioData = null;
        if ($this->usuario instanceof User) {
            $usuarioData = [
                'id'          => $this->usuario->getId(),
                'name'        => $this->usuario->getName(),
                'surname'     => $this->usuario->getSurname(),
                'email'       => $this->usuario->getEmail(),
                'displayName' => $this->usuario->getDisplayName(),
            ];
        }

        return [
            'id'       => $this->id,
            'tipo'     => $this->tipo,
            'detalle'  => $this->detalle,
            'usuario'  => $usuarioData,
            'creadoEn' => Solicitud::formatUtcIso($this->creadoEn),
        ];
    }
}
