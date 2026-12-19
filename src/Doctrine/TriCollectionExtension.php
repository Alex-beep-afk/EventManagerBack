<?php

declare(strict_types=1);

namespace App\Doctrine;

use ApiPlatform\Doctrine\Orm\Extension\QueryCollectionExtensionInterface;
use ApiPlatform\Doctrine\Orm\Util\QueryNameGeneratorInterface;
use ApiPlatform\Metadata\Operation;
use App\Entity\Commande;
use Doctrine\ORM\QueryBuilder;
use Symfony\Component\DependencyInjection\Attribute\AutoconfigureTag;

/**
 * Compléments de tri que l'option `order` d'API Platform ne permet pas :
 *  - commandes, par défaut : deadline la plus proche d'abord, sans deadline en dernier (MySQL / MariaDB placent
 *    les NULL en premier en tri croissant) ;
 *  - tout tri est départagé par l'id : sans cela, deux lignes à égalité peuvent changer d'ordre d'une page à l'autre.
 *
 * Priorité : après les filtres `order[…]` (-16), avant le tri par défaut d'API Platform (-32).
 */
#[AutoconfigureTag('api_platform.doctrine.orm.query_extension.collection', ['priority' => -24])]
final readonly class TriCollectionExtension implements QueryCollectionExtensionInterface
{
    public function applyToCollection(QueryBuilder $queryBuilder, QueryNameGeneratorInterface $queryNameGenerator, string $resourceClass, ?Operation $operation = null, array $context = []): void
    {
        $alias = $queryBuilder->getRootAliases()[0];
        $triDemande = [] !== $queryBuilder->getDQLPart('orderBy');

        if (!$triDemande && Commande::class === $resourceClass) {
            $queryBuilder
                ->addSelect("CASE WHEN $alias.deadline IS NULL THEN 1 ELSE 0 END AS HIDDEN sans_deadline")
                ->addOrderBy('sans_deadline', 'ASC')
                ->addOrderBy("$alias.deadline", 'ASC');
            $triDemande = true;
        }

        // Sans tri demandé, l'option `order` de la ressource s'applique ensuite (elle inclut l'id).
        if ($triDemande) {
            $queryBuilder->addOrderBy("$alias.id", 'ASC');
        }
    }
}
