<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\Evenement;
use App\Enum\StatutEvenement;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<Evenement>
 */
class EvenementRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Evenement::class);
    }

    /**
     * Passe en « terminé » les événements encore « prévus » dont la date de fin est antérieure à `$aujourdhui`.
     * Les événements annulés ne sont pas touchés. Idempotent : un second appel le même jour ne modifie rien.
     *
     * Requête UPDATE unique (DQL) : les callbacks Doctrine ne s'exécutent pas, `updatedAt` est donc posé ici.
     *
     * @return int nombre d'événements clôturés
     */
    public function cloturerEvenementsPasses(\DateTimeImmutable $aujourdhui, \DateTimeImmutable $maintenant): int
    {
        return $this->getEntityManager()->createQueryBuilder()
            ->update(Evenement::class, 'e')
            ->set('e.statut', ':termine')
            ->set('e.updatedAt', ':maintenant')
            ->where('e.statut = :prevu')
            ->andWhere('e.dateFin < :aujourdhui')
            ->setParameter('termine', StatutEvenement::Termine)
            ->setParameter('prevu', StatutEvenement::Prevu)
            ->setParameter('aujourdhui', $aujourdhui, Types::DATE_IMMUTABLE)
            ->setParameter('maintenant', $maintenant, Types::DATETIME_IMMUTABLE)
            ->getQuery()
            ->execute();
    }
}
