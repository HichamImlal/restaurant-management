<?php

namespace App\Controller;

use App\Domain\Order\OrderStatus;
use App\Domain\Order\OrderWorkflowService;
use App\Entity\OrderLine;
use App\Entity\RestaurantOrder;
use App\Entity\User;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Csrf\CsrfToken;
use Symfony\Component\Security\Csrf\CsrfTokenManagerInterface;

final class KitchenController extends AbstractController
{
    public function __construct(private readonly CsrfTokenManagerInterface $csrfTokenManager)
    {
    }

    #[Route('/kitchen', name: 'kitchen_board', methods: ['GET'])]
    public function board(EntityManagerInterface $entityManager): Response
    {
        return $this->render('kitchen/board.html.twig', [
            'orders' => $entityManager->getRepository(RestaurantOrder::class)->findBy(['status' => OrderStatus::PLACED], ['createdAt' => 'ASC']),
        ]);
    }

    #[Route('/kitchen/lines/{id}/start', name: 'kitchen_line_start', methods: ['POST'])]
    public function start(int $id, Request $request, EntityManagerInterface $entityManager, OrderWorkflowService $workflow): Response
    {
        return $this->changeLine($id, $request, $entityManager, $workflow, 'kitchen_start_', 'start');
    }

    #[Route('/kitchen/lines/{id}/ready', name: 'kitchen_line_ready', methods: ['POST'])]
    public function ready(int $id, Request $request, EntityManagerInterface $entityManager, OrderWorkflowService $workflow): Response
    {
        return $this->changeLine($id, $request, $entityManager, $workflow, 'kitchen_ready_', 'ready');
    }

    private function changeLine(int $id, Request $request, EntityManagerInterface $entityManager, OrderWorkflowService $workflow, string $tokenPrefix, string $action): Response
    {
        $token = $request->request->get('_token');
        if (!is_string($token) || !$this->csrfTokenManager->isTokenValid(new CsrfToken($tokenPrefix.$id, $token))) {
            throw $this->createAccessDeniedException('Invalid form token.');
        }
        $line = $entityManager->getRepository(OrderLine::class)->find($id);
        if (!$line instanceof OrderLine) {
            throw $this->createNotFoundException();
        }
        $user = $this->getUser();
        if (!$user instanceof User) {
            throw $this->createAccessDeniedException();
        }
        try {
            if ($action === 'start') {
                $workflow->startPreparation($line, $user);
            } else {
                $workflow->markReady($line, $user);
            }
            $this->addFlash('success', 'Kitchen status updated.');
        } catch (\DomainException $exception) {
            $this->addFlash('error', $exception->getMessage());
        }
        return $this->redirectToRoute('kitchen_board');
    }
}
