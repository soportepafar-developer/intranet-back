<?php

namespace App\Dto;

class SolicitudUpdateInput
{
    public ?string $estado = null;
    public ?string $categoria = null;
    public ?string $clasificacion = null;
    public ?int $responsableId = null;
    public ?bool $intranetNotificada = null;

    /** @var string[] */
    private array $providedFields = [];

    public static function fromArray(array $data): self
    {
        $dto = new self();

        if (array_key_exists('estado', $data)) {
            $dto->providedFields[] = 'estado';
            $dto->estado = is_scalar($data['estado']) ? trim((string) $data['estado']) : '';
        }

        if (array_key_exists('categoria', $data)) {
            $dto->providedFields[] = 'categoria';
            $dto->categoria = is_scalar($data['categoria']) ? trim((string) $data['categoria']) : '';
        }

        if (array_key_exists('clasificacion', $data)) {
            $dto->providedFields[] = 'clasificacion';
            $dto->clasificacion = is_scalar($data['clasificacion']) ? trim((string) $data['clasificacion']) : '';
        }

        if (array_key_exists('responsableId', $data)) {
            $dto->providedFields[] = 'responsableId';
            if ($data['responsableId'] === null || $data['responsableId'] === '') {
                $dto->responsableId = null;
            } elseif (is_numeric($data['responsableId'])) {
                $dto->responsableId = (int) $data['responsableId'];
            } else {
                $dto->responsableId = -1;
            }
        }

        if (array_key_exists('intranetNotificada', $data)) {
            $dto->providedFields[] = 'intranetNotificada';
            $dto->intranetNotificada = filter_var($data['intranetNotificada'], FILTER_VALIDATE_BOOLEAN);
        }

        return $dto;
    }

    public function hasField(string $field): bool
    {
        return in_array($field, $this->providedFields, true);
    }

    /**
     * @return string[]
     */
    public function getProvidedFields(): array
    {
        return $this->providedFields;
    }
}
