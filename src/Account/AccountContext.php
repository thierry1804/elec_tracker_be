<?php

namespace App\Account;

use App\Entity\AccountMember;
use App\Entity\User;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Contracts\Service\ResetInterface;

/**
 * Compte effectif : le propriétaire dont un utilisateur manipule les données. Un opérateur actif agit sur le
 * compte du propriétaire tant que celui-ci est premium ; sinon (ou sans appartenance) il agit sur le sien.
 * Mémorisé par requête ; `reset()` le vide (services partagés entre requêtes, tests).
 */
final class AccountContext implements ResetInterface
{
    /** @var array<int, ?AccountMember> */
    private array $memberships = [];

    public function __construct(private readonly EntityManagerInterface $em)
    {
    }

    /** Appartenance active de l'utilisateur comme opérateur, quel que soit le plan du propriétaire. */
    public function membershipFor(User $user): ?AccountMember
    {
        $id = $user->getId();
        if (null === $id) {
            return null;
        }
        if (!\array_key_exists($id, $this->memberships)) {
            $this->memberships[$id] = $this->em->createQuery(
                'SELECT m, o FROM '.AccountMember::class.' m JOIN m.owner o WHERE m.member = :u AND m.status = :s',
            )->setParameters(['u' => $user, 's' => AccountMember::ACTIVE])->getOneOrNullResult();
        }

        return $this->memberships[$id];
    }

    /** Propriétaire effectif : celui de l'opérateur actif si son plan est premium, sinon l'utilisateur lui-même. */
    public function ownerFor(User $user): User
    {
        $membership = $this->membershipFor($user);

        return null !== $membership && $membership->getOwner()->isPremium() ? $membership->getOwner() : $user;
    }

    /** Opérateur effectif : appartenance active ET propriétaire premium. Un accès coupé n'est plus restreint. */
    public function isOperator(User $user): bool
    {
        return $this->ownerFor($user)->getId() !== $user->getId();
    }

    public function reset(): void
    {
        $this->memberships = [];
    }
}
