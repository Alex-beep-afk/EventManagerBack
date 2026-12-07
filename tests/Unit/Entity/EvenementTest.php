<?php

declare(strict_types=1);

namespace App\Tests\Unit\Entity;

use App\Entity\Evenement;
use App\Enum\StatutEvenement;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class EvenementTest extends TestCase
{
    /**
     * @return iterable<string, array{string, string, string, string, string, string}>
     */
    public static function margeProvider(): iterable
    {
        // [CA, prix, repas, déplacement, hébergement, marge attendue]
        yield 'bénéficiaire' => ['820.00', '150.00', '30.50', '45.00', '0.00', '594.50'];
        yield 'déficitaire' => ['100.00', '150.00', '20.00', '35.00', '60.00', '-165.00'];
        yield 'équilibre' => ['200.00', '100.00', '50.00', '25.00', '25.00', '0.00'];
        yield 'tout à zéro' => ['0', '0', '0', '0', '0', '0.00'];
        yield 'entiers sans décimales' => ['100', '0', '0', '0', '0', '100.00'];
        yield 'une décimale' => ['10.5', '0.1', '0', '0', '0', '10.40'];
        // 0.1 + 0.2 en float = 0.30000000000000004 : BcMath doit rester exact.
        yield 'précision décimale' => ['0.30', '0.10', '0.20', '0', '0', '0.00'];
        yield 'montants maximaux' => ['99999999.99', '0.01', '0', '0', '0', '99999999.98'];
    }

    #[DataProvider('margeProvider')]
    public function testMarge(string $ca, string $prix, string $repas, string $deplacement, string $hebergement, string $attendu): void
    {
        $evenement = (new Evenement())
            ->setPaiementCb($ca)
            ->setPaiementEspeces('0')
            ->setPrix($prix)
            ->setCoutRepas($repas)
            ->setCoutDeplacement($deplacement)
            ->setCoutHebergement($hebergement);

        self::assertSame($attendu, $evenement->getMarge());
    }

    /**
     * @return iterable<string, array{string, string, string}>
     */
    public static function chiffreAffairesProvider(): iterable
    {
        // [CB, espèces, CA attendu]
        yield 'CB + espèces' => ['620.00', '200.00', '820.00'];
        yield 'tout en CB' => ['820', '0', '820.00'];
        yield 'tout en espèces' => ['0', '300.5', '300.50'];
        yield 'tout à zéro' => ['0', '0', '0.00'];
        // 0.1 + 0.2 en float = 0.30000000000000004 : BcMath doit rester exact.
        yield 'précision décimale' => ['0.10', '0.20', '0.30'];
        yield 'maximum DECIMAL(10,2)' => ['99999999.00', '0.99', '99999999.99'];
    }

    #[DataProvider('chiffreAffairesProvider')]
    public function testChiffreAffairesEstLaSommeDesPaiements(string $cb, string $especes, string $attendu): void
    {
        $evenement = (new Evenement())->setPaiementCb($cb)->setPaiementEspeces($especes);

        self::assertSame($attendu, $evenement->getChiffreAffaires());
    }

    public function testChiffreAffairesRecalculeQuandUnPaiementChange(): void
    {
        $evenement = (new Evenement())->setPaiementCb('100.00')->setPaiementEspeces('50.00');

        $evenement->setPaiementEspeces('80.00');

        self::assertSame('180.00', $evenement->getChiffreAffaires());
    }

    /**
     * @return iterable<string, array{?string, ?string}>
     */
    public static function paiementsIncompletsOuInvalides(): iterable
    {
        yield 'espèces manquantes' => ['100.00', null];
        yield 'CB manquant' => [null, '100.00'];
        yield 'virgule' => ['12,50', '0'];
        yield 'texte' => ['abc', '0'];
    }

    /**
     * Pas d'exception BcMath sur une valeur invalide : le CA reste null et la validation signale l'erreur.
     */
    #[DataProvider('paiementsIncompletsOuInvalides')]
    public function testChiffreAffairesNullTantQueLesPaiementsSontIncompletsOuInvalides(?string $cb, ?string $especes): void
    {
        $evenement = new Evenement();
        if (null !== $cb) {
            $evenement->setPaiementCb($cb);
        }
        if (null !== $especes) {
            $evenement->setPaiementEspeces($especes);
        }

        self::assertNull($evenement->getChiffreAffaires());
    }

    public function testMargeDUnEvenementVierge(): void
    {
        self::assertSame('0.00', (new Evenement())->getMarge());
    }

    public function testValeursParDefaut(): void
    {
        $evenement = new Evenement();

        self::assertNull($evenement->getId());
        self::assertSame(StatutEvenement::Prevu, $evenement->getStatut());
        self::assertNull($evenement->getCreatedAt());
        self::assertNull($evenement->getUpdatedAt());
    }

    public function testLesChampsTexteSontNettoyes(): void
    {
        $evenement = (new Evenement())
            ->setTitre('  Festival Afro  ')
            ->setOrganisateurNom(" Asso Kanaga\t")
            ->setLieu(' Parc de la Tête d\'Or ')
            ->setVille("\nLyon ");

        self::assertSame('Festival Afro', $evenement->getTitre());
        self::assertSame('Asso Kanaga', $evenement->getOrganisateurNom());
        self::assertSame('Parc de la Tête d\'Or', $evenement->getLieu());
        self::assertSame('Lyon', $evenement->getVille());
    }

    public function testInitialisationDesDatesALaCreation(): void
    {
        $evenement = new Evenement();
        $avant = new \DateTimeImmutable();

        $evenement->initialiserDates();

        self::assertNotNull($evenement->getCreatedAt());
        self::assertGreaterThanOrEqual($avant, $evenement->getCreatedAt());
        self::assertEquals($evenement->getCreatedAt(), $evenement->getUpdatedAt());
    }

    public function testMiseAJourNeModifieQueUpdatedAt(): void
    {
        $evenement = new Evenement();
        $evenement->initialiserDates();
        $createdAt = $evenement->getCreatedAt();

        usleep(1000);
        $evenement->majDateModification();

        self::assertSame($createdAt, $evenement->getCreatedAt());
        self::assertGreaterThan($createdAt, $evenement->getUpdatedAt());
    }
}
