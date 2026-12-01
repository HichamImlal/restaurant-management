<?php

namespace App\Entity;

use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Validator\Constraints as Assert;

#[ORM\Entity]
#[ORM\Table(name: 'supplier')]
class Supplier
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column(length: 160, unique: true)]
    #[Assert\NotBlank]
    #[Assert\Length(max: 160)]
    private string $name;

    #[ORM\Column(length: 254, nullable: true)]
    #[Assert\Email]
    private ?string $email = null;

    #[ORM\Column(length: 32, nullable: true)]
    private ?string $phone = null;

    #[ORM\Column(options: ['default' => true])]
    private bool $active = true;

    public function __construct(string $name)
    {
        $this->rename($name);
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
        $characterCount = preg_match_all('/./us', $name);
        if ($name === '' || $characterCount === false || $characterCount > 160) {
            throw new \InvalidArgumentException('Supplier name must contain between 1 and 160 characters.');
        }
        $this->name = $name;
    }

    public function getEmail(): ?string
    {
        return $this->email;
    }

    public function setEmail(?string $email): void
    {
        $email = $email === null ? null : trim($email);
        if ($email === '') {
            $email = null;
        }
        if ($email !== null && filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
            throw new \InvalidArgumentException('Supplier email address is invalid.');
        }
        $this->email = $email;
    }

    public function getPhone(): ?string
    {
        return $this->phone;
    }

    public function setPhone(?string $phone): void
    {
        $phone = $phone === null ? null : trim($phone);
        if ($phone !== null && strlen($phone) > 32) {
            throw new \InvalidArgumentException('Supplier phone number is too long.');
        }
        $this->phone = $phone === '' ? null : $phone;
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
