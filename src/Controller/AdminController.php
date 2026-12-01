<?php

namespace App\Controller;

use App\Domain\Inventory\InventoryService;
use App\Domain\Allergen\AllergenReviewStatus;
use App\Domain\OpenFoodFacts\OpenFoodFactsLookupService;
use App\Domain\OpenFoodFacts\OpenFoodFactsRateLimited;
use App\Domain\OpenFoodFacts\OpenFoodFactsUnavailable;
use App\Domain\Purchasing\PurchasingService;
use App\Domain\Quantity\MoneyParser;
use App\Domain\Quantity\Unit;
use App\Domain\Quantity\UnitConverter;
use App\Entity\Dish;
use App\Entity\Ingredient;
use App\Entity\Menu;
use App\Entity\Preparation;
use App\Entity\Purchase;
use App\Entity\PurchaseLine;
use App\Entity\Recipe;
use App\Entity\RecipeComponent;
use App\Entity\Supplier;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Csrf\CsrfToken;
use Symfony\Component\Security\Csrf\CsrfTokenManagerInterface;

final class AdminController extends AbstractController
{
    public function __construct(private readonly CsrfTokenManagerInterface $csrfTokenManager)
    {
    }

    #[Route('/admin', name: 'admin_dashboard', methods: ['GET'])]
    public function index(EntityManagerInterface $entityManager): Response
    {
        return $this->render('admin/index.html.twig', [
            'ingredient_count' => $entityManager->getRepository(Ingredient::class)->count([]),
            'supplier_count' => $entityManager->getRepository(Supplier::class)->count([]),
            'dish_count' => $entityManager->getRepository(Dish::class)->count(['active' => true]),
            'menu_count' => $entityManager->getRepository(Menu::class)->count(['active' => true]),
        ]);
    }

    #[Route('/admin/ingredients', name: 'admin_ingredients', methods: ['GET', 'POST'])]
    public function ingredients(Request $request, EntityManagerInterface $entityManager): Response
    {
        if ($request->isMethod('POST')) {
            if (!$this->validToken($request, 'ingredient_create')) {
                throw $this->createAccessDeniedException('Invalid form token.');
            }
            try {
                $name = $request->request->getString('name');
                $baseUnit = Unit::tryFrom($request->request->getString('base_unit'));
                if ($baseUnit === null || $baseUnit !== $baseUnit->baseUnit()) {
                    throw new \InvalidArgumentException('Choose a supported canonical unit.');
                }
                $reorder = (new UnitConverter())->toBaseMilli($request->request->getString('reorder_threshold', '0'), $baseUnit, $baseUnit, allowZero: true);
                $ingredient = new Ingredient($name, $baseUnit, $reorder);
                $barcode = trim($request->request->getString('barcode'));
                if ($barcode !== '') {
                    $ingredient->setBarcode($barcode);
                }
                $entityManager->persist($ingredient);
                $entityManager->flush();
                $this->addFlash('success', 'Ingredient added.');
            } catch (\InvalidArgumentException|UniqueConstraintViolationException $exception) {
                $this->addFlash('error', $exception instanceof UniqueConstraintViolationException ? 'An ingredient with that name or barcode already exists.' : $exception->getMessage());
            }
            return $this->redirectToRoute('admin_ingredients');
        }

        return $this->render('admin/ingredients.html.twig', [
            'ingredients' => $entityManager->getRepository(Ingredient::class)->findBy([], ['name' => 'ASC']),
            'units' => [Unit::GRAM, Unit::MILLILITRE, Unit::PIECE],
        ]);
    }

