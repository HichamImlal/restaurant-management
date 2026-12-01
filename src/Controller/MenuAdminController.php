<?php

namespace App\Controller;

use App\Domain\Menu\MenuSelectionPolicy;
use App\Domain\Quantity\MoneyParser;
use App\Entity\Dish;
use App\Entity\Menu;
use App\Entity\MenuChoice;
use App\Entity\MenuSection;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Csrf\CsrfToken;
use Symfony\Component\Security\Csrf\CsrfTokenManagerInterface;

final class MenuAdminController extends AbstractController
{
    public function __construct(private readonly CsrfTokenManagerInterface $csrfTokenManager)
    {
    }

    #[Route('/admin/menus', name: 'admin_menus', methods: ['GET', 'POST'])]
    public function index(Request $request, EntityManagerInterface $entityManager, MoneyParser $moneyParser, MenuSelectionPolicy $selectionPolicy): Response
    {
        if ($request->isMethod('POST')) {
            $token = $request->request->get('_token');
            if (!is_string($token) || !$this->csrfTokenManager->isTokenValid(new CsrfToken('menu_create', $token))) {
                throw $this->createAccessDeniedException('Invalid form token.');
            }

            try {
                $menu = new Menu(
                    $request->request->getString('name'),
                    $moneyParser->toCents($request->request->getString('price')),
                );
                $selectionInput = $request->request->all('sections');
                $selectedChoices = [];

                foreach ($selectionInput as $sectionData) {
                    if (!is_array($sectionData)) {
                        throw new \InvalidArgumentException('Menu section data is invalid.');
                    }
                    $minimum = filter_var($sectionData['minimum'] ?? null, FILTER_VALIDATE_INT);
                    $maximum = filter_var($sectionData['maximum'] ?? null, FILTER_VALIDATE_INT);
                    if (!is_int($minimum) || !is_int($maximum)) {
                        throw new \InvalidArgumentException('Enter valid menu section limits.');
                    }
                    $section = new MenuSection((string) ($sectionData['name'] ?? ''), $minimum, $maximum, count($menu->getSections()));
                    $menu->addSection($section);

                    $choiceIds = $sectionData['dishes'] ?? [];
                    if (!is_array($choiceIds)) {
                        throw new \InvalidArgumentException('Menu choices are invalid.');
                    }
                    foreach ($choiceIds as $choiceId) {
                        $dishId = filter_var($choiceId, FILTER_VALIDATE_INT);
                        $dish = is_int($dishId) && $dishId > 0 ? $entityManager->getRepository(Dish::class)->find($dishId) : null;
                        if (!$dish instanceof Dish || !$dish->isActive()) {
                            throw new \InvalidArgumentException('Menu includes an invalid or inactive dish.');
                        }
                        $choice = new MenuChoice($dish);
                        $section->addChoice($choice);
                        $selectedChoices[] = $choice;
                    }
                }

                $selectionPolicy->assertValid($menu, $selectedChoices);
                $entityManager->persist($menu);
                $entityManager->flush();
                $this->addFlash('success', 'Menu added.');
            } catch (\InvalidArgumentException|\DomainException|UniqueConstraintViolationException $exception) {
                $this->addFlash('error', $exception instanceof UniqueConstraintViolationException ? 'A menu with that name already exists.' : $exception->getMessage());
            }
            return $this->redirectToRoute('admin_menus');
        }

        return $this->render('admin/menus.html.twig', [
            'menus' => $entityManager->getRepository(Menu::class)->findBy([], ['name' => 'ASC']),
            'dishes' => $entityManager->getRepository(Dish::class)->findBy(['active' => true], ['name' => 'ASC']),
        ]);
    }
}
