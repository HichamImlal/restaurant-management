<?php

namespace App\Entity;

use App\Domain\Security\StaffRole;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Security\Core\User\PasswordAuthenticatedUserInterface;
use Symfony\Component\Security\Core\User\UserInterface;
use Symfony\Component\Validator\Constraints as Assert;

#[ORM\Entity]
#[ORM\Table(name: 'staff_user')]
class User implements UserInterface, PasswordAuthenticatedUserInterface
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column(length: 254, unique: true)]
    #[Assert\NotBlank]
    #[Assert\Email]
    private string $email;

    #[ORM\Column(length: 255)]
    private string $passwordHash;

    /** @var list<string> */
    #[ORM\Column(type: 'json')]
    private array $roles = [];

    #[ORM\Column(options: ['default' => true])]
    private bool $active = true;

    /** @param list<StaffRole> $roles */
    public function __construct(string $email, string $passwordHash, array $roles)
    {
        $email = strtolower(trim($email));
        if (filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
            throw new \InvalidArgumentException('Staff email address is invalid.');
        }
        if ($passwordHash === '') {
            throw new \InvalidArgumentException('Password hash is required.');
        }
        $this->email = $email;
        $this->passwordHash = $passwordHash;
        $this->setStaffRoles($roles);
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getUserIdentifier(): string
    {
        return $this->email;
    }

    public function getEmail(): string
    {
        return $this->email;
    }

    public function getPassword(): string
    {
        return $this->passwordHash;
    }

    public function setPasswordHash(string $passwordHash): void
    {
        if ($passwordHash === '') {
            throw new \InvalidArgumentException('Password hash is required.');
        }
        $this->passwordHash = $passwordHash;
    }

    /** @return list<string> */
    public function getRoles(): array
    {
        return array_values(array_unique([...$this->roles, 'ROLE_USER']));
    }

    /** @param list<StaffRole> $roles */
    public function setStaffRoles(array $roles): void
    {
        if ($roles === []) {
            throw new \InvalidArgumentException('A staff account must have at least one role.');
        }
        foreach ($roles as $role) {
            if (!$role instanceof StaffRole) {
                throw new \InvalidArgumentException('Staff roles must use the supported role values.');
            }
        }
        $this->roles = array_values(array_unique(array_map(static fn (StaffRole $role): string => $role->value, $roles)));
    }

    public function hasStaffRole(StaffRole $role): bool
    {
        return in_array($role->value, $this->roles, true);
    }

    public function canCreateOrders(): bool
    {
        return $this->hasStaffRole(StaffRole::SERVER) || $this->hasStaffRole(StaffRole::MANAGER);
    }

    public function eraseCredentials(): void
    {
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