    #[Route('/admin/ingredients/{id}/stock-count', name: 'admin_stock_count', methods: ['POST'])]
    public function stockCount(int $id, Request $request, EntityManagerInterface $entityManager, InventoryService $inventoryService): Response
    {
        if (!$this->validToken($request, 'stock_count_'.$id)) {
            throw $this->createAccessDeniedException('Invalid form token.');
        }
        $ingredient = $entityManager->getRepository(Ingredient::class)->find($id);
        if (!$ingredient instanceof Ingredient) {
            throw $this->createNotFoundException();
        }

        try {
            $count = (new UnitConverter())->toBaseMilli(
                $request->request->getString('counted_quantity'),
                $ingredient->getBaseUnit(),
                $ingredient->getBaseUnit(),
                allowZero: true,
            );
            $reason = $request->request->getString('reason');
            $inventoryService->reconcilePhysicalCount($ingredient, $count, $reason);
            $this->addFlash('success', 'Physical count saved.');
        } catch (\InvalidArgumentException|\DomainException $exception) {
            $this->addFlash('error', $exception->getMessage());
        }
        return $this->redirectToRoute('admin_ingredients');
    }

    #[Route('/admin/ingredients/{id}/open-food-facts', name: 'admin_ingredient_open_food_facts', methods: ['POST'])]
    public function lookupOpenFoodFacts(int $id, Request $request, EntityManagerInterface $entityManager, OpenFoodFactsLookupService $lookupService): Response
    {
        if (!$this->validToken($request, 'open_food_facts_'.$id)) {
            throw $this->createAccessDeniedException('Invalid form token.');
        }
        $ingredient = $entityManager->getRepository(Ingredient::class)->find($id);
        if (!$ingredient instanceof Ingredient) {
            throw $this->createNotFoundException();
        }

        try {
            $product = $lookupService->lookup($ingredient, forceRefresh: true);
            $entityManager->flush();
            $this->addFlash('success', $product === null ? 'No matching Open Food Facts product was found.' : 'Product information refreshed. Review allergens before relying on them.');
        } catch (OpenFoodFactsRateLimited|OpenFoodFactsUnavailable|\DomainException $exception) {
            $this->addFlash('error', $exception->getMessage());
        }
        return $this->redirectToRoute('admin_ingredients');
    }

    #[Route('/admin/ingredients/{id}/allergen-review', name: 'admin_ingredient_allergen_review', methods: ['POST'])]
    public function reviewAllergens(int $id, Request $request, EntityManagerInterface $entityManager): Response
    {
        if (!$this->validToken($request, 'allergen_review_'.$id)) {
            throw $this->createAccessDeniedException('Invalid form token.');
        }
        $ingredient = $entityManager->getRepository(Ingredient::class)->find($id);
        if (!$ingredient instanceof Ingredient) {
            throw $this->createNotFoundException();
        }

        try {
            if ($request->request->getString('confirmed') !== 'yes') {
                throw new \InvalidArgumentException('Confirm that you checked the ingredient label before saving.');
            }
            $text = trim($request->request->getString('allergens'));
            $allergens = $text === '' ? [] : array_values(array_filter(array_map('trim', explode(',', $text)), static fn (string $value): bool => $value !== ''));
            $ingredient->reviewAllergens($allergens, $request->request->getString('source'), AllergenReviewStatus::VERIFIED);
            $entityManager->flush();
            $this->addFlash('success', 'Verified allergen information saved.');
        } catch (\InvalidArgumentException $exception) {
            $this->addFlash('error', $exception->getMessage());
        }
        return $this->redirectToRoute('admin_ingredients');
    }

    #[Route('/admin/suppliers', name: 'admin_suppliers', methods: ['GET', 'POST'])]
    public function suppliers(Request $request, EntityManagerInterface $entityManager): Response
    {
        if ($request->isMethod('POST')) {
            if (!$this->validToken($request, 'supplier_create')) {
                throw $this->createAccessDeniedException('Invalid form token.');
            }
            try {
                $supplier = new Supplier($request->request->getString('name'));
                $supplier->setEmail($request->request->getString('email'));
                $supplier->setPhone($request->request->getString('phone'));
                $entityManager->persist($supplier);
                $entityManager->flush();
                $this->addFlash('success', 'Supplier added.');
            } catch (\InvalidArgumentException|UniqueConstraintViolationException $exception) {
                $this->addFlash('error', $exception instanceof UniqueConstraintViolationException ? 'A supplier with that name already exists.' : $exception->getMessage());
            }
            return $this->redirectToRoute('admin_suppliers');
        }

        return $this->render('admin/suppliers.html.twig', [
            'suppliers' => $entityManager->getRepository(Supplier::class)->findBy([], ['name' => 'ASC']),
        ]);
    }

