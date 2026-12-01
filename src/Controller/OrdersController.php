<?php

namespace App\Controller;

use App\Domain\Order\OrderWorkflowService;
use App\Domain\Security\StaffRole;
use App\Entity\Dish;
use App\Entity\Menu;
use App\Entity\MenuChoice;
use App\Entity\OrderLine;
use App\Entity\OrderSelection;
use App\Entity\RestaurantOrder;
use App\Entity\User;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Csrf\CsrfToken;
use Symfony\Component\Security\Csrf\CsrfTokenManagerInterface;

final class OrdersController extends AbstractController
{
    public function __construct(private readonly CsrfTokenManagerInterface $csrfTokenManager)
    {
    }

    #[Route('/orders', name: 'orders_index', methods: ['GET'])]
    public function index(EntityManagerInterface $entityManager): Response
    {
        return $this->render('orders/index.html.twig', [
            'orders' => $entityManager->getRepository(RestaurantOrder::class)->findBy([], ['createdAt' => 'DESC'], 50),
        ]);
    }

    #[Route('/orders/new', name: 'orders_create', methods: ['GET', 'POST'])]
    public function create(Request $request, EntityManagerInterface $entityManager, OrderWorkflowService $workflow): Response
    {
        if ($request->isMethod('POST')) {
            $token = $request->request->get('_token');
            if (!is_string($token) || !$this->csrfTokenManager->isTokenValid(new CsrfToken('order_create', $token))) {
                throw $this->createAccessDeniedException('Invalid form token.');
            }
            try {
                $currentUser = $this->getUser();
                if (!$currentUser instanceof User || !$currentUser->canCreateOrders()) {
                    throw $this->createAccessDeniedException();
                }
                $tableNumber = $this->parseOptionalPositiveInt($request->request->get('table_number'), 'Table number');
                $order = new RestaurantOrder($currentUser, $tableNumber);
                $dishId = $this->parseOptionalPositiveInt($request->request->get('dish_id'), 'Dish id');
                $menuId = $this->parseOptionalPositiveInt($request->request->get('menu_id'), 'Menu id');
                if (($dishId === null) === ($menuId === null)) {
                    throw new \InvalidArgumentException('Choose either a dish or a menu.');
                }
                $quantity = filter_var($request->request->get('quantity', '1'), FILTER_VALIDATE_INT);
                if (!is_int($quantity) || $quantity < 1 || $quantity > 100) {
                    throw new \InvalidArgumentException('Quantity must be between 1 and 100.');
                }

                if ($dishId !== null) {
                    $dish = $entityManager->getRepository(Dish::class)->find($dishId);
                    if (!$dish instanceof Dish || !$dish->isActive()) {
                        throw new \InvalidArgumentException('Choose an active dish.');
                    }
                    $line = OrderLine::forDish($dish, $quantity);
                } else {
                    $menu = $entityManager->getRepository(Menu::class)->find($menuId);
                    if (!$menu instanceof Menu || !$menu->isActive()) {
                        throw new \InvalidArgumentException('Choose an active menu.');
                    }
                    $line = OrderLine::forMenu($menu, $quantity);
                    $selectionInput = $request->request->all('selections');
                    foreach ($menu->getSections() as $section) {
                        $ids = $selectionInput[(string) $section->getId()] ?? [];
                        if (!is_array($ids)) {
                            throw new \InvalidArgumentException('Menu choices are invalid.');
                        }
                        foreach ($ids as $id) {
                            $choiceId = filter_var($id, FILTER_VALIDATE_INT);
                            $choice = is_int($choiceId) ? $this->findChoice($section->getChoices()->toArray(), $choiceId) : null;
                            if (!$choice instanceof MenuChoice) {
                                throw new \InvalidArgumentException('Choose dishes from the selected menu.');
                            }
                            $line->addSelection(new OrderSelection($choice));
                        }
                    }
                }

                $order->addLine($line);
                $workflow->sendToKitchen($order);
                $this->addFlash('success', sprintf('Order %d sent to the kitchen.', $order->getId()));
                return $this->redirectToRoute('orders_index');
            } catch (\InvalidArgumentException|\DomainException $exception) {
                $this->addFlash('error', $exception->getMessage());
                return $this->redirectToRoute('orders_create');
            }
        }

        return $this->render('orders/create.html.twig', [
            'dishes' => $entityManager->getRepository(Dish::class)->findBy(['active' => true], ['name' => 'ASC']),
            'menus' => $entityManager->getRepository(Menu::class)->findBy(['active' => true], ['name' => 'ASC']),
        ]);
    }

    #[Route('/orders/{id}/cancel', name: 'orders_cancel', methods: ['POST'])]
    public function cancel(int $id, Request $request, EntityManagerInterface $entityManager, OrderWorkflowService $workflow): Response
    {
        $order = $entityManager->getRepository(RestaurantOrder::class)->find($id);
        if (!$order instanceof RestaurantOrder) {
            throw $this->createNotFoundException();
        }
        $token = $request->request->get('_token');
        if (!is_string($token) || !$this->csrfTokenManager->isTokenValid(new CsrfToken('order_cancel_'.$id, $token))) {
            throw $this->createAccessDeniedException('Invalid form token.');
        }
        $user = $this->getUser();
        if (!$user instanceof User || ($order->getCreatedBy() !== $user && !$user->hasStaffRole(StaffRole::MANAGER))) {
            throw $this->createAccessDeniedException();
        }
        try {
            $workflow->cancelOrder($order);
            $this->addFlash('success', 'Order cancelled and stock reservations released.');
        } catch (\DomainException $exception) {
            $this->addFlash('error', $exception->getMessage());
        }
        return $this->redirectToRoute('orders_index');
    }

    /** @param list<MenuChoice> $choices */
    private function findChoice(array $choices, int $id): ?MenuChoice
    {
        foreach ($choices as $choice) {
            if ($choice->getId() === $id && $choice->getDish()->isActive()) {
                return $choice;
            }
        }
        return null;
    }

    private function parseOptionalPositiveInt(mixed $value, string $label): ?int
    {
        if ($value === null || $value === '') {
            return null;
        }
        $integer = filter_var($value, FILTER_VALIDATE_INT);
        if (!is_int($integer) || $integer < 1) {
            throw new \InvalidArgumentException(sprintf('%s must be a positive whole number.', $label));
        }
        return $integer;
    }
}
