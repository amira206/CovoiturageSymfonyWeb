<?php

namespace App\Controller\Conducteur;

use App\Repository\OffreRepository;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Annotation\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[Route('/conducteur')]
#[IsGranted('ROLE_CONDUCTEUR')]
class DashboardController extends AbstractController
{
    #[Route('/dashboard', name: 'app_conducteur_dashboard', methods: ['GET'])]
    public function index(OffreRepository $offreRepository): Response
    {
        $conducteur = $this->getUser();

        // Récupérer les parcours les plus utilisés par ce conducteur
        $mostUsedParcours = $offreRepository->findMostUsedParcoursByConducteur($conducteur->getId());

        return $this->render('conducteur/dashboard/index.html.twig', [
            'conducteur' => $conducteur,
            'mostUsedParcours' => $mostUsedParcours,
        ]);
    }
}
