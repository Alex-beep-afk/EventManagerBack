<?php

declare(strict_types=1);

namespace App\Tests\Functional\Command;

use App\Entity\Evenement;
use App\Enum\StatutEvenement;
use App\Tests\Functional\FunctionalTestCase;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;

final class CloturerEvenementsCommandTest extends FunctionalTestCase
{
    use ClockSensitiveTrait;

    private CommandTester $tester;

    protected function setUp(): void
    {
        parent::setUp();
        $this->clientAuthentifie();
        // Mi-journée : l'heure courante ne doit pas faire basculer l'événement du jour.
        self::mockTime('2026-06-15 14:00:00');
        $this->tester = new CommandTester((new Application(self::$kernel))->find('app:evenements:cloturer'));
    }

    public function testClotureLesEvenementsPrevusDontLaFinEstPassee(): void
    {
        $passe = $this->creer('prevu', '2026-06-13', '2026-06-14');
        $passeAuDebutSeulement = $this->creer('prevu', '2026-06-14', '2026-06-15');
        $aujourdhui = $this->creer('prevu', '2026-06-15', '2026-06-15');
        $futur = $this->creer('prevu', '2026-07-01', '2026-07-02');
        $annule = $this->creer('annule', '2026-05-01', '2026-05-01');
        $termine = $this->creer('termine', '2026-05-10', '2026-05-10');
        $miseAJourAvant = $this->evenement($passe)->getUpdatedAt();

        $code = $this->tester->execute([]);

        self::assertSame(Command::SUCCESS, $code, $this->tester->getDisplay());
        self::assertStringContainsString('1 événement passé en « terminé »', $this->tester->getDisplay());
        self::assertSame(StatutEvenement::Termine, $this->evenement($passe)->getStatut());
        self::assertNotEquals($miseAJourAvant, $this->evenement($passe)->getUpdatedAt(), 'updatedAt doit être mis à jour.');
        self::assertSame(StatutEvenement::Prevu, $this->evenement($passeAuDebutSeulement)->getStatut());
        self::assertSame(StatutEvenement::Prevu, $this->evenement($aujourdhui)->getStatut());
        self::assertSame(StatutEvenement::Prevu, $this->evenement($futur)->getStatut());
        self::assertSame(StatutEvenement::Annule, $this->evenement($annule)->getStatut());
        self::assertSame(StatutEvenement::Termine, $this->evenement($termine)->getStatut());
    }

    public function testUnSecondPassageNeModifieRien(): void
    {
        $this->creer('prevu', '2026-06-01', '2026-06-02');
        $this->tester->execute([]);

        $this->tester->execute([]);

        self::assertStringContainsString('Aucun événement à clôturer.', $this->tester->getDisplay());
    }

    public function testUnEvenementClotureResteModifiable(): void
    {
        $iri = $this->creer('prevu', '2026-06-01', '2026-06-01');
        $this->tester->execute([]);

        // Annulé mais resté « prévu » par oubli : on le corrige après la clôture automatique.
        $this->client->request('PATCH', $iri, [
            'json' => ['statut' => 'annule'],
            'headers' => ['content-type' => 'application/merge-patch+json'],
        ]);

        self::assertResponseIsSuccessful();
        self::assertSame(StatutEvenement::Annule, $this->evenement($iri)->getStatut());
    }

    private function creer(string $statut, string $dateDebut, string $dateFin): string
    {
        return $this->creerEvenement(['statut' => $statut, 'dateDebut' => $dateDebut, 'dateFin' => $dateFin]);
    }

    /**
     * Relu en base (l'UPDATE DQL contourne l'unité de travail Doctrine).
     */
    private function evenement(string $iri): Evenement
    {
        $this->em()->clear();
        $id = (int) basename($iri);

        return $this->em()->find(Evenement::class, $id) ?? throw new \LogicException("Événement $iri introuvable");
    }
}