    #[Route('/admin/dishes', name: 'admin_dishes', methods: ['GET', 'POST'])]
    public function dishes(Request $request, EntityManagerInterface $entityManager, UnitConverter $unitConverter, MoneyParser $moneyParser): Response
    {
        if ($request->isMethod('POST')) {
            if (!$this->validToken($request, 'dish_create')) {
                throw $this->createAccessDeniedException('Invalid form token.');
            }
            try {
                $name = $request->request->getString('name');
                $recipe = new Recipe($name, 1_000, Unit::PIECE);
                $this->addRecipeComponents($recipe, $request, $entityManager, $unitConverter);
                $dish = new Dish($name, $recipe, $moneyParser->toCents($request->request->getString('price')));
                $dish->setDescription($request->request->getString('description'));
                $entityManager->persist($recipe);
                $entityManager->persist($dish);
                $entityManager->flush();
                $this->addFlash('success', 'Dish and recipe added.');
            } catch (\InvalidArgumentException|\DomainException|UniqueConstraintViolationException $exception) {
                $this->addFlash('error', $exception instanceof UniqueConstraintViolationException ? 'A dish with that name already exists.' : $exception->getMessage());
            }
            return $this->redirectToRoute('admin_dishes');
        }

        return $this->render('admin/dishes.html.twig', [
            'dishes' => $entityManager->getRepository(Dish::class)->findBy([], ['name' => 'ASC']),
            'ingredients' => $entityManager->getRepository(Ingredient::class)->findBy(['active' => true], ['name' => 'ASC']),
            'preparations' => $entityManager->getRepository(Preparation::class)->findBy(['active' => true], ['name' => 'ASC']),
        ]);
    }

    #[Route('/admin/preparations', name: 'admin_preparations', methods: ['GET', 'POST'])]
    public function preparations(Request $request, EntityManagerInterface $entityManager, UnitConverter $unitConverter): Response
    {
        if ($request->isMethod('POST')) {
            if (!$this->validToken($request, 'preparation_create')) {
                throw $this->createAccessDeniedException('Invalid form token.');
            }
            try {
                $name = $request->request->getString('name');
                $unit = Unit::tryFrom($request->request->getString('yield_unit'));
                if ($unit === null || $unit !== $unit->baseUnit()) {
                    throw new \InvalidArgumentException('Choose a supported canonical unit.');
                }
                $yield = $unitConverter->toBaseMilli($request->request->getString('yield_quantity'), $unit, $unit);
                $recipe = new Recipe($name, $yield, $unit);
                $this->addRecipeComponents($recipe, $request, $entityManager, $unitConverter);
                $preparation = new Preparation($name, $recipe);
                $entityManager->persist($recipe);
                $entityManager->persist($preparation);
                $entityManager->flush();
                $this->addFlash('success', 'Preparation and recipe added.');
            } catch (\InvalidArgumentException|\DomainException|UniqueConstraintViolationException $exception) {
                $this->addFlash('error', $exception instanceof UniqueConstraintViolationException ? 'A preparation with that name already exists.' : $exception->getMessage());
            }
            return $this->redirectToRoute('admin_preparations');
        }

        return $this->render('admin/preparations.html.twig', [
            'preparations' => $entityManager->getRepository(Preparation::class)->findBy([], ['name' => 'ASC']),
            'ingredients' => $entityManager->getRepository(Ingredient::class)->findBy(['active' => true], ['name' => 'ASC']),
            'available_preparations' => $entityManager->getRepository(Preparation::class)->findBy(['active' => true], ['name' => 'ASC']),
            'units' => [Unit::GRAM, Unit::MILLILITRE, Unit::PIECE],
        ]);
    }

