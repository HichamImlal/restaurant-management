<?php

namespace App\Controller;

use App\Domain\Allergen\DishAllergenSummaryService;
use App\Entity\Dish;
use App\Entity\Menu;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

final class MenuController extends AbstractController
{
    #[Route('/', name: 'home', methods: ['GET'])]
    public function home(): Response
    {
        return $this->redirectToRoute('menu_index');
    }

    #[Route('/menu', name: 'menu_index', methods: ['GET'])]
    public function index(EntityManagerInterface $entityManager, DishAllergenSummaryService $allergenSummary): Response
    {
        $dishes = $entityManager->getRepository(Dish::class)->findBy(['active' => true], ['name' => 'ASC']);
        $menus = $entityManager->getRepository(Menu::class)->findBy(['active' => true], ['name' => 'ASC']);
        $dishCards = [];
        foreach ($dishes as $dish) {
            $dishCards[] = ['dish' => $dish, 'allergens' => $allergenSummary->forDish($dish)];
        }

        $menuCards = [];
        foreach ($menus as $menu) {
            $sections = [];
            foreach ($menu->getSections() as $section) {
                $choices = [];
                foreach ($section->getChoices() as $choice) {
                    if ($choice->getDish()->isActive()) {
                        $choices[] = [
                            'choice' => $choice,
                            'allergens' => $allergenSummary->forDish($choice->getDish()),
                        ];
                    }
                }
                if ($choices !== []) {
                    $sections[] = ['section' => $section, 'choices' => $choices];
                }
            }
            if ($sections !== []) {
                $menuCards[] = ['menu' => $menu, 'sections' => $sections];
            }
        }

        return $this->render('menu/index.html.twig', [
            'dish_cards' => $dishCards,
            'menu_cards' => $menuCards,
        ]);
    }
}
