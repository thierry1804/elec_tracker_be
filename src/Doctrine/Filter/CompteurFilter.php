<?php

namespace App\Doctrine\Filter;

use ApiPlatform\Doctrine\Orm\Filter\FilterInterface;
use ApiPlatform\Doctrine\Orm\Util\QueryNameGeneratorInterface;
use ApiPlatform\Metadata\Operation;
use Doctrine\ORM\QueryBuilder;

/** ?compteur=/compteurs/{id} : filtre exact sur l'identifiant client du compteur (jamais la clé interne). */
final class CompteurFilter implements FilterInterface
{
    public function apply(QueryBuilder $queryBuilder, QueryNameGeneratorInterface $queryNameGenerator, string $resourceClass, ?Operation $operation = null, array $context = []): void
    {
        $value = $context['filters']['compteur'] ?? null;
        if (!\is_string($value) || '' === $value) {
            return;
        }

        $clientId = basename(rtrim($value, '/'));
        $alias = $queryBuilder->getRootAliases()[0];
        $join = $queryNameGenerator->generateJoinAlias('compteur');
        $param = $queryNameGenerator->generateParameterName('compteur');

        $queryBuilder
            ->innerJoin(sprintf('%s.compteur', $alias), $join)
            ->andWhere(sprintf('%s.id = :%s', $join, $param))
            ->setParameter($param, $clientId);
    }

    public function getDescription(string $resourceClass): array
    {
        return [
            'compteur' => [
                'property' => 'compteur',
                'type' => 'string',
                'required' => false,
                'description' => 'IRI du compteur (/compteurs/{id}) ou son identifiant.',
            ],
        ];
    }
}
