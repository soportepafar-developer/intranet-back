<?php

namespace App\Entity;

use App\Repository\UserRepository;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Security\Core\User\UserInterface;
use Symfony\Component\Validator\Constraints as Assert;

use Symfony\Bridge\Doctrine\Validator\Constraints\UniqueEntity;

/**
 * @ORM\Entity(repositoryClass=UserRepository::class)
 * @ORM\Table(name="`user`", indexes={
 *     @ORM\Index(name="idx_user_deleted_at", columns={"deleted_at"})
 * })
 * @UniqueEntity(fields={"email"}, message="This email is already registered.")
 */
class User implements UserInterface
{
    public const ROLE_USER = 'ROLE_USER';
    public const ROLE_LOGISTICS = 'ROLE_LOGISTICS';
    public const ROLE_SOLICITUDES = 'ROLE_SOLICITUDES';
    public const ROLE_ADMIN = 'ROLE_ADMIN';
    public const ROLE_SUPER_ADMIN = 'ROLE_SUPER_ADMIN';

    public const BASE_ROLES = [
        self::ROLE_USER,
        self::ROLE_ADMIN,
        self::ROLE_SUPER_ADMIN,
    ];

    public const MODULE_ROLES = [
        self::ROLE_LOGISTICS,
        self::ROLE_SOLICITUDES,
    ];

    public const ALLOWED_ROLES = [
        self::ROLE_USER,
        self::ROLE_LOGISTICS,
        self::ROLE_SOLICITUDES,
        self::ROLE_ADMIN,
        self::ROLE_SUPER_ADMIN,
    ];

    /**
     * @ORM\Id
     * @ORM\GeneratedValue
     * @ORM\Column(type="integer")
     */
    private $id;

    /**
     * @ORM\Column(type="string", length=180, unique=true)
     * @Assert\NotBlank(message="Email is required")
     * @Assert\Email(message="The email '{{ value }}' is not a valid email.")
     * @Assert\Length(max=180, maxMessage="The email cannot be longer than {{ limit }} characters")
     */
    private $email;

    /**
     * @ORM\Column(type="string", length=100)
     * @Assert\NotBlank(message="First name is required")
     * @Assert\Length(max=100, maxMessage="First name cannot be longer than {{ limit }} characters")
     */
    private $name;
    /**
     * @ORM\Column(type="string", length=100)
     * @Assert\NotBlank(message="Last name is required")
     * @Assert\Length(max=100, maxMessage="Last name cannot be longer than {{ limit }} characters")
     */
    private $surname;

    /**
     * @ORM\Column(type="json")
     */
    private $roles = [];

    /**
     * @var string The hashed password
     * @ORM\Column(type="string")
     */
    private $password;

    /**
     * @ORM\Column(type="datetime", nullable=true)
     */
    private $deletedAt;

    /**
     * @ORM\Column(type="boolean")
     */
    private $mustChangePassword = false;

    public function getId(): ?int
    {
        return $this->id;
    }

    /**
     * A visual identifier that represents this user.
     *
     * @see UserInterface
     */
    public function getUsername(): string
    {
        return (string) $this->email;
    }

    /**
     * @see UserInterface
     */

    public function getEmail(): ?string
    {
        return $this->email;
    }

    public function setEmail(string $email): self
    {
        $this->email = $email;

        return $this;
    }

    public function getName(): string
    {
        return $this->name;
    }

    public function setName(string $name): self
    {
        $this->name = $name;
        return $this;
    }

    public function getSurname(): string
    {
        return $this->surname;
    }

    public function setSurname(string $surname): self
    {
        $this->surname = $surname;
        return $this;
    }

    /**
     * @see UserInterface
     */
    public function getRoles(): array
    {
        $roles = $this->roles;
        // guarantee every user at least has ROLE_USER if no other roles are assigned
        if (empty($roles)) {
            $roles[] = 'ROLE_USER';
        }

        return array_unique($roles);
    }

