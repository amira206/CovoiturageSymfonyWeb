<?php

namespace App\Controller;

use App\Entity\Offre;
use App\Entity\ReservationOffer;
use App\Entity\User;
use App\Repository\ReservationOfferRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Annotation\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Component\Mercure\HubInterface;
use Symfony\Component\Mercure\Update;

#[Route('/reserve')]
class ReservationController extends AbstractController
{
    private EntityManagerInterface $entityManager;
    private ReservationOfferRepository $reservationOfferRepository;

    public function __construct(EntityManagerInterface $entityManager, ReservationOfferRepository $reservationOfferRepository)
    {
        $this->entityManager = $entityManager;
        $this->reservationOfferRepository = $reservationOfferRepository;
    }

    #[Route('/offre/{idOffre}', name: 'app_reservation_create', requirements: ['idOffre' => '\d+'], methods: ['POST'])]
    #[IsGranted('ROLE_USER')]
    public function create(
        Request $request,
        Offre $offre,
        HubInterface $hub
    ): Response {
        /** @var User $passenger */
        $passenger = $this->getUser();
        if (!$passenger) {
            $this->addFlash('error', 'You must be logged in to make a reservation.');
            return $this->redirectToRoute('app_login');
        }

        // CSRF Protection
        $submittedToken = $request->request->get('_token');
        if (!$this->isCsrfTokenValid('reserve' . $offre->getIdOffre(), $submittedToken)) {
            $this->addFlash('error', 'Invalid security token. Please try again.');
            return $this->redirectToRoute('app_public_offre_show', ['idOffre' => $offre->getIdOffre()]);
        }

        // Basic Validation Checks
        if ($offre->getConducteur() === $passenger) {
            $this->addFlash('warning', 'You cannot reserve your own offer.');
            return $this->redirectToRoute('app_public_offre_show', ['idOffre' => $offre->getIdOffre()]);
        }

        if ($offre->getRemainingPlaces() <= 0) {
            $this->addFlash('warning', 'Sorry, no more seats available for this offer.');
            return $this->redirectToRoute('app_public_offre_show', ['idOffre' => $offre->getIdOffre()]);
        }

        // Check Existing Reservation & Decide Action
        $reservationToSave = null;
        $existingReservation = $this->reservationOfferRepository->findExistingReservation(
            $offre->getIdOffre(),
            $passenger->getId()
        );

        if ($existingReservation) {
            $currentStatus = $existingReservation->getStatus();
            if ($currentStatus === 'cancelled_by_user') {
                $existingReservation->setStatus('confirmed');
                $reservationToSave = $existingReservation;
                $this->addFlash('success', 'Your previous reservation has been reactivated.');
            } elseif ($currentStatus === 'confirmed' || $currentStatus === 'pending') {
                $this->addFlash('info', 'You already have an active reservation for this offer.');
                return $this->redirectToRoute('app_public_offre_show', ['idOffre' => $offre->getIdOffre()]);
            } else {
                $this->addFlash('warning', 'Cannot re-book due to current reservation status.');
                return $this->redirectToRoute('app_public_offre_show', ['idOffre' => $offre->getIdOffre()]);
            }
        } else {
            $newReservation = new ReservationOffer();
            $newReservation->setOffre($offre);
            $newReservation->setPassenger($passenger);
            $newReservation->setStatus('confirmed');
            $reservationToSave = $newReservation;
            $this->addFlash('success', 'Reservation successful!');
        }

        // Perform Database Operation
        if ($reservationToSave !== null) {
            try {
                $this->entityManager->persist($reservationToSave);
                $this->entityManager->flush();

                // Send Mercure Update
                $update = new Update(
                    'https://gomobilite/reservation/' . $offre->getIdOffre(),
                    json_encode([
                        'message' => 'Une nouvelle réservation a été effectuée pour l\'offre #' . $offre->getIdOffre(),
                    ])
                );
                $hub->publish($update);

            } catch (\Exception $e) {
                $this->addFlash('error', 'An error occurred while saving your reservation.');
                return $this->redirectToRoute('app_public_offre_show', ['idOffre' => $offre->getIdOffre()]);
            }
        }

        // Redirect after success
        return $this->redirectToRoute('app_public_offre_show', ['idOffre' => $offre->getIdOffre()]);
    }
}
