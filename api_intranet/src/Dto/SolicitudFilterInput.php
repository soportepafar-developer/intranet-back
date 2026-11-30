<?php

namespace App\Dto;

use Symfony\Component\HttpFoundation\Request;

class SolicitudFilterInput
{
    public ?string $sitio = null;
    public ?string $tipo = null;
    public ?string $categoria = null;
    public ?string $estado = null;
    public ?string $clasificacion = null;
    public ?int $responsableId = null;
    public string $q = '';
    public ?string $desde = null;
    public ?string $hasta = null;
    public int $page = 1;
    public int $perPage = 25;
    public string $sort = 'creadoEn';
    public string $order = 'DESC';
    public bool $sync = false;

    public static function fromRequest(Request $request): self
    {
        $input = new self();

        $input->sitio = self::nullIfEmpty($request->query->get('sitio'));
        $input->tipo = self::nullIfEmpty($request->query->get('tipo'));
        $input->categoria = self::nullIfEmpty($request->query->get('categoria'));
        $input->estado = self::nullIfEmpty($request->query->get('estado'));
        $input->clasificacion = self::nullIfEmpty($request->query->get('clasificacion'));

        $responsableParam = $request->query->get('responsableId', $request->query->get('responsable_id'));
        if ($responsableParam !== null && $responsableParam !== '' && is_numeric($responsableParam)) {
            $input->responsableId = (int) $responsableParam;
        }

        $q = trim((string) $request->query->get('q', ''));
        $input->q = mb_substr($q, 0, 100);

        $input->desde = self::sanitizeDate($request->query->get('desde'));
        $input->hasta = self::sanitizeDate($request->query->get('hasta'));

        $input->page = max(1, $request->query->getInt('page', 1));

        $perPageRaw = $request->query->has('perPage')
            ? $request->query->getInt('perPage', 25)
            : $request->query->getInt('per_page', 25);
        $input->perPage = min(100, max(1, $perPageRaw));

        $allowedSorts = ['creadoEn', 'id', 'correoId', 'estado', 'categoria', 'limiteDias'];
        $sort = (string) $request->query->get('sort', 'creadoEn');
        $input->sort = in_array($sort, $allowedSorts, true) ? $sort : 'creadoEn';

        $order = strtoupper((string) $request->query->get('order', 'DESC'));
        $input->order = in_array($order, ['ASC', 'DESC'], true) ? $order : 'DESC';

        $input->sync = $request->query->getBoolean('sync', false);

        return $input;
    }

    public function toArray(): array
    {
        return [
            'sitio'         => $this->sitio,
            'tipo'          => $this->tipo,
            'categoria'     => $this->categoria,
            'estado'        => $this->estado,
            'clasificacion' => $this->clasificacion,
            'responsableId' => $this->responsableId,
            'q'             => $this->q,
            'desde'         => $this->desde,
            'hasta'         => $this->hasta,
            'page'          => $this->page,
            'perPage'       => $this->perPage,
            'sort'          => $this->sort,
            'order'         => $this->order,
        ];
    }

    private static function nullIfEmpty($value): ?string
    {
        if (!is_scalar($value)) {
            return null;
        }
        $trimmed = trim((string) $value);
        return $trimmed === '' ? null : $trimmed;
    }

    private static function sanitizeDate($value): ?string
    {
        if (!is_scalar($value)) {
            return null;
        }
        $trimmed = trim((string) $value);
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $trimmed) !== 1) {
            return null;
        }
        return $trimmed;
    }
}
