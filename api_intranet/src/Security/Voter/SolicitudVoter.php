<?php

namespace App\Security\Voter;

use App\Entity\Solicitud;
use App\Entity\User;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Authorization\Voter\Voter;
use Symfony\Component\Security\Core\Security;

class SolicitudVoter extends Voter
{
    public const VIEW = 'SOLICITUD_VIEW';
    public const MANAGE = 'SOLICITUD_MANAGE';
    public const RESPOND = 'SOLICITUD_RESPOND';
    public const DOWNLOAD_ADJUNTO = 'SOLICITUD_DOWNLOAD_ADJUNTO';

    private Security $security;

    public function __construct(Security $security)
    {
        $this->security = $security;
    }

    protected function supports(string $attribute, $subject): bool
    {
        if (!in_array($attribute, [self::VIEW, self::MANAGE, self::RESPOND, self::DOWNLOAD_ADJUNTO], true)) {
            return false;
        }

        return $subject === null || $subject instanceof Solicitud;
    }

    protected function voteOnAttribute(string $attribute, $subject, TokenInterface $token): bool
    {
        $user = $token->getUser();

        if (!$user instanceof User || !$user->isActive()) {
            return false;
        }

        return $this->security->isGranted(User::ROLE_SOLICITUDES);
    }
}