    public function setRoles(array $roles): self
    {
        $this->roles = $roles;

        return $this;
    }

    /**
     * Validates and normalizes incoming roles into a clean canonical list.
     *
     * @throws \InvalidArgumentException When an unknown role is provided
     */
    public static function normalizeRoles(array $incomingRoles): array
    {
        $clean = [];
        foreach ($incomingRoles as $role) {
            if (!is_string($role)) {
                throw new \InvalidArgumentException('Cada rol debe ser una cadena de texto válida.');
            }
            $trimmed = trim($role);
            if ($trimmed === '') {
                continue;
            }
            if (!in_array($trimmed, self::ALLOWED_ROLES, true)) {
                throw new \InvalidArgumentException('Rol inválido: ' . $trimmed);
            }
            $clean[] = $trimmed;
        }

        $clean = array_values(array_unique($clean));

        if (in_array(self::ROLE_SUPER_ADMIN, $clean, true)) {
            return [self::ROLE_SUPER_ADMIN];
        }

        if (in_array(self::ROLE_ADMIN, $clean, true)) {
            return [self::ROLE_ADMIN];
        }

        $moduleRoles = [];
        foreach (self::MODULE_ROLES as $moduleRole) {
            if (in_array($moduleRole, $clean, true)) {
                $moduleRoles[] = $moduleRole;
            }
        }

        if (!empty($moduleRoles)) {
            return $moduleRoles;
        }

        return [self::ROLE_USER];
    }

    /**
     * Returns user roles safe for display, hiding ROLE_SUPER_ADMIN from non-admins.
     */
    public function getVisibleRoles(bool $hasAdminAccess): array
    {
        $roles = $this->getRoles();
        if ($hasAdminAccess) {
            return array_values($roles);
        }

        $visible = [];
        foreach ($roles as $role) {
            $visible[] = $role === self::ROLE_SUPER_ADMIN ? self::ROLE_ADMIN : $role;
        }

        return array_values(array_unique($visible));
    }

    /**
     * Picks the highest-priority role from a role list (defaults to the user's own roles).
     */
    public function getPrimaryRole(?array $roles = null): string
    {
        $list = $roles !== null ? $roles : $this->getRoles();
        $priority = [
            self::ROLE_SUPER_ADMIN,
            self::ROLE_ADMIN,
            self::ROLE_LOGISTICS,
            self::ROLE_SOLICITUDES,
            self::ROLE_USER,
        ];

        foreach ($priority as $candidate) {
            if (in_array($candidate, $list, true)) {
                return $candidate;
            }
        }

        return count($list) > 0 ? (string) $list[0] : self::ROLE_USER;
    }

    /**
     * @see UserInterface
     */
    public function getPassword(): string
    {
        return $this->password;
    }

    public function setPassword(string $password): self
    {
        $this->password = $password;

        return $this;
    }

    /**
     * Returning a salt is only needed, if you are not using a modern
     * hashing algorithm (e.g. bcrypt or sodium) in your security.yaml.
     *
     * @see UserInterface
     */
    public function getSalt(): ?string
    {
        return null;
    }

    /**
     * @see UserInterface
     */
    public function eraseCredentials()
    {
        // If you store any temporary, sensitive data on the user, clear it here
        // $this->plainPassword = null;
    }

    public function getDisplayName(): string
    {
        return trim($this->name . ' ' . $this->surname);
    }


    public function getDeletedAt(): ?\DateTimeInterface
    {
        return $this->deletedAt;
    }

    public function setDeletedAt(?\DateTimeInterface $deletedAt): self
    {
        $this->deletedAt = $deletedAt;

        return $this;
    }

    public function isActive(): bool
    {
        return $this->deletedAt === null;
    }

    public function getMustChangePassword(): bool
    {
        return $this->mustChangePassword;
    }

    public function setMustChangePassword(bool $mustChangePassword): self
    {
        $this->mustChangePassword = $mustChangePassword;
        return $this;
    }
}
