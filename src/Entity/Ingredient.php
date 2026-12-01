<?php

namespace App\Entity;

use App\Domain\Allergen\AllergenReviewStatus;
use App\Domain\Quantity\Unit;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Validator\Constraints as Assert;

#[ORM\Entity]
#[ORM\Table(name: 'ingredient')]
class Ingredient
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column(length: 120, unique: true)]
    #[Assert\NotBlank]
    #[Assert\Length(max: 120)]
    private string $name;

    #[ORM\Column(enumType: Unit::class, length: 10)]
    private Unit $baseUnit;

    #[ORM\Column(type: 'bigint', options: ['default' => 0])]
    private string $stockMilli = '0';

    #[ORM\Column(type: 'bigint', options: ['default' => 0])]
    private string $reservedMilli = '0';

    #[ORM\Column(type: 'bigint', options: ['default' => 0])]
    private string $reorderThresholdMilli = '0';

    #[ORM\Column(length: 32, nullable: true)]
    private ?string $barcode = null;

    /** @var array<string, mixed>|null */
    #[ORM\Column(type: 'json', nullable: true)]
    private ?array $openFoodFactsData = null;

    #[ORM\Column(type: 'datetime_immutable', nullable: true)]
    private ?\DateTimeImmutable $openFoodFactsFetchedAt = null;

    /** @var list<string>|null */
    #[ORM\Column(type: 'json', nullable: true)]
    private ?array $verifiedAllergens = null;

    #[ORM\Column(enumType: AllergenReviewStatus::class, length: 16)]
    private AllergenReviewStatus $allergenReviewStatus = AllergenReviewStatus::UNKNOWN;

    #[ORM\Column(length: 255, nullable: true)]
    private ?string $allergenReviewSource = null;

    #[ORM\Column(type: 'datetime_immutable', nullable: true)]
    private ?\DateTimeImmutable $allergenReviewedAt = null;

    #[ORM\Column(options: ['default' => true])]
    private bool $active = true;

    public function __construct(string $name, Unit $baseUnit, int $reorderThresholdMilli = 0)
    {
        if (trim($name) === '') {
            throw new \InvalidArgumentException('Ingredient name must not be blank.');
        }
        if ($baseUnit !== $baseUnit->baseUnit()) {
            throw new \InvalidArgumentException('Ingredient base unit must be g, ml, or piece.');
        }
        if ($reorderThresholdMilli < 0) {
            throw new \InvalidArgumentException('Reorder threshold cannot be negative.');
        }

        $this->name = trim($name);
        $this->baseUnit = $baseUnit;
        $this->reorderThresholdMilli = (string) $reorderThresholdMilli;
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getName(): string
    {
        return $this->name;
    }

    public function rename(string $name): void
    {
        if (trim($name) === '') {
            throw new \InvalidArgumentException('Ingredient name must not be blank.');
        }
        $this->name = trim($name);
    }

    public function getBaseUnit(): Unit
    {
        return $this->baseUnit;
    }

    public function getStockMilli(): int
    {
        return (int) $this->stockMilli;
    }

    public function applyStockBalance(int $balanceMilli): void
    {
        if ($balanceMilli < $this->getReservedMilli()) {
            throw new \DomainException('Stock balance cannot be lower than quantities reserved for active orders.');
        }
        $this->stockMilli = (string) $balanceMilli;
    }

    public function getReservedMilli(): int
    {
        return (int) $this->reservedMilli;
    }

    public function getAvailableMilli(): int
    {
        return $this->getStockMilli() - $this->getReservedMilli();
    }

    public function reserve(int $quantityMilli): void
    {
        if ($quantityMilli <= 0) {
            throw new \InvalidArgumentException('Reservation quantity must be positive.');
        }
        if ($this->getAvailableMilli() < $quantityMilli) {
            throw \App\Domain\Inventory\InsufficientStock::forIngredient($this->name, $this->getAvailableMilli(), $quantityMilli);
        }
        if ($this->getReservedMilli() > PHP_INT_MAX - $quantityMilli) {
            throw new \OverflowException('Reserved stock exceeds the supported range.');
        }
        $this->reservedMilli = (string) ($this->getReservedMilli() + $quantityMilli);
    }

    public function release(int $quantityMilli): void
    {
        if ($quantityMilli <= 0 || $this->getReservedMilli() < $quantityMilli) {
            throw new \DomainException('Cannot release more stock than is reserved.');
        }
        $this->reservedMilli = (string) ($this->getReservedMilli() - $quantityMilli);
    }

    public function consumeReserved(int $quantityMilli): void
    {
        if ($quantityMilli <= 0 || $this->getReservedMilli() < $quantityMilli || $this->getStockMilli() < $quantityMilli) {
            throw new \DomainException('Reserved stock is inconsistent with the ingredient balance.');
        }
        $this->reservedMilli = (string) ($this->getReservedMilli() - $quantityMilli);
        $this->stockMilli = (string) ($this->getStockMilli() - $quantityMilli);
    }

    public function getReorderThresholdMilli(): int
    {
        return (int) $this->reorderThresholdMilli;
    }

    public function setReorderThresholdMilli(int $quantityMilli): void
    {
        if ($quantityMilli < 0) {
            throw new \InvalidArgumentException('Reorder threshold cannot be negative.');
        }
        $this->reorderThresholdMilli = (string) $quantityMilli;
    }

    public function getBarcode(): ?string
    {
        return $this->barcode;
    }

    public function setBarcode(?string $barcode): void
    {
        if ($barcode !== null && !preg_match('/^[0-9]{8,14}$/D', $barcode)) {
            throw new \InvalidArgumentException('Barcode must contain 8 to 14 digits.');
        }
        $this->barcode = $barcode;
    }

    /** @return array<string, mixed>|null */
    public function getOpenFoodFactsData(): ?array
    {
        return $this->openFoodFactsData;
    }

    /** @param array<string, mixed>|null $data */
    public function setOpenFoodFactsData(?array $data): void
    {
        $this->openFoodFactsData = $data;
        $this->openFoodFactsFetchedAt = new \DateTimeImmutable();
    }

    public function getOpenFoodFactsFetchedAt(): ?\DateTimeImmutable
    {
        return $this->openFoodFactsFetchedAt;
    }

    /** @return list<string>|null */
    public function getVerifiedAllergens(): ?array
    {
        return $this->verifiedAllergens;
    }

    public function getAllergenReviewStatus(): AllergenReviewStatus
    {
        return $this->allergenReviewStatus;
    }

    public function reviewAllergens(?array $allergens, string $source, AllergenReviewStatus $status): void
    {
        if (trim($source) === '' || strlen($source) > 255 || $status === AllergenReviewStatus::UNKNOWN) {
            throw new \InvalidArgumentException('A review needs a source and a verified or conflict status.');
        }
        if ($status === AllergenReviewStatus::VERIFIED && $allergens === null) {
            throw new \InvalidArgumentException('Verified allergen data must be an explicit list, which may be empty.');
        }

        if ($allergens !== null) {
            foreach ($allergens as $allergen) {
                if (!is_string($allergen) || trim($allergen) === '' || strlen($allergen) > 80) {
                    throw new \InvalidArgumentException('Allergen codes must be non-empty strings.');
                }
            }
            $allergens = array_values(array_unique(array_map('trim', $allergens)));
        }

        $this->verifiedAllergens = $allergens;
        $this->allergenReviewSource = trim($source);
        $this->allergenReviewStatus = $status;
        $this->allergenReviewedAt = new \DateTimeImmutable();
    }

    public function getAllergenReviewSource(): ?string
    {
        return $this->allergenReviewSource;
    }

    public function hasVerifiedAllergenData(): bool
    {
        return $this->allergenReviewStatus === AllergenReviewStatus::VERIFIED;
    }

    public function isActive(): bool
    {
        return $this->active;
    }

    public function deactivate(): void
    {
        $this->active = false;
    }
}
