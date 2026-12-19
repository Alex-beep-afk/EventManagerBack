<?php

declare(strict_types=1);

namespace App\Command;

use App\Repository\EvenementRepository;
use Psr\Clock\ClockInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * À lancer chaque jour (tâche planifiée) : un événement dont la date de fin est passée ne reste pas « prévu ».
 * Un événement annulé mais resté « prévu » passe aussi en « terminé » : il pourra être corrigé à la main.
 */
#[AsCommand(
    name: 'app:evenements:cloturer',
    description: 'Passe en « terminé » les événements « prévus » dont la date de fin est passée',
)]
final readonly class CloturerEvenementsCommand
{
    public function __construct(
        private EvenementRepository $evenements,
        private ClockInterface $clock,
    ) {
    }

    public function __invoke(SymfonyStyle $io): int
    {
        $maintenant = $this->clock->now();
        // "Aujourd'hui" dans le fuseau de l'application (cf. Kernel::boot) : l'événement du jour reste « prévu ».
        $nombre = $this->evenements->cloturerEvenementsPasses($maintenant->setTime(0, 0), $maintenant);

        $io->success(0 === $nombre
            ? 'Aucun événement à clôturer.'
            : \sprintf('%d événement%s passé%s en « terminé ».', $nombre, $nombre > 1 ? 's' : '', $nombre > 1 ? 's' : ''));

        return Command::SUCCESS;
    }
}
