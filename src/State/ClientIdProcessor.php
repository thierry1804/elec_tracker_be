<?php

namespace App\State;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\Metadata\Post;
use ApiPlatform\Metadata\Put;
use ApiPlatform\State\ProcessorInterface;
use App\Entity\OwnedInterface;
use App\Entity\User;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;
use Symfony\Component\HttpKernel\Exception\UnprocessableEntityHttpException;

/**
 * Identifiants fournis par le client, uniques par utilisateur :
 * 409 si déjà pris (POST), 422 si le corps contredit l'URL (PUT). Le propriétaire est toujours l'utilisateur connecté.
 */
final class ClientIdProcessor implements ProcessorInterface
{
    public function __construct(
        #[Autowire(service: 'api_platform.doctrine.orm.state.persist_processor')]
        private readonly ProcessorInterface $persistProcessor,
        private readonly EntityManagerInterface $em,
        private readonly Security $security,
    ) {
    }

    public function process(mixed $data, Operation $operation, array $uriVariables = [], array $context = []): mixed
    {
        \assert($data instanceof OwnedInterface);
        $user = $this->security->getUser();
        if (!$user instanceof User) {
            throw new \LogicException('Utilisateur requis.');
        }

        if ($operation instanceof Post) {
            if (null !== $this->em->getRepository($data::class)->findOneBy(['user' => $user, 'id' => $data->getId()])) {
                throw new ConflictHttpException('Un enregistrement avec cet id existe déjà.');
            }
            $data->setUser($user);
        }
        if ($operation instanceof Put && ($uriVariables['id'] ?? null) !== $data->getId()) {
            throw new UnprocessableEntityHttpException("L'id du corps doit être identique à celui de l'URL.");
        }

        try {
            return $this->persistProcessor->process($data, $operation, $uriVariables, $context);
        } catch (UniqueConstraintViolationException) {
            throw new ConflictHttpException('Un enregistrement avec cet id existe déjà.');
        }
    }
}
