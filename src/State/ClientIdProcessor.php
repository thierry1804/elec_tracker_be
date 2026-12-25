<?php

namespace App\State;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\Metadata\Post;
use ApiPlatform\Metadata\Put;
use ApiPlatform\State\ProcessorInterface;
use App\Account\AccountContext;
use App\Billing\PlanPolicy;
use App\Compteur\Rattachement;
use App\Entity\Compteur;
use App\Entity\OwnedInterface;
use App\Entity\User;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Symfony\Component\HttpKernel\Exception\UnprocessableEntityHttpException;

/**
 * Identifiants fournis par le client, uniques par utilisateur :
 * 409 si déjà pris (POST), 422 si le corps contredit l'URL (PUT). Le propriétaire est le compte de l'utilisateur connecté (celui de son propriétaire s'il est opérateur).
 */
final class ClientIdProcessor implements ProcessorInterface
{
    public function __construct(
        #[Autowire(service: 'api_platform.doctrine.orm.state.persist_processor')]
        private readonly ProcessorInterface $persistProcessor,
        private readonly EntityManagerInterface $em,
        private readonly Security $security,
        private readonly PlanPolicy $plans,
        private readonly AccountContext $account,
    ) {
    }

    public function process(mixed $data, Operation $operation, array $uriVariables = [], array $context = []): mixed
    {
        \assert($data instanceof OwnedInterface);
        $user = $this->security->getUser();
        if (!$user instanceof User) {
            throw new \LogicException('Utilisateur requis.');
        }
        $user = $this->account->ownerFor($user);

        if ($operation instanceof Post) {
            if (null !== $this->em->getRepository($data::class)->findOneBy(['user' => $user, 'id' => $data->getId()])) {
                throw new ConflictHttpException('Un enregistrement avec cet id existe déjà.');
            }
            if ($data instanceof Compteur && 0 === $this->plans->compteursLeft($user)) {
                throw new HttpException(Response::HTTP_PAYMENT_REQUIRED, sprintf('Le plan gratuit est limité à %d compteur. Passez au premium pour en ajouter.', PlanPolicy::FREE_MAX_COMPTEURS));
            }
            $data->setUser($user);
        }
        if ($operation instanceof Put && ($uriVariables['id'] ?? null) !== $data->getId()) {
            throw new UnprocessableEntityHttpException("L'id du corps doit être identique à celui de l'URL.");
        }
        if ($data instanceof Compteur) {
            // Un compteur pas encore enregistré ne peut pas avoir de divisionnaires.
            $aDesDivisionnaires = null !== $data->getPk() && $this->em->getRepository(Compteur::class)->count(['parent' => $data]) > 0;
            if (null !== $erreur = Rattachement::erreur($data, $aDesDivisionnaires)) {
                throw new UnprocessableEntityHttpException($erreur);
            }
        }

        try {
            return $this->persistProcessor->process($data, $operation, $uriVariables, $context);
        } catch (UniqueConstraintViolationException) {
            throw new ConflictHttpException('Un enregistrement avec cet id existe déjà.');
        }
    }
}
