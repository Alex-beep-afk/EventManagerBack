<?php

declare(strict_types=1);

namespace App\Tests\Unit\Entity;

use App\Entity\Evenement;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Validator\ConstraintViolationListInterface;
use Symfony\Component\Validator\Validation;
use Symfony\Component\Validator\Validator\ValidatorInterface;

/**
 * Contraintes de l'entité, testées avec un validateur autonome (sans kernel).
 */
final class EvenementValidationTest extends TestCase
{
    private const array CHAMPS_MONTANT = ['prix', 'coutRepas', 'coutDeplacement', 'coutHebergement', 'paiementCb', 'paiementEspeces'];

    private static ValidatorInterface $validator;

    public static function setUpBeforeClass(): void
    {
        self::$validator = Validation::createValidatorBuilder()->enableAttributeMapping()->getValidator();
    }

    public function testUnEvenementCompletEstValide(): void
    {
        self::assertCount(0, self::$validator->validate(self::evenementValide()));
    }

    public function testUnEvenementVideSignaleTousLesChampsObligatoires(): void
    {
        $chemins = self::chemins(self::$validator->validate(new Evenement()));

        $obligatoires = ['titre', 'dateDebut', 'dateFin', 'organisateurNom', 'lieu', 'ville', ...self::CHAMPS_MONTANT];
        foreach ($obligatoires as $champ) {
            self::assertContains($champ, $chemins, "« $champ » devrait être obligatoire.");
        }
        self::assertNotContains('description', $chemins);
        self::assertNotContains('organisateurContact', $chemins);
    }

    public function testTitreBlancRefuse(): void
    {
        $evenement = self::evenementValide()->setTitre('   ');

        self::assertSame(['titre'], self::chemins(self::$validator->validate($evenement)));
    }

    public function testLongueurMaximaleDesTextes(): void
    {
        $evenement = self::evenementValide()
            ->setTitre(str_repeat('a', 256))
            ->setVille(str_repeat('a', 255))
            ->setOrganisateurContact(str_repeat('a', 256))
            ->setDescription(str_repeat('a', 10001));

        self::assertEqualsCanonicalizing(
            ['titre', 'organisateurContact', 'description'],
            self::chemins(self::$validator->validate($evenement)),
        );
    }

    public function testDateFinEgaleADateDebutAcceptee(): void
    {
        $evenement = self::evenementValide()
            ->setDateDebut(new \DateTimeImmutable('2026-06-13'))
            ->setDateFin(new \DateTimeImmutable('2026-06-13'));

        self::assertCount(0, self::$validator->validate($evenement));
    }

