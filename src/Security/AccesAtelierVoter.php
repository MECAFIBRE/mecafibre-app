<?php

namespace App\Security;

use App\Service\Tablette;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Authorization\AccessDecisionManagerInterface;
use Symfony\Component\Security\Core\Authorization\Voter\Vote;
use Symfony\Component\Security\Core\Authorization\Voter\Voter;

/** Les tickets de l'atelier s'ouvrent avec un compte, ou depuis la tablette activée. */
class AccesAtelierVoter extends Voter
{
    public const ACCES = 'ACCES_ATELIER';

    public function __construct(
        private readonly Tablette $tablette,
        private readonly RequestStack $requetes,
        private readonly AccessDecisionManagerInterface $decisions,
    ) {
    }

    protected function supports(string $attribute, mixed $subject): bool
    {
        return self::ACCES === $attribute;
    }

    protected function voteOnAttribute(string $attribute, mixed $subject, TokenInterface $token, ?Vote $vote = null): bool
    {
        $requete = $this->requetes->getMainRequest();

        return ($requete && $this->tablette->estReconnue($requete)) || $this->decisions->decide($token, ['ROLE_ATELIER']);
    }
}
