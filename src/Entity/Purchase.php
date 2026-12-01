<?php

namespace App\Entity;

use App\Domain\Purchasing\PurchaseStatus;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
#[ORM\Table(name: 'purchase')]
class Purchase
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne(targetEntity: Supplier::class)]
    #[ORM\JoinColumn(nullable: false, onDelete: 'RESTRICT')]
    private Supplier $supplier;

    #[ORM\Column(length: 80, nullable: true)]
    private ?string $supplierReference = null;

    #[ORM\Column(type: 'datetime_immutable')]
    private \DateTimeImmutable $createdAt;

    #[ORM\Column(type: 'datetime_immutable', nullable: true)]
    private ?\DateTimeImmutable $receivedAt = null;

    #[ORM\Column(enumType: PurchaseStatus::class, length: 16)]
    private PurchaseStatus $status = PurchaseStatus::DRAFT;

    /** @var Collection<int, PurchaseLine> */
    #[ORM\OneToMany(mappedBy: 'purchase', targetEntity: PurchaseLine::class, cascade: ['persist'], orphanRemoval: true)]
    private Collection $lines;

    public function __construct(Supplier $supplier, ?string $supplierReference = null)
    {
        if (!$supplier->isActive()) {
            throw new \InvalidArgumentException('A purchase cannot be opened for an inactive supplier.');
        }
        $this->supplier = $supplier;
        $this->setSupplierReference($supplierReference);
        $this->createdAt = new \DateTimeImmutable();
        $this->lines = new ArrayCollection();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getSupplier(): Supplier
    {
        return $this->supplier;
    }

    public function setSupplierReference(?string $reference): void
    {
        $reference = $reference === null ? null : trim($reference);
        if ($reference !== null && strlen($reference) > 80) {
            throw new \InvalidArgumentException('Supplier reference is too long.');
        }
        $this->supplierReference = $reference === '' ? null : $reference;
    }

    public function getSupplierReference(): ?string
    {
        return $this->supplierReference;
    }

    public function getReceivedAt(): \DateTimeImmutable
    {
        if ($this->receivedAt === null) {
            throw new \DomainException('Purchase has not been received yet.');
        }
        return $this->receivedAt;
    }

    public function getCreatedAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function getStatus(): PurchaseStatus
    {
        return $this->status;
    }

    public function markReceived(): void
    {
        if ($this->status !== PurchaseStatus::DRAFT || $this->lines->isEmpty()) {
            throw new \DomainException('Only a draft purchase with at least one line can be received.');
        }
        $this->status = PurchaseStatus::RECEIVED;
        $this->receivedAt = new \DateTimeImmutable();
    }

    public function addLine(PurchaseLine $line): void
    {
        if ($this->status !== PurchaseStatus::DRAFT) {
            throw new \DomainException('Received purchases cannot be changed.');
        }
        if (!$this->lines->contains($line)) {
            $line->attachTo($this);
            $this->lines->add($line);
        }
    }

    /** @return Collection<int, PurchaseLine> */
    public function getLines(): Collection
    {
        return $this->lines;
    }
}
