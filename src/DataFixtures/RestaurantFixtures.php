<?php

namespace App\DataFixtures;

use App\Domain\Inventory\StockMovementType;
use App\Domain\Purchasing\PurchasingService;
use App\Domain\Quantity\Unit;
use App\Domain\Security\StaffRole;
use App\Entity\Dish;
use App\Entity\Ingredient;
use App\Entity\Menu;
use App\Entity\MenuChoice;
use App\Entity\MenuSection;
use App\Entity\Preparation;
use App\Entity\Purchase;
use App\Entity\PurchaseLine;
use App\Entity\Recipe;
use App\Entity\RecipeComponent;
use App\Entity\Supplier;
use App\Entity\User;
use Doctrine\Bundle\FixturesBundle\Fixture;
use Doctrine\Persistence\ObjectManager;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

final class RestaurantFixtures extends Fixture
{
    public function __construct(
        private readonly UserPasswordHasherInterface $passwordHasher,
        private readonly PurchasingService $purchasingService,
    ) {
    }

    public function load(ObjectManager $manager): void
    {
        // The install command uses --append. This guard makes repeated installs safe.
        if ($manager->getRepository(User::class)->findOneBy(['email' => 'manager@example.test']) !== null) {
            return;
        }

        $password = $_ENV['DEMO_PASSWORD'] ?? $_SERVER['DEMO_PASSWORD'] ?? getenv('DEMO_PASSWORD');
        if (!is_string($password) || trim($password) === '') {
            throw new \RuntimeException('Set DEMO_PASSWORD before loading the demo fixtures.');
        }

        $suppliers = [];
        foreach ([
            'Atlas Fruits & Légumes',
            'Boucherie Al Amal',
            'Poissonnerie du Port',
            'Épicerie du Marché',
        ] as $supplierIndex => $name) {
            $supplier = new Supplier($name);
            $supplier->setEmail(sprintf('supplier%d@example.test', $supplierIndex + 1));
            $manager->persist($supplier);
            $suppliers[] = $supplier;
        }

        $ingredientNames = [
            Unit::GRAM->value => [
                'Tomates', 'Oignons rouges', 'Oignons jaunes', 'Ail', 'Pommes de terre',
                'Carottes', 'Courgettes', 'Aubergines', 'Poivrons', 'Laitue', 'Épinards',
                'Poulet', 'Bœuf haché', 'Agneau', 'Saumon', 'Cabillaud', 'Farine', 'Semoule',
                'Riz', 'Lentilles', 'Pois chiches secs', 'Beurre', 'Parmesan', 'Mozzarella',
                'Cheddar', 'Pain', 'Olives', 'Gingembre', 'Persil', 'Coriandre',
            ],
            Unit::MILLILITRE->value => [
                'Huile d’olive', 'Vinaigre de cidre', 'Lait', 'Crème fraîche', 'Bouillon de légumes',
                'Jus de citron', 'Sauce soja', 'Eau de fleur d’oranger', 'Miel liquide', 'Coulis de tomate',
            ],
            Unit::PIECE->value => [
                'Œufs', 'Pains pita', 'Pains burger', 'Pommes', 'Poires', 'Oranges', 'Avocats',
                'Citrons', 'Piments frais', 'Feuilles de brick',
            ],
        ];

        /** @var array<string, Ingredient> $ingredients */
        $ingredients = [];
        $supplierPurchases = [];
        $index = 0;
        foreach ($ingredientNames as $unitValue => $names) {
            $unit = Unit::from($unitValue);
            foreach ($names as $name) {
                $ingredient = new Ingredient($name, $unit, $unit === Unit::PIECE ? 12_000 : 1_500_000);
                $manager->persist($ingredient);
                $ingredients[$name] = $ingredient;

                $supplierIndex = $index % count($suppliers);
                $supplierPurchases[$supplierIndex] ??= new Purchase($suppliers[$supplierIndex], 'DEMO-'.($supplierIndex + 1));
                $quantityMilli = match ($unit) {
                    Unit::GRAM => 4_000_000,
                    Unit::MILLILITRE => 3_000_000,
                    Unit::PIECE => 40_000,
                    default => throw new \LogicException('Fixtures require canonical ingredient units.'),
                };
                $costCents = match ($unit) {
                    Unit::GRAM => 2_500 + (($index % 5) * 500),
                    Unit::MILLILITRE => 1_800 + (($index % 4) * 400),
                    Unit::PIECE => 1_200 + (($index % 3) * 300),
                    default => 0,
                };
                $supplierPurchases[$supplierIndex]->addLine(new PurchaseLine($ingredient, $quantityMilli, $costCents));
                ++$index;
            }
        }
        $manager->flush();

        foreach ($supplierPurchases as $purchase) {
            $this->purchasingService->receive($purchase);
        }

        $sauceRecipe = new Recipe('Sauce tomate maison', 1_000_000, Unit::GRAM);
        $sauceRecipe->addComponent(RecipeComponent::ingredient($ingredients['Tomates'], 800_000));
        $sauceRecipe->addComponent(RecipeComponent::ingredient($ingredients['Oignons jaunes'], 100_000));
        $sauceRecipe->addComponent(RecipeComponent::ingredient($ingredients['Ail'], 20_000));
        $sauceRecipe->addComponent(RecipeComponent::ingredient($ingredients['Huile d’olive'], 80_000));
        $tomatoSauce = new Preparation('Sauce tomate maison', $sauceRecipe);
        $manager->persist($sauceRecipe);
        $manager->persist($tomatoSauce);

        $dressingRecipe = new Recipe('Vinaigrette citronnée', 500_000, Unit::MILLILITRE);
        $dressingRecipe->addComponent(RecipeComponent::ingredient($ingredients['Huile d’olive'], 350_000));
        $dressingRecipe->addComponent(RecipeComponent::ingredient($ingredients['Jus de citron'], 100_000));
        $dressingRecipe->addComponent(RecipeComponent::ingredient($ingredients['Vinaigre de cidre'], 50_000));
        $dressing = new Preparation('Vinaigrette citronnée', $dressingRecipe);
        $manager->persist($dressingRecipe);
        $manager->persist($dressing);

        $dishes = [];
        $dishData = [
            ['Soupe de légumes', 4500, [['Carottes', 90_000], ['Pommes de terre', 100_000], ['Bouillon de légumes', 200_000]]],
            ['Salade marocaine', 5500, [['Tomates', 120_000], ['Oignons rouges', 25_000], ['Olives', 20_000], ['prep:dressing', 20_000]]],
            ['Salade César au poulet', 7800, [['Laitue', 100_000], ['Poulet', 120_000], ['Parmesan', 20_000], ['Pain', 30_000], ['prep:dressing', 15_000]]],
            ['Carottes au cumin', 4200, [['Carottes', 130_000], ['Huile d’olive', 8_000], ['Coriandre', 5_000]]],
            ['Brick à l’œuf', 5000, [['Œufs', 1_000], ['Feuilles de brick', 2_000], ['Persil', 5_000]]],
            ['Tajine de poulet au citron', 12500, [['Poulet', 220_000], ['Citrons', 1_000], ['Olives', 25_000], ['Oignons jaunes', 50_000]]],
            ['Tajine d’agneau aux légumes', 14500, [['Agneau', 200_000], ['Carottes', 60_000], ['Courgettes', 60_000], ['Pommes de terre', 80_000]]],
            ['Couscous aux légumes', 11000, [['Semoule', 140_000], ['Carottes', 50_000], ['Courgettes', 50_000], ['Pois chiches secs', 35_000], ['Bouillon de légumes', 100_000]]],
            ['Couscous royal', 16500, [['Semoule', 150_000], ['Agneau', 100_000], ['Poulet', 100_000], ['Pois chiches secs', 30_000]]],
            ['Pâtes à la sauce tomate', 8500, [['Farine', 120_000], ['prep:tomato', 100_000], ['Parmesan', 15_000]]],
            ['Aubergines gratinées', 9000, [['Aubergines', 180_000], ['prep:tomato', 100_000], ['Mozzarella', 50_000]]],
            ['Burger de bœuf', 11500, [['Bœuf haché', 160_000], ['Pains burger', 1_000], ['Cheddar', 25_000], ['Laitue', 20_000]]],
            ['Burger végétarien', 9800, [['Pois chiches secs', 100_000], ['Pains burger', 1_000], ['Laitue', 20_000], ['Avocats', 1_000]]],
            ['Poisson grillé et riz', 13800, [['Cabillaud', 180_000], ['Riz', 100_000], ['Jus de citron', 10_000]]],
            ['Saumon rôti aux épinards', 15500, [['Saumon', 170_000], ['Épinards', 100_000], ['Crème fraîche', 30_000]]],
            ['Riz aux légumes', 7500, [['Riz', 120_000], ['Poivrons', 40_000], ['Courgettes', 40_000], ['Oignons jaunes', 20_000]]],
            ['Lentilles mijotées', 7200, [['Lentilles', 130_000], ['Carottes', 40_000], ['Oignons jaunes', 25_000], ['Coulis de tomate', 40_000]]],
            ['Poulet aux olives', 12800, [['Poulet', 200_000], ['Olives', 35_000], ['Oignons jaunes', 40_000], ['Huile d’olive', 8_000]]],
            ['Tarte aux pommes', 6000, [['Farine', 80_000], ['Beurre', 30_000], ['Pommes', 1_000], ['Œufs', 1_000]]],
            ['Salade de fruits de saison', 5200, [['Pommes', 1_000], ['Poires', 1_000], ['Oranges', 1_000], ['Miel liquide', 10_000]]],
        ];

        foreach ($dishData as [$name, $priceCents, $components]) {
            $recipe = new Recipe($name, 1_000, Unit::PIECE);
            foreach ($components as [$componentName, $quantity]) {
                $component = match ($componentName) {
                    'prep:tomato' => RecipeComponent::preparation($tomatoSauce, $quantity),
                    'prep:dressing' => RecipeComponent::preparation($dressing, $quantity),
                    default => RecipeComponent::ingredient($ingredients[$componentName], $quantity),
                };
                $recipe->addComponent($component);
            }
            $dish = new Dish($name, $recipe, $priceCents);
            $dish->setDescription('Préparé sur place avec des ingrédients frais du marché.');
            $manager->persist($recipe);
            $manager->persist($dish);
            $dishes[] = $dish;
        }

        $menu = new Menu('Menu découverte', 24900);
        foreach ([
            ['Entrée', [$dishes[0], $dishes[1], $dishes[2], $dishes[3], $dishes[4]]],
            ['Plat', [$dishes[5], $dishes[6], $dishes[7], $dishes[8], $dishes[9], $dishes[10], $dishes[13]]],
            ['Dessert', [$dishes[18], $dishes[19]]],
        ] as $position => [$sectionName, $choices]) {
            $section = new MenuSection($sectionName, 1, 1, $position);
            foreach ($choices as $dish) {
                $section->addChoice(new MenuChoice($dish));
            }
            $menu->addSection($section);
        }
        $manager->persist($menu);

        $rolesByEmail = [
            'manager@example.test' => [StaffRole::MANAGER],
            'server@example.test' => [StaffRole::SERVER],
            'kitchen@example.test' => [StaffRole::KITCHEN],
        ];
        foreach ($rolesByEmail as $email => $roles) {
            $user = new User($email, 'pending-hash', $roles);
            $user->setPasswordHash($this->passwordHasher->hashPassword($user, $password));
            $manager->persist($user);
        }

        $manager->flush();
    }
}
