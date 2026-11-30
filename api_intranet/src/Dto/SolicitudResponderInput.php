<?php

namespace App\Dto;

use App\Entity\SolicitudEvento;
use Symfony\Component\Validator\Constraints as Assert;

class SolicitudResponderInput
{
    /**
     * @Assert\NotBlank(message="El detalle de la respuesta es obligatorio")
     */
    public string $detalle = '';

    /**
     * @Assert\Choice(
     *     choices={SolicitudEvento::TIPO_RESPUESTA, SolicitudEvento::TIPO_NOTA},
     *     message="El tipo debe ser 'respuesta' o 'nota'"
     * )
     */
    public string $tipo = SolicitudEvento::TIPO_RESPUESTA;

    public static function fromArray(array $data): self
    {
        $dto = new self();
        $dto->detalle = isset($data['detalle']) && is_scalar($data['detalle'])
            ? trim((string) $data['detalle'])
            : '';

        if (isset($data['tipo']) && is_scalar($data['tipo']) && trim((string) $data['tipo']) !== '') {
            $dto->tipo = trim((string) $data['tipo']);
        }

        return $dto;
    }
}
