<?php

namespace App\Repository;

use App\Entity\ReservationOffer; // Correct entity
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<ReservationOffer> // Correct entity
 */
class ReservationOfferRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, ReservationOffer::class); // Correct entity
    }

    /**
     * Find an ACTIVE (non-cancelled) reservation for a specific offer by a specific passenger.
     * Used to prevent duplicate active bookings.
     * @param int $offreId
     * @param int $passengerId
     * @return ReservationOffer|null
     */
    public function findActiveReservation(int $offreId, int $passengerId): ?ReservationOffer
    {
        return $this->createQueryBuilder('ro')
            ->andWhere('ro.offre = :offreId')
            ->andWhere('ro.passenger = :passengerId')
            // Exclude user-cancelled reservations for this specific check
            ->andWhere('ro.status != :statusCancelled')
            ->setParameter('statusCancelled', 'cancelled_by_user') // Assuming this is your cancelled status string
            ->setParameter('offreId', $offreId)
            ->setParameter('passengerId', $passengerId)
            ->setMaxResults(1)
            ->getQuery()
            ->getOneOrNullResult();
    }

    /**
     * Find ANY existing reservation record for a specific offer and passenger,
     * regardless of its status. Used to check if we should UPDATE or INSERT.
     *
     * @param int $offreId
     * @param int $passengerId
     * @return ReservationOffer|null
     */
    public function findExistingReservation(int $offreId, int $passengerId): ?ReservationOffer
    {
        return $this->createQueryBuilder('ro')
            ->andWhere('ro.offre = :offreId')
            ->andWhere('ro.passenger = :passengerId')
            // No status check here - we want ANY existing record
            ->setParameter('offreId', $offreId)
            ->setParameter('passengerId', $passengerId)
            ->setMaxResults(1)
            ->getQuery()
            ->getOneOrNullResult();
    }

    // Add other custom find methods here later if needed...
}