<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Entity\Evenement;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * Validation de bout en bout : désérialisation + contraintes → erreurs RFC 7807, rien en base.
 */
final class EvenementValidationTest extends FunctionalTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->clientAuthentifie();
    }

    public function testErreursDeValidationAuFormatProblem(): void
    {
        $response = $this->client->request('POST', '/api/evenements', ['json' => self::payloadEvenement([
            'titre' => '',
            'dateFin' => '2026-06-01',
            'prix' => '-5',
        ])]);

        self::assertResponseStatusCodeSame(422);
        self::assertResponseHeaderSame('content-type', 'application/problem+json');

        $chemins = array_column($response->toArray(false)['violations'], 'propertyPath');
        self::assertEqualsCanonicalizing(['titre', 'dateFin', 'prix'], $chemins);
        self::assertSame(0, $this->em()->getRepository(Evenement::class)->count());
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function champsObligatoires(): iterable
    {
        foreach (['titre', 'dateDebut', 'dateFin', 'organisateurNom', 'lieu', 'ville', 'prix', 'coutRepas', 'coutDeplacement', 'coutHebergement', 'paiementCb', 'paiementEspeces'] as $champ) {
            yield $champ => [$champ];
        }
    }

    #[DataProvider('champsObligatoires')]
    public function testChampObligatoireManquant(string $champ): void
    {
        $payload = self::payloadEvenement();
        unset($payload[$champ]);

        $response = $this->client->request('POST', '/api/evenements', ['json' => $payload]);

        self::assertResponseStatusCodeSame(422);
        self::assertContains($champ, array_column($response->toArray(false)['violations'], 'propertyPath'));
    }

    /**
     * Valeurs qui ne sont même pas désérialisables, ou que la validation doit rattraper.
     *
     * @return iterable<string, array{string, mixed, list<int>}>
     */
    public static function valeursInvalides(): iterable
    {
        yield 'montant vide' => ['prix', '', [422]];
        yield 'montant 3 décimales' => ['coutRepas', '12.345', [422]];
        yield 'montant à virgule' => ['paiementCb', '12,50', [422]];
        yield 'paiement espèces négatif' => ['paiementEspeces', '-1', [422]];
        yield 'montant en nombre JSON' => ['prix', 150.5, [400, 422]];
        yield 'montant null' => ['prix', null, [400, 422]];
        yield 'statut inconnu' => ['statut', 'nimporte', [400, 422]];
        yield 'date invalide' => ['dateDebut', 'pas-une-date', [400, 422]];
        yield 'date avec heure' => ['dateDebut', '2026-06-13T10:00:00+02:00', [400, 422]];
        yield 'date au format français' => ['dateDebut', '13/06/2026', [400, 422]];
        yield 'date inexistante (30 février)' => ['dateDebut', '2026-02-30', [422]];
        yield 'date inexistante (29 février non bissextile)' => ['dateFin', '2027-02-29', [422]];
        yield 'mois 13' => ['dateFin', '2026-13-01', [422]];
        yield 'jour 32' => ['dateFin', '2026-07-32', [400, 422]];
        yield 'titre trop long' => ['titre', str_repeat('a', 256), [422]];
        yield 'heure inexistante (25:00)' => ['heureDebut', '25:00', [422]];
        yield 'heure 24:00' => ['heureFin', '24:00', [422]];
        yield 'heure avec secondes' => ['heureDebut', '14:30:00', [400, 422]];
        yield 'heure au format français' => ['heureFin', '14h30', [400, 422]];
        yield 'heure vide' => ['heureDebut', '', [400, 422]];
    }

    /**
     * @param list<int> $codesAttendus
     */
    #[DataProvider('valeursInvalides')]
    public function testValeurInvalide(string $champ, mixed $valeur, array $codesAttendus): void
    {
        $this->client->request('POST', '/api/evenements', ['json' => self::payloadEvenement([$champ => $valeur])]);

        self::assertContains($this->client->getResponse()->getStatusCode(), $codesAttendus);
        self::assertSame(0, $this->em()->getRepository(Evenement::class)->count());
    }

    public function testChiffreAffairesTotalTropGrandRefuse(): void
    {
        $response = $this->client->request('POST', '/api/evenements', ['json' => self::payloadEvenement([
            'paiementCb' => '99999999.99',
            'paiementEspeces' => '0.01',
        ])]);

        self::assertResponseStatusCodeSame(422);
        self::assertSame(['paiementEspeces'], array_column($response->toArray(false)['violations'], 'propertyPath'));
        self::assertSame(0, $this->em()->getRepository(Evenement::class)->count());
    }

    public function testHeureFinAvantHeureDebutSurUneJourneeRefusee(): void
    {
        $response = $this->client->request('POST', '/api/evenements', ['json' => self::payloadEvenement([
            'dateDebut' => '2026-06-13',
            'dateFin' => '2026-06-13',
            'heureDebut' => '18:00',
            'heureFin' => '10:00',
        ])]);

        self::assertResponseStatusCodeSame(422);
        self::assertSame(['heureFin'], array_column($response->toArray(false)['violations'], 'propertyPath'));
    }

    public function testHeureInexistanteMessageExplicite(): void
    {
        $response = $this->client->request('POST', '/api/evenements', ['json' => self::payloadEvenement(['heureDebut' => '25:00'])]);

        self::assertResponseStatusCodeSame(422);
        $violations = $response->toArray(false)['violations'];
        self::assertSame('heureDebut', $violations[0]['propertyPath']);
        self::assertStringStartsWith('L\'heure "25:00" est invalide', $violations[0]['message']);
    }

    public function testDateInexistanteMessageExplicite(): void
    {
        $response = $this->client->request('POST', '/api/evenements', ['json' => self::payloadEvenement(['dateDebut' => '2026-02-30'])]);

        self::assertResponseStatusCodeSame(422);
        $violations = $response->toArray(false)['violations'];
        self::assertSame('dateDebut', $violations[0]['propertyPath']);
        self::assertStringStartsWith('La date "2026-02-30" est invalide', $violations[0]['message']);
    }

    public function testPatchAvecDateInexistanteRefuse(): void
    {
        $iri = $this->creerEvenement();

        $this->client->request('PATCH', $iri, [
            'headers' => ['content-type' => 'application/merge-patch+json'],
            'json' => ['dateFin' => '2026-06-31'],
        ]);

        self::assertResponseStatusCodeSame(422);
        self::assertSame('2026-06-14', $this->client->request('GET', $iri)->toArray()['dateFin']);
    }

    public function testDatesLimitesValidesAcceptees(): void
    {
        // 29 février d'une année bissextile, 31 décembre.
        $this->creerEvenement(['dateDebut' => '2028-02-29', 'dateFin' => '2028-12-31']);

        self::assertSame(1, $this->em()->getRepository(Evenement::class)->count());
    }

    public function testPatchQuiRendLesDatesIncoherentesRefuse(): void
    {
        $iri = $this->creerEvenement();

        $this->client->request('PATCH', $iri, [
            'headers' => ['content-type' => 'application/merge-patch+json'],
            'json' => ['dateFin' => '2020-01-01'],
        ]);

        self::assertResponseStatusCodeSame(422);
        self::assertSame('2026-06-14', $this->client->request('GET', $iri)->toArray()['dateFin']);
    }
}
