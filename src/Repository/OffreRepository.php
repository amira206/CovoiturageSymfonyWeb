<?php

namespace App\Repository;

use App\Entity\Offre;
use App\Entity\User;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\ORM\QueryBuilder;
use Doctrine\Persistence\ManagerRegistry;
use Doctrine\ORM\Tools\Pagination\Paginator;


/**
 * @extends ServiceEntityRepository<Offre>
 */
class OffreRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Offre::class);
    }

    /**
     * Finds Offres based on search term, sort field, and direction (for admin or public view).
     * Returns a QueryBuilder instance, suitable for pagination.
     */
    public function findBySearchQueryBuilder(?string $term, string $sort = 'o.dateDepart', string $direction = 'ASC'): QueryBuilder
    {
        $qb = $this->createQueryBuilder('o')
            ->leftJoin('o.parcour', 'p')
            ->addSelect('p')
            ->leftJoin('o.conducteur', 'c')
            ->addSelect('c');

        if ($term) {
            $orX = $qb->expr()->orX(
                $qb->expr()->like('p.pickup', ':term'),
                $qb->expr()->like('p.destination', ':term'),
                $qb->expr()->like('o.typeFuel', ':term'),
                $qb->expr()->like('c.userName', ':term')
            );

            // if the term is numeric, search in prix too
            if (is_numeric($term)) {
                $orX->add($qb->expr()->eq('o.prix', ':prix'));
                $qb->setParameter('prix', (float) $term);
            }

            $qb->where($orX)
                ->setParameter('term', '%' . trim($term) . '%');
        }

        // Validate sort fields
        $allowedSortFields = ['o.idOffre', 'p.pickup', 'p.destination', 'o.typeFuel', 'o.nombrePlaces', 'o.prix', 'o.dateDepart', 'o.climatisee', 'c.userName'];
        if (!in_array($sort, $allowedSortFields)) {
            $sort = 'o.dateDepart';
        }
        if (!in_array(strtoupper($direction), ['ASC', 'DESC'])) {
            $direction = 'ASC';
        }

        $qb->orderBy($sort, $direction);

        return $qb;
    }


    /**
     * Finds Offres for a specific Conducteur, with search/sort.
     * Returns a QueryBuilder instance.
     */
    public function findConducteurOffresQueryBuilder(
        int $conducteurId,
        ?string $term,
        string $sort = 'o.dateDepart',
        string $direction = 'DESC'
    ): QueryBuilder
    {
        $qb = $this->createQueryBuilder('o')
            ->innerJoin('o.conducteur', 'c')
            ->leftJoin('o.parcour', 'p')
            ->addSelect('p')
            ->where('c.id = :conducteurId')
            ->setParameter('conducteurId', $conducteurId);

        if ($term) {
            $qb->andWhere(
                $qb->expr()->orX(
                    $qb->expr()->like('p.pickup', ':term'),
                    $qb->expr()->like('p.destination', ':term'),
                    $qb->expr()->like('o.typeFuel', ':term'),
                    //$qb->expr()->like('CAST(o.prix AS string)', ':term')
                )
            )
                ->setParameter('term', '%' . trim($term) . '%');
        }

        // Validate Sort Parameters
        $allowedSortFields = [
            'o.idOffre', 'p.pickup', 'p.destination', 'o.typeFuel',
            'o.nombrePlaces', 'o.prix', 'o.dateDepart', 'o.climatisee'
        ];

        if (!in_array($sort, $allowedSortFields, true)) {
            $sort = 'o.dateDepart';
        }

        $direction = strtoupper($direction) === 'DESC' ? 'DESC' : 'ASC';

        $qb->orderBy($sort, $direction);

        return $qb;
    }
    public function paginate(QueryBuilder $qb, int $page = 1, int $limit = 10): Paginator
    {
        $firstResult = ($page - 1) * $limit;

        return new Paginator(
            $qb->setFirstResult($firstResult)
                ->setMaxResults($limit),
            true // fetch join collection
        );
    }
    public function findMostUsedParcoursByConducteur(int $conducteurId, int $limit = 5): array
    {
        return $this->createQueryBuilder('o')
            ->select('p.name AS name, COUNT(o.idOffre) AS usage_count')
            ->join('o.parcour', 'p')
            ->where('o.conducteur = :conducteurId')
            ->groupBy('p.idParcours')
            ->orderBy('usage_count', 'DESC')
            ->setMaxResults($limit)
            ->setParameter('conducteurId', $conducteurId)
            ->getQuery()
            ->getResult();
    }

}
