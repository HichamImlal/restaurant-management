<?php

namespace App\Entity;

use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
#[ORM\Table(name: 'menu')]
class Menu
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column(length: 160, unique: true)]
    private string $name;

    #[ORM\Column(type: 'bigint')]
    private string $priceCents;

    /** @var Collection<int, MenuSection> */
    #[ORM\OneToMany(mappedBy: 'menu', targetEntity: MenuSection::class, cascade: ['persist'], orphanRemoval: true)]
    private Collection $sections;

    #[ORM\Column(options: ['default' => true])]
    private bool $active = true;

    public function __construct(string $name, int $priceCents)
    {
        $this->rename($name);
        $this->changePrice($priceCents);
        $this->sections = new ArrayCollection();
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
        $name = trim($name);
        if ($name === '' || strlen($name) > 160) {
            throw new \InvalidArgumentException('Menu name must contain between 1 and 160 bytes.');
        }
        $this->name = $name;
    }

    public function getPriceCents(): int
    {
        return (int) $this->priceCents;
    }

    public function changePrice(int $priceCents): void
    {
        if ($priceCents < 0) {
            throw new \InvalidArgumentException('Menu price cannot be negative.');
        }
        $this->priceCents = (string) $priceCents;
    }

    public function addSection(MenuSection $section): void
    {
        if (!$this->sections->contains($section)) {
            $section->attachTo($this);
            $this->sections->add($section);
        }
    }

    /** @return Collection<int, MenuSection> */
    public function getSections(): Collection
    {
        return $this->sections;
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
