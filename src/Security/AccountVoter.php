<?php

namespace App\Security;

use App\Account\AccountContext;
use App\Entity\User;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Authorization\Voter\Voter;

/**
 * Droits de l'opérateur invité. `OWNER_ONLY` : réservé au titulaire du compte (facturation, partage,
 * configuration IA, import, compteurs, paramètres). Un opérateur dont l'accès est coupé (propriétaire plus
 * premium) agit sur son propre espace et n'est donc plus restreint.
 *
 * @extends Voter<string, mixed>
 */
final class AccountVoter extends Voter
{
    public const OWNER_ONLY = 'OWNER_ONLY';

    public function __construct(private readonly AccountContext $account)
    {
    }

    protected function supports(string $attribute, mixed $subject): bool
    {
        return self::OWNER_ONLY === $attribute;
    }

    protected function voteOnAttribute(string $attribute, mixed $subject, TokenInterface $token): bool
    {
        $user = $token->getUser();

        return $user instanceof User && !$this->account->isOperator($user);
    }
}