    #[Route('/admin/purchases', name: 'admin_purchases', methods: ['GET', 'POST'])]
    public function purchases(Request $request, EntityManagerInterface $entityManager, PurchasingService $purchasingService, UnitConverter $unitConverter, MoneyParser $moneyParser): Response
    {
        if ($request->isMethod('POST')) {
            if (!$this->validToken($request, 'purchase_create')) {
                throw $this->createAccessDeniedException('Invalid form token.');
            }
            try {
                $supplierId = filter_var($request->request->get('supplier_id'), FILTER_VALIDATE_INT);
                $supplier = $supplierId ? $entityManager->getRepository(Supplier::class)->find($supplierId) : null;
                if (!$supplier instanceof Supplier) {
                    throw new \InvalidArgumentException('Choose a valid supplier.');
                }
                $purchase = new Purchase($supplier, $request->request->getString('supplier_reference'));
                $quantities = $request->request->all('quantity');
                $costs = $request->request->all('line_cost');
                foreach ($quantities as $ingredientId => $amount) {
                    if (!is_string($amount) || trim($amount) === '') {
                        continue;
                    }
                    $ingredient = ctype_digit((string) $ingredientId)
                        ? $entityManager->getRepository(Ingredient::class)->find((int) $ingredientId)
                        : null;
                    if (!$ingredient instanceof Ingredient || !$ingredient->isActive()) {
                        throw new \InvalidArgumentException('Purchase contains an invalid ingredient.');
                    }
                    $quantityMilli = $unitConverter->toBaseMilli($amount, $ingredient->getBaseUnit(), $ingredient->getBaseUnit());
                    $costText = $costs[$ingredientId] ?? null;
                    if (!is_string($costText)) {
                        throw new \InvalidArgumentException('Enter a cost for every purchased ingredient.');
                    }
                    $purchase->addLine(new PurchaseLine($ingredient, $quantityMilli, $moneyParser->toCents($costText)));
                }
                $purchasingService->receive($purchase);
                $this->addFlash('success', 'Purchase received and stock updated.');
            } catch (\InvalidArgumentException|\DomainException|UniqueConstraintViolationException $exception) {
                $this->addFlash('error', $exception->getMessage());
            }
            return $this->redirectToRoute('admin_purchases');
        }

        return $this->render('admin/purchases.html.twig', [
            'suppliers' => $entityManager->getRepository(Supplier::class)->findBy(['active' => true], ['name' => 'ASC']),
            'ingredients' => $entityManager->getRepository(Ingredient::class)->findBy(['active' => true], ['name' => 'ASC']),
        ]);
    }

    private function addRecipeComponents(Recipe $recipe, Request $request, EntityManagerInterface $entityManager, UnitConverter $unitConverter): void
    {
        $added = 0;
        foreach ($request->request->all('ingredient_quantity') as $id => $amount) {
            if (!is_string($amount) || trim($amount) === '') {
                continue;
            }
            $ingredient = ctype_digit((string) $id) ? $entityManager->getRepository(Ingredient::class)->find((int) $id) : null;
            if (!$ingredient instanceof Ingredient || !$ingredient->isActive()) {
                throw new \InvalidArgumentException('Recipe contains an invalid ingredient.');
            }
            $quantity = $unitConverter->toBaseMilli($amount, $ingredient->getBaseUnit(), $ingredient->getBaseUnit());
            $recipe->addComponent(RecipeComponent::ingredient($ingredient, $quantity));
            ++$added;
        }

        foreach ($request->request->all('preparation_quantity') as $id => $amount) {
            if (!is_string($amount) || trim($amount) === '') {
                continue;
            }
            $preparation = ctype_digit((string) $id) ? $entityManager->getRepository(Preparation::class)->find((int) $id) : null;
            if (!$preparation instanceof Preparation || !$preparation->isActive()) {
                throw new \InvalidArgumentException('Recipe contains an invalid preparation.');
            }
            $unit = $preparation->getRecipe()->getYieldUnit();
            $quantity = $unitConverter->toBaseMilli($amount, $unit, $unit);
            $recipe->addComponent(RecipeComponent::preparation($preparation, $quantity));
            ++$added;
        }

        if ($added === 0) {
            throw new \InvalidArgumentException('Add at least one ingredient or preparation to the recipe.');
        }
    }

    private function validToken(Request $request, string $tokenId): bool
    {
        $token = $request->request->get('_token');
        return is_string($token) && $this->csrfTokenManager->isTokenValid(new CsrfToken($tokenId, $token));
    }
}
