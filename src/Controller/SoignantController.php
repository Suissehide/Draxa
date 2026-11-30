<?php

namespace App\Controller;

use App\Entity\Soignant;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

#[Route(path: '/soignant')]
class SoignantController extends AbstractController
{
    public function __construct(private EntityManagerInterface $em)
    {
    }

    #[Route(path: '/', name: 'soignant', methods: 'GET')]
    public function index(): Response
    {
        $soignants = $this->em->getRepository(Soignant::class)->findAll();
        $actifs = array_values(array_filter($soignants, fn (Soignant $s) => (bool) $s->getStatus()));
        $inactifs = array_values(array_filter($soignants, fn (Soignant $s) => !$s->getStatus()));
        usort($actifs, fn (Soignant $a, Soignant $b) => [(int) $a->getPriority(), $a->getId()] <=> [(int) $b->getPriority(), $b->getId()]);
        usort($inactifs, fn (Soignant $a, Soignant $b) => strcasecmp($a->getNom() . ' ' . $a->getPrenom(), $b->getNom() . ' ' . $b->getPrenom()));

        // Nombre de créneaux par soignant (une seule requête).
        $rows = $this->em->createQuery('SELECT IDENTITY(s.soignant) AS id, COUNT(s.id) AS n FROM App\Entity\Slot s WHERE s.soignant IS NOT NULL GROUP BY s.soignant')->getArrayResult();
        $slotCounts = array_column($rows, 'n', 'id');

        return $this->render('soignant/index.html.twig', [
            'title' => 'Soignants',
            'controller_name' => 'SoignantController',
            'actifs' => $actifs,
            'inactifs' => $inactifs,
            'slotCounts' => $slotCounts,
        ]);
    }

    #[Route(path: '/add', name: 'soignant_add', methods: 'POST')]
    public function add(Request $request): Response
    {
        if (!$request->isXmlHttpRequest()) {
            return new JsonResponse(null, Response::HTTP_BAD_REQUEST);
        }
        $nom = trim((string) $request->get('nom'));
        $prenom = trim((string) $request->get('prenom'));
        if ($nom === '' || $prenom === '') {
            return new JsonResponse(null, Response::HTTP_BAD_REQUEST);
        }

        $soignant = (new Soignant())
            ->setNom($nom)
            ->setPrenom($prenom)
            ->setStatus(true)
            ->setPriority($this->em->getRepository(Soignant::class)->getPriorityMax() + 1);
        $this->em->persist($soignant);
        $this->em->flush();

        return new JsonResponse($soignant->getId());
    }

    #[Route(path: '/{id}/edit', name: 'soignant_edit', methods: 'POST', requirements: ['id' => '\d+'])]
    public function edit(Request $request, int $id): Response
    {
        if (!$request->isXmlHttpRequest()) {
            return new JsonResponse(null, Response::HTTP_BAD_REQUEST);
        }
        $soignant = $this->em->getRepository(Soignant::class)->find($id);
        $nom = trim((string) $request->get('nom'));
        $prenom = trim((string) $request->get('prenom'));
        if (!$soignant) {
            return new JsonResponse(false, Response::HTTP_NOT_FOUND);
        }
        if ($nom === '' || $prenom === '') {
            return new JsonResponse(null, Response::HTTP_BAD_REQUEST);
        }
        $soignant->setNom($nom)->setPrenom($prenom);
        $this->em->flush();

        return new JsonResponse(true);
    }

    /**
     * Nouvel ordre complet des soignants actifs (ids dans l'ordre d'affichage).
     */
    #[Route(path: '/priority', name: 'soignant_priority', methods: 'POST')]
    public function priority(Request $request): Response
    {
        if (!$request->isXmlHttpRequest()) {
            return new JsonResponse(null, Response::HTTP_BAD_REQUEST);
        }
        $repository = $this->em->getRepository(Soignant::class);
        $rank = 0;
        foreach ((array) $request->get('soignants') as $soignantId) {
            $soignant = $repository->find((int) $soignantId);
            if ($soignant && $soignant->getStatus()) {
                $soignant->setPriority(++$rank);
            }
        }
        $this->em->flush();

        return new JsonResponse(true);
    }

    #[Route(path: '/{id}', name: 'soignant_delete', methods: 'DELETE', requirements: ['id' => '\d+'])]
    public function delete(Request $request, int $id): Response
    {
        if (!$request->isXmlHttpRequest()) {
            return new JsonResponse(null, Response::HTTP_BAD_REQUEST);
        }

        $soignant = $this->em->getRepository(Soignant::class)->find($id);
        if (!$soignant) {
            return new JsonResponse(false);
        }

        foreach ($soignant->getSlots() as $slot) {
            $slot->setSoignant(null);
        }
        $this->em->remove($soignant);
        $this->em->flush();

        return new JsonResponse(true);
    }

    /**
     * Active (en fin de liste de priorité) ou désactive des soignants.
     */
    #[Route(path: '/update', name: 'status_update', methods: 'POST')]
    public function update(Request $request): Response
    {
        if (!$request->isXmlHttpRequest()) {
            return new JsonResponse(null, Response::HTTP_BAD_REQUEST);
        }

        $active = $request->get('status') === 'true';
        $repository = $this->em->getRepository(Soignant::class);
        $priority = $repository->getPriorityMax();

        // L'ordre reçu détermine l'ordre de priorité.
        foreach ((array) $request->get('soignants') as $soignantId) {
            $soignant = $repository->find((int) $soignantId);
            if (!$soignant) {
                continue;
            }
            $soignant->setStatus($active);
            $soignant->setPriority($active ? ++$priority : 0);
        }
        $this->em->flush();

        return new JsonResponse(true);
    }

    #[Route(path: '/priority/swap', name: 'status_priority_swap', methods: 'POST')]
    public function swap(Request $request): Response
    {
        if (!$request->isXmlHttpRequest()) {
            return new JsonResponse(null, Response::HTTP_BAD_REQUEST);
        }

        $repository = $this->em->getRepository(Soignant::class);
        $soignant1 = $repository->find((int) $request->get('soignant1'));
        $soignant2 = $repository->find((int) $request->get('soignant2'));
        if (!$soignant1 || !$soignant2) {
            return new JsonResponse(false, Response::HTTP_NOT_FOUND);
        }

        $priority = $soignant1->getPriority();
        $soignant1->setPriority($soignant2->getPriority());
        $soignant2->setPriority($priority);
        $this->em->flush();

        return new JsonResponse(true);
    }
}
