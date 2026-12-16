<?php

namespace App\State;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProviderInterface;
use App\Account\AccountContext;
use App\Entity\Parametres;
use App\Entity\User;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\SecurityBundle\Security;

/**
 * Une ligne de paramètres par utilisateur, d'id public 1. Une ligne par défaut non persistée est renvoyée
 * tant que l'utilisateur n'a rien enregistré ; elle est insérée par le premier PUT.
 */
final class ParametresProvider implements ProviderInterface
{
    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly Security $security,
        private readonly AccountContext $account,
    ) {
    }

    public function provide(Operation $operation, array $uriVariables = [], array $context = []): ?Parametres
    {
        $user = $this->security->getUser();
        if (!$user instanceof User || 1 !== (int) ($uriVariables['id'] ?? 0)) {
            return null;
        }

        $user = $this->account->ownerFor($user);

        return $this->em->getRepository(Parametres::class)->findOneBy(['user' => $user]) ?? new Parametres($user);
    }
}
