<?php

namespace App\Dto;

use App\Entity\User;
use Symfony\Component\Validator\Constraints as Assert;

//Receives and validates the json
class UserUpdate
{
    public static function fromArray(array $data): self
    {
        $dto = new self();
        $dto->email = $data['email'] ?? null;
        $dto->name = $data['name'] ?? null;
        $dto->surname = $data['surname'] ?? null;
        if (array_key_exists('roles', $data)) {
            $dto->roles = $data['roles'];
        } elseif (array_key_exists('role', $data)) {
            $dto->roles = is_string($data['role']) ? [$data['role']] : $data['role'];
        }
        $dto->password = $data['password'] ?? null;
        return $dto;
    }

    /** @Assert\Email */
    public $email;

    /** @Assert\Type("array") */
    public $roles;

    /** @Assert\Type("string") */
    public $name;

    /** @Assert\Type("string") */
    public $surname;

    /**
     * @Assert\Length(
     *      min=6,
     *      minMessage="Password must be at least {{ limit }} characters"
     * )
     */
    public $password;

    public function updateEntity($user, $encoder, $canChangeRoles, bool $isSelfUpdate, array $providedFields = []): void
    {
        if (in_array('email', $providedFields) && $this->email !== null) {
            $user->setEmail($this->email);
        }

        if (in_array('password', $providedFields) && !empty($this->password)) {
            if ($encoder->isPasswordValid($user, $this->password)) {
                throw new \InvalidArgumentException('La nueva contraseña no puede ser igual a la anterior.');
            }
            $user->setPassword($encoder->encodePassword($user, $this->password));
            $user->setMustChangePassword(!$isSelfUpdate);
        }

        if (in_array('name', $providedFields)) {
            $user->setName($this->name);
        }

        if (in_array('surname', $providedFields)) {
            $user->setSurname($this->surname);
        }

        if ((in_array('roles', $providedFields) || in_array('role', $providedFields)) && $this->roles !== null && $canChangeRoles) {
            $user->setRoles(User::normalizeRoles($this->roles));
        }
    }
}
