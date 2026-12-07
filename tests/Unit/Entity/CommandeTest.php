<?php

declare(strict_types=1);

namespace App\Tests\Unit\Entity;

use App\Entity\Commande;
use App\Entity\Evenement;
use App\Enum\CanalCommande;
use App\Enum\StatutCommande;
use PHPUnit\Framework\TestCase;

final class CommandeTest extends TestCase
{
    public function testValeursParDefaut(): void
    {
        $commande = new Commande();

        self::assertNull($commande->getId());
        self::assertSame(CanalCommande::Evenement, $commande->getCanal());
        self::assertSame(StatutCommande::Passee, $commande->getStatut());
        self::assertNull($commande->getEvenement());
        self::assertNull($commande->getDateCommande());
        self::assertNull($commande->getMontant());
    }

    public function testCommandeDEvenementDateeParLEvenement(): void
    {
        $commande = (new Commande())->setEvenement(self::evenement('2026-06-13'));

        self::assertSame('2026-06-13', $commande->getDateCommande()?->format('Y-m-d'));
    }

    /**
     * L'ordre de désérialisation n'est pas garanti : une date envoyée avant ou après l'événement est ignorée.
     */
    public function testDateEnvoyeeIgnoreePourUneCommandeDEvenementQuelQueSoitLOrdre(): void
    {
        $avant = (new Commande())
            ->setDateCommande(new \DateTimeImmutable('2030-01-01'))
            ->setEvenement(self::evenement('2026-06-13'));
        $apres = (new Commande())
            ->setEvenement(self::evenement('2026-06-13'))
            ->setDateCommande(new \DateTimeImmutable('2030-01-01'));

        self::assertSame('2026-06-13', $avant->getDateCommande()?->format('Y-m-d'));
        self::assertSame('2026-06-13', $apres->getDateCommande()?->format('Y-m-d'));
    }

    public function testCommandeEnLigneGardeSaDateSaisie(): void
    {
        $commande = (new Commande())
            ->setCanal(CanalCommande::Instagram)
            ->setDateCommande(new \DateTimeImmutable('2026-11-03'));

        self::assertSame('2026-11-03', $commande->getDateCommande()?->format('Y-m-d'));
    }

    public function testChangementDeDateDeDebutRepercuteSurLesCommandesDuStand(): void
    {
        $evenement = self::evenement('2026-06-13');
        $commande = (new Commande())->setEvenement($evenement);

        $evenement->setDateDebut(new \DateTimeImmutable('2026-06-20'));

        self::assertSame('2026-06-20', $commande->getDateCommande()?->format('Y-m-d'));
    }

    public function testLaRelationEstTenueDesDeuxCotes(): void
    {
        $a = self::evenement('2026-06-13');
        $b = self::evenement('2026-07-01');
        $commande = (new Commande())->setEvenement($a);

        self::assertTrue($a->getCommandes()->contains($commande));

        $commande->setEvenement($b);
        self::assertFalse($a->getCommandes()->contains($commande));
        self::assertTrue($b->getCommandes()->contains($commande));
        self::assertSame('2026-07-01', $commande->getDateCommande()?->format('Y-m-d'));

        $commande->setEvenement(null);
        self::assertCount(0, $b->getCommandes());
    }

    public function testLesChampsTexteSontNettoyes(): void
    {
        $commande = (new Commande())
            ->setClientNom('  Aïssatou Diallo ')
            ->setArticle("\tRobe wax ")
            ->setAdresse(' 12 rue des Lilas ')
            ->setTelephone(' 06 12 34 56 78 ')
            ->setEmail('  client@example.com ');

        self::assertSame('Aïssatou Diallo', $commande->getClientNom());
        self::assertSame('Robe wax', $commande->getArticle());
        self::assertSame('12 rue des Lilas', $commande->getAdresse());
        self::assertSame('06 12 34 56 78', $commande->getTelephone());
        self::assertSame('client@example.com', $commande->getEmail());
    }

    public function testLesChampsFacultatifsVidesDeviennentNull(): void
    {
        $commande = (new Commande())->setMontant('')->setEmail('  ')->setDescription('   ');

        self::assertNull($commande->getMontant());
        self::assertNull($commande->getEmail());
        self::assertNull($commande->getDescription());
    }

    public function testStatutsExpedies(): void
    {
        self::assertFalse(StatutCommande::Passee->estExpediee());
        self::assertFalse(StatutCommande::Faite->estExpediee());
        self::assertTrue(StatutCommande::Envoyee->estExpediee());
        self::assertTrue(StatutCommande::Recue->estExpediee());
    }

    public function testCanauxEnLigne(): void
    {
        self::assertFalse(CanalCommande::Evenement->estEnLigne());
        foreach (CanalCommande::cases() as $canal) {
            if (CanalCommande::Evenement !== $canal) {
                self::assertTrue($canal->estEnLigne(), $canal->value);
            }
        }
    }

    private static function evenement(string $dateDebut): Evenement
    {
        return (new Evenement())->setDateDebut(new \DateTimeImmutable($dateDebut));
    }
}