    public function testDateFinAnterieureRefusee(): void
    {
        $evenement = self::evenementValide()
            ->setDateDebut(new \DateTimeImmutable('2026-06-13'))
            ->setDateFin(new \DateTimeImmutable('2026-06-12'));

        $violations = self::$validator->validate($evenement);

        self::assertSame(['dateFin'], self::chemins($violations));
        self::assertSame('La date de fin doit être postérieure ou égale à la date de début.', $violations[0]->getMessage());
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function montantsValides(): iterable
    {
        yield 'zéro' => ['0'];
        yield 'zéro décimal' => ['0.00'];
        yield 'entier' => ['150'];
        yield 'une décimale' => ['12.5'];
        yield 'deux décimales' => ['12.50'];
        yield 'maximum DECIMAL(10,2)' => ['99999999.99'];
    }

    #[DataProvider('montantsValides')]
    public function testMontantValide(string $montant): void
    {
        foreach (self::CHAMPS_MONTANT as $champ) {
            $evenement = self::evenementAvecMontant($champ, $montant);

            self::assertCount(0, self::$validator->validate($evenement), "« $montant » devrait être accepté pour $champ.");
        }
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function montantsInvalides(): iterable
    {
        yield 'vide' => [''];
        yield 'négatif' => ['-1.00'];
        yield 'trois décimales' => ['12.345'];
        yield 'virgule' => ['12,50'];
        yield 'trop grand' => ['100000000.00'];
        yield 'notation scientifique' => ['1e3'];
        yield 'texte' => ['abc'];
        yield 'espaces' => [' 12.50 '];
        yield 'point final' => ['12.'];
        yield 'signe plus' => ['+12'];
    }

    #[DataProvider('montantsInvalides')]
    public function testMontantInvalide(string $montant): void
    {
        foreach (self::CHAMPS_MONTANT as $champ) {
            $evenement = self::evenementAvecMontant($champ, $montant);

            self::assertSame(
                [$champ],
                self::chemins(self::$validator->validate($evenement)),
                "« $montant » devrait être refusé pour $champ.",
            );
        }
    }

    public function testChiffreAffairesAuMaximumAccepte(): void
    {
        $evenement = self::evenementValide()->setPaiementCb('99999999.00')->setPaiementEspeces('0.99');

        self::assertCount(0, self::$validator->validate($evenement));
        self::assertSame('99999999.99', $evenement->getChiffreAffaires());
    }

    public function testChiffreAffairesAuDelaDuMaximumRefuse(): void
    {
        $evenement = self::evenementValide()->setPaiementCb('99999999.99')->setPaiementEspeces('0.01');

        $violations = self::$validator->validate($evenement);

        self::assertSame(['paiementEspeces'], self::chemins($violations));
        self::assertStringContainsString('dépasse 99 999 999,99', (string) $violations[0]->getMessage());
    }

    /**
     * Pour un paiement, l'autre est mis à zéro : sinon le total CB + espèces dépasserait le maximum
     * sur les montants extrêmes, et l'on testerait le plafond du CA au lieu du format du montant.
     */
    private static function evenementAvecMontant(string $champ, string $montant): Evenement
    {
        $evenement = self::evenementValide();
        if ('paiementCb' === $champ) {
            $evenement->setPaiementEspeces('0');
        } elseif ('paiementEspeces' === $champ) {
            $evenement->setPaiementCb('0');
        }

        return $evenement->{'set'.ucfirst($champ)}($montant);
    }

    public function testHeuresFacultatives(): void
    {
        self::assertCount(0, self::$validator->validate(self::evenementValide()->setHeureDebut(null)->setHeureFin(null)));
        self::assertCount(0, self::$validator->validate(self::evenementValide()->setHeureDebut(self::heure('10:00'))));
        self::assertCount(0, self::$validator->validate(self::evenementValide()->setHeureFin(self::heure('18:00'))));
    }

    public function testHeureFinApresHeureDebutSurUneJournee(): void
    {
        $evenement = self::evenementValide()
            ->setDateFin(new \DateTimeImmutable('2026-06-13'))
            ->setHeureDebut(self::heure('10:00'))
            ->setHeureFin(self::heure('18:30'));

        self::assertCount(0, self::$validator->validate($evenement));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function heuresFinInvalidesSurUneJournee(): iterable
    {
        yield 'avant le début' => ['09:00'];
        yield 'égale au début' => ['10:00'];
    }

    #[DataProvider('heuresFinInvalidesSurUneJournee')]
    public function testHeureFinAvantOuEgaleAuDebutSurUneJourneeRefusee(string $heureFin): void
    {
        $evenement = self::evenementValide()
            ->setDateFin(new \DateTimeImmutable('2026-06-13'))
            ->setHeureDebut(self::heure('10:00'))
            ->setHeureFin(self::heure($heureFin));

        self::assertSame(['heureFin'], self::chemins(self::$validator->validate($evenement)));
    }

    public function testHeureFinAvantHeureDebutAccepteeSurPlusieursJours(): void
    {
        // Début samedi 14h, fin dimanche 12h : heures de jours différents.
        $evenement = self::evenementValide()->setHeureDebut(self::heure('14:00'))->setHeureFin(self::heure('12:00'));

        self::assertCount(0, self::$validator->validate($evenement));
    }

    public function testComparaisonDesHeuresIndependanteDeLaDateTechnique(): void
    {
        // Heure relue en base (date du jour) contre heure désérialisée (1970-01-01) : seule l'heure compte.
        $evenement = self::evenementValide()
            ->setDateFin(new \DateTimeImmutable('2026-06-13'))
            ->setHeureDebut(new \DateTimeImmutable('2026-12-07 10:00'))
            ->setHeureFin(self::heure('09:00'));

        self::assertSame(['heureFin'], self::chemins(self::$validator->validate($evenement)));
    }

    private static function heure(string $heure): \DateTimeImmutable
    {
        return \DateTimeImmutable::createFromFormat('!H:i', $heure) ?: throw new \LogicException($heure);
    }

    private static function evenementValide(): Evenement
    {
        return (new Evenement())
            ->setTitre('Festival Afro')
            ->setDateDebut(new \DateTimeImmutable('2026-06-13'))
            ->setDateFin(new \DateTimeImmutable('2026-06-14'))
            ->setOrganisateurNom('Asso Kanaga')
            ->setLieu('Parc')
            ->setVille('Lyon')
            ->setPrix('150.00')
            ->setCoutRepas('30.00')
            ->setCoutDeplacement('45.00')
            ->setCoutHebergement('0.00')
            ->setPaiementCb('620.00')
            ->setPaiementEspeces('200.00');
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
