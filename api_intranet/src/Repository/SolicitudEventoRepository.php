<?php

namespace App\Repository;

use App\Entity\SolicitudEvento;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @method SolicitudEvento|null find($id, $lockMode = null, $lockVersion = null)
 * @method SolicitudEvento|null findOneBy(array $criteria, array $orderBy = null)
 * @method SolicitudEvento[]    findAll()
 * @method SolicitudEvento[]    findBy(array $criteria, array $orderBy = null, $limit = null, $offset = null)
 */
class SolicitudEventoRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, SolicitudEvento::class);
    }
}
