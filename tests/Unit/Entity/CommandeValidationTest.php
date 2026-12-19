<?php

declare(strict_types=1);

namespace App\Tests\Unit\Entity;

use App\Entity\Commande;
use App\Entity\Evenement;
use App\Enum\CanalCommande;
use App\Enum\StatutCommande;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Validator\ConstraintViolationListInterface;
use Symfony\Component\Validator\Validation;
use Symfony\Component\Validator\Validator\ValidatorInterface;

/**
 * Contraintes de Commande, testées avec un validateur autonome (sans kernel).
 */
final class CommandeValidationTest extends TestCase
{
    private static ValidatorInterface $validator;

    public static function setUpBeforeClass(): void
    {
        self::$validator = Validation::createValidatorBuilder()->enableAttributeMapping()->getValidator();
    }

    public function testCommandeDEvenementValideSansMontant(): void
    {
        self::assertCount(0, self::$validator->validate(self::commandeDEvenement()));
    }

    public function testCommandeEnLigneValide(): void
    {
        self::assertCount(0, self::$validator->validate(self::commandeEnLigne()));
    }

    public function testUneCommandeVideSignaleLesChampsObligatoires(): void
    {
        $chemins = self::chemins(self::$validator->validate(new Commande()));

        foreach (['clientNom', 'article', 'adresse', 'telephone', 'evenement'] as $champ) {
            self::assertContains($champ, $chemins, "« $champ » devrait être obligatoire.");
        }
        foreach (['email', 'description', 'montant', 'dateEnvoi', 'numeroSuivi', 'deadline'] as $champ) {
            self::assertNotContains($champ, $chemins, "« $champ » devrait être facultatif sur un stand.");
        }
    }

    public function testCommandeEnLigneSansDateNiMontantRefusee(): void
    {
        $commande = self::commandeEnLigne()->setMontant(null);
        // Une commande neuve n'a pas de date : on la construit sans en passant par setDateCommande().
        $sansDate = (new Commande())->setCanal(CanalCommande::Site)->setClientNom('A')->setArticle('B')
            ->setAdresse('C')->setTelephone('0612345678')->setMontant('10');

        self::assertSame(['montant'], self::chemins(self::$validator->validate($commande)));
        self::assertSame(['dateCommande'], self::chemins(self::$validator->validate($sansDate)));
    }

    public function testCommandeEnLigneLieeAUnEvenementRefusee(): void
    {
        $commande = self::commandeEnLigne()->setEvenement(self::evenement());

        self::assertSame(['evenement'], self::chemins(self::$validator->validate($commande)));
    }

    public function testCommandeExpedieeSansDateDEnvoiRefusee(): void
    {
        foreach ([StatutCommande::Envoyee, StatutCommande::Recue] as $statut) {
            $commande = self::commandeDEvenement()->setStatut($statut);

            self::assertSame(['dateEnvoi'], self::chemins(self::$validator->validate($commande)), $statut->value);
        }
    }

    public function testDatesAnterieuresALaCommandeRefusees(): void
    {
        $commande = self::commandeEnLigne()
            ->setDateEnvoi(new \DateTimeImmutable('2026-11-02'))
            ->setDeadline(new \DateTimeImmutable('2026-11-01'));

        self::assertEqualsCanonicalizing(['dateEnvoi', 'deadline'], self::chemins(self::$validator->validate($commande)));
    }

    public function testDatesLeJourDeLaCommandeAcceptees(): void
    {
        $commande = self::commandeEnLigne()
            ->setStatut(StatutCommande::Envoyee)
            ->setDateEnvoi(new \DateTimeImmutable('2026-11-03'))
            ->setDeadline(new \DateTimeImmutable('2026-11-03'));

        self::assertCount(0, self::$validator->validate($commande));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function telephonesValides(): iterable
    {
        yield 'espaces' => ['06 12 34 56 78'];
        yield 'collé' => ['0612345678'];
        yield 'international' => ['+33 6 12 34 56 78'];
        yield 'points' => ['06.12.34.56.78'];
        yield 'tirets et parenthèses' => ['(06) 12-34-56-78'];
    }

    #[DataProvider('telephonesValides')]
    public function testTelephoneValide(string $telephone): void
    {
        self::assertCount(0, self::$validator->validate(self::commandeDEvenement()->setTelephone($telephone)));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function telephonesInvalides(): iterable
    {
        yield 'lettres' => ['06 12 AB 56 78'];
        yield 'trop peu de chiffres' => ['12 34'];
        yield 'trop long' => [str_repeat('0', 31)];
    }

    #[DataProvider('telephonesInvalides')]
    public function testTelephoneInvalide(string $telephone): void
    {
        self::assertSame(['telephone'], self::chemins(self::$validator->validate(self::commandeDEvenement()->setTelephone($telephone))));
    }

    public function testEmailInvalideRefuse(): void
    {
        self::assertSame(['email'], self::chemins(self::$validator->validate(self::commandeDEvenement()->setEmail('pas-un-email'))));
    }

    /**
     * @return iterable<string, array{string, bool}>
     */
    public static function montants(): iterable
    {
        yield 'zéro (offert)' => ['0', true];
        yield 'deux décimales' => ['79.90', true];
        yield 'maximum' => ['99999999.99', true];
        yield 'virgule' => ['79,90', false];
        yield 'négatif' => ['-5', false];
        yield 'trois décimales' => ['1.999', false];
    }

    #[DataProvider('montants')]
    public function testFormatDuMontant(string $montant, bool $valide): void
    {
        $chemins = self::chemins(self::$validator->validate(self::commandeEnLigne()->setMontant($montant)));

        self::assertSame($valide ? [] : ['montant'], $chemins);
    }

    public function testLongueurMaximaleDesTextes(): void
    {
        $commande = self::commandeDEvenement()
            ->setClientNom(str_repeat('a', 256))
            ->setArticle(str_repeat('a', 255))
            ->setAdresse(str_repeat('a', 501))
            ->setDescription(str_repeat('a', 10001))
            ->setNumeroSuivi(str_repeat('a', 101));

        self::assertEqualsCanonicalizing(['clientNom', 'adresse', 'description', 'numeroSuivi'], self::chemins(self::$validator->validate($commande)));
    }

    private static function evenement(): Evenement
    {
        return (new Evenement())->setDateDebut(new \DateTimeImmutable('2026-06-13'));
    }

    private static function commandeDEvenement(): Commande
    {
        return (new Commande())
            ->setEvenement(self::evenement())
            ->setClientNom('Aïssatou Diallo')
            ->setArticle('Robe wax')
            ->setAdresse('12 rue des Lilas, 75019 Paris')
            ->setTelephone('06 12 34 56 78');
    }

    private static function commandeEnLigne(): Commande
    {
        return (new Commande())
            ->setCanal(CanalCommande::Instagram)
            ->setDateCommande(new \DateTimeImmutable('2026-11-03'))
            ->setMontant('79.00')
            ->setClientNom('Paul Ngoma')
            ->setArticle('Chemise wax')
            ->setAdresse('22 rue de Brest, 35000 Rennes')
            ->setTelephone('07 21 43 65 87');
    }

    /**
     * @return list<string>
     */
    private static function chemins(ConstraintViolationListInterface $violations): array
    {
        $chemins = [];
        foreach ($violations as $violation) {
            $chemins[] = $violation->getPropertyPath();
        }

        return array_values(array_unique($chemins));
    }
}
