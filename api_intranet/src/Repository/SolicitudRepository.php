<?php

namespace App\Repository;

use App\Entity\Solicitud;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @method Solicitud|null find($id, $lockMode = null, $lockVersion = null)
 * @method Solicitud|null findOneBy(array $criteria, array $orderBy = null)
 * @method Solicitud[]    findAll()
 * @method Solicitud[]    findBy(array $criteria, array $orderBy = null, $limit = null, $offset = null)
 */
class SolicitudRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Solicitud::class);
    }

    public function findMaxCorreoId(): int
    {
        $result = $this->createQueryBuilder('s')
            ->select('MAX(s.correoId)')
            ->getQuery()
            ->getSingleScalarResult();

        return $result !== null ? (int) $result : 0;
    }

    /**
     * Returns an associative map [correoId => true] for existing IDs.
     */
    public function findExistingCorreoIds(array $correoIds): array
    {
        $correoIds = array_values(array_unique(array_map('intval', $correoIds)));
        if (empty($correoIds)) {
            return [];
        }

        $rows = $this->createQueryBuilder('s')
            ->select('s.correoId')
            ->where('s.correoId IN (:ids)')
            ->setParameter('ids', $correoIds)
            ->getQuery()
            ->getScalarResult();

        $map = [];
        foreach ($rows as $row) {
            $map[(int) $row['correoId']] = true;
        }

        return $map;
    }

    /**
     * Filters, searches, paginates solicitudes and attaches global KPIs.
     */
    public function searchAndPaginate(array $criteria): array
    {
        $criteria = array_merge([
            'sitio'         => null,
            'tipo'          => null,
            'categoria'     => null,
            'estado'        => null,
            'clasificacion' => null,
            'responsableId' => null,
            'q'             => '',
            'desde'         => null,
            'hasta'         => null,
            'page'          => 1,
            'perPage'       => 25,
            'sort'          => 'creadoEn',
            'order'         => 'DESC',
        ], $criteria);

        $qb = $this->createQueryBuilder('s')
            ->leftJoin('s.responsable', 'r')
            ->addSelect('r');

        if (!empty($criteria['sitio'])) {
            $qb->andWhere('s.sitio = :sitio')
               ->setParameter('sitio', $criteria['sitio']);
        }

        if (!empty($criteria['tipo'])) {
            $qb->andWhere('s.tipo = :tipo')
               ->setParameter('tipo', $criteria['tipo']);
        }

        if (!empty($criteria['categoria'])) {
            $qb->andWhere('s.categoria = :categoria')
               ->setParameter('categoria', $criteria['categoria']);
        }

        if (!empty($criteria['estado'])) {
            $qb->andWhere('s.estado = :estado')
               ->setParameter('estado', $criteria['estado']);
        }

        if (!empty($criteria['clasificacion'])) {
            $qb->andWhere('s.clasificacion = :clasificacion')
               ->setParameter('clasificacion', $criteria['clasificacion']);
        }

        if ($criteria['responsableId'] !== null && $criteria['responsableId'] !== '') {
            if ((int) $criteria['responsableId'] === 0) {
                $qb->andWhere('s.responsable IS NULL');
            } else {
                $qb->andWhere('r.id = :responsableId')
                   ->setParameter('responsableId', (int) $criteria['responsableId']);
            }
        }

        if (!empty($criteria['desde'])) {
            try {
                $desdeDt = new \DateTime($criteria['desde'] . ' 00:00:00', new \DateTimeZone('UTC'));
                $qb->andWhere('s.creadoEn >= :desde')
                   ->setParameter('desde', $desdeDt);
            } catch (\Exception $e) {
                // Ignore invalid date filter
            }
        }

        if (!empty($criteria['hasta'])) {
            try {
                $hastaDt = new \DateTime($criteria['hasta'] . ' 23:59:59', new \DateTimeZone('UTC'));
                $qb->andWhere('s.creadoEn <= :hasta')
                   ->setParameter('hasta', $hastaDt);
            } catch (\Exception $e) {
                // Ignore invalid date filter
            }
        }

        $q = trim((string) $criteria['q']);
        if ($q !== '') {
            $words = explode(' ', $q);
            $i = 0;
            foreach ($words as $word) {
                $word = trim($word);
                if ($word === '') {
                    continue;
                }

                $paramName = 'term_' . $i;
                $qb->andWhere(
                    $qb->expr()->orX(
                        "s.nombre LIKE :$paramName",
                        "s.correo LIKE :$paramName",
                        "s.telefono LIKE :$paramName",
                        "s.asunto LIKE :$paramName",
                        "s.extracto LIKE :$paramName",
                        "s.mensaje LIKE :$paramName"
                    )
                )->setParameter($paramName, '%' . $word . '%');
                $i++;
            }
        }

        // Count total matching items before sorting and pagination
        $countQb = clone $qb;
        $countQb->resetDQLPart('orderBy');
        $countQb->select('COUNT(s.id)');
        $totalItems = (int) $countQb->getQuery()->getSingleScalarResult();

        $allowedSorts = ['creadoEn', 'id', 'correoId', 'estado', 'categoria', 'limiteDias'];
        $sort = in_array($criteria['sort'], $allowedSorts, true) ? $criteria['sort'] : 'creadoEn';
        $order = strtoupper((string) $criteria['order']) === 'ASC' ? 'ASC' : 'DESC';

        $qb->orderBy('s.' . $sort, $order);
        if ($sort !== 'id') {
            $qb->addOrderBy('s.id', $order);
        }

        $page = max(1, (int) $criteria['page']);
        $perPage = min(100, max(1, (int) $criteria['perPage']));
        $totalPages = $totalItems > 0 ? (int) ceil($totalItems / $perPage) : 0;

        $qb->setFirstResult(($page - 1) * $perPage)
           ->setMaxResults($perPage);

        $solicitudes = $qb->getQuery()->getResult();

        $data = [];
        foreach ($solicitudes as $solicitud) {
            $data[] = $solicitud->toArray(false);
        }

        return [
            'data' => $data,
            'meta' => [
                'page'    => $page,
                'perPage' => $perPage,
                'total'   => $totalItems,
                'pages'   => $totalPages,
            ],
            'kpis' => $this->getKpis(),
        ];
    }

    public function getKpis(): array
    {
        $estadoRows = $this->createQueryBuilder('s')
            ->select('s.estado AS estado, COUNT(s.id) AS total')
            ->groupBy('s.estado')
            ->getQuery()
            ->getArrayResult();

        $kpis = [
            'total'            => 0,
            'nuevas'           => 0,
            'enRevision'       => 0,
            'respondidas'      => 0,
            'cerradas'         => 0,
            'slaVencido'       => 0,
            'sinCorreoEnviado' => 0,
        ];

        foreach ($estadoRows as $row) {
            $count = (int) $row['total'];
            $kpis['total'] += $count;

            switch ($row['estado']) {
                case Solicitud::ESTADO_NUEVO:
                    $kpis['nuevas'] = $count;
                    break;
                case Solicitud::ESTADO_EN_REVISION:
                    $kpis['enRevision'] = $count;
                    break;
                case Solicitud::ESTADO_RESPONDIDO:
                    $kpis['respondidas'] = $count;
                    break;
                case Solicitud::ESTADO_CERRADO:
                    $kpis['cerradas'] = $count;
                    break;
            }
        }

        $sinCorreoCount = (int) $this->createQueryBuilder('s')
            ->select('COUNT(s.id)')
            ->where('s.correoEnviado = :sent')
            ->setParameter('sent', false)
            ->getQuery()
            ->getSingleScalarResult();

        $kpis['sinCorreoEnviado'] = $sinCorreoCount;

        // Compute expired SLA count on open requests in UTC
        $openRows = $this->createQueryBuilder('s')
            ->select('s.creadoEn, s.limiteDias')
            ->where('s.atendidoEn IS NULL')
            ->andWhere('s.estado NOT IN (:closedStates)')
            ->setParameter('closedStates', [Solicitud::ESTADO_RESPONDIDO, Solicitud::ESTADO_CERRADO])
            ->getQuery()
            ->getArrayResult();

        $utc = new \DateTimeZone('UTC');
        $nowUtc = new \DateTimeImmutable('now', $utc);
        $nowTs = $nowUtc->getTimestamp();
        $slaVencido = 0;

        foreach ($openRows as $row) {
            if (!isset($row['creadoEn']) || !$row['creadoEn'] instanceof \DateTimeInterface) {
                continue;
            }
            $createdUtc = new \DateTimeImmutable($row['creadoEn']->format('Y-m-d H:i:s'), $utc);
            $deadlineUtc = $createdUtc->modify('+' . (int) $row['limiteDias'] . ' days');
            if ($deadlineUtc->getTimestamp() < $nowTs) {
                $slaVencido++;
            }
        }

        $kpis['slaVencido'] = $slaVencido;

        return $kpis;
    }
}
