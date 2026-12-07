<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Entity\Commande;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * Validation de bout en bout des commandes : erreurs RFC 7807, rien en base.
 */
final class CommandeValidationTest extends FunctionalTestCase
{
    private string $evenementIri;

    protected function setUp(): void
    {
        parent::setUp();
        $this->clientAuthentifie();
        $this->evenementIri = $this->creerEvenement(['dateDebut' => '2026-06-13', 'dateFin' => '2026-06-14']);
    }

    /**
     * @return iterable<string, array{array<string, mixed>, list<string>}>
     */
    public static function commandesEvenementInvalides(): iterable
    {
        yield 'sans événement' => [['evenement' => null], ['evenement']];
        yield 'client vide' => [['clientNom' => '  '], ['clientNom']];
        yield 'article manquant' => [['article' => ''], ['article']];
        yield 'adresse vide' => [['adresse' => ''], ['adresse']];
        yield 'téléphone invalide' => [['telephone' => 'abc'], ['telephone']];
        yield 'email invalide' => [['email' => 'pas-un-email'], ['email']];
        yield 'envoyée sans date d\'envoi' => [['statut' => 'envoyee'], ['dateEnvoi']];
        yield 'envoi avant la commande' => [['statut' => 'envoyee', 'dateEnvoi' => '2026-06-01'], ['dateEnvoi']];
        yield 'deadline avant la commande' => [['deadline' => '2026-06-12'], ['deadline']];
        yield 'montant à virgule' => [['montant' => '12,50'], ['montant']];
        yield 'deadline impossible' => [['deadline' => '2026-02-30'], ['deadline']];
    }

    /**
     * @param array<string, mixed> $surcharges
     * @param list<string>         $cheminsAttendus
     */
    #[DataProvider('commandesEvenementInvalides')]
    public function testCommandeDEvenementInvalide(array $surcharges, array $cheminsAttendus): void
    {
        $response = $this->client->request('POST', '/api/commandes', ['json' => self::payloadCommande($this->evenementIri, $surcharges)]);

        self::assertResponseStatusCodeSame(422);
        self::assertResponseHeaderSame('content-type', 'application/problem+json');
        self::assertEqualsCanonicalizing($cheminsAttendus, array_values(array_unique(array_column($response->toArray(false)['violations'], 'propertyPath'))));
        self::assertSame(0, $this->em()->getRepository(Commande::class)->count());
    }

    public function testCommandeEnLigneSansDateNiMontantRefusee(): void
    {
        $payload = self::payloadCommandeEnLigne();
        unset($payload['dateCommande'], $payload['montant']);

        $response = $this->client->request('POST', '/api/commandes', ['json' => $payload]);

        self::assertResponseStatusCodeSame(422);
        self::assertEqualsCanonicalizing(['dateCommande', 'montant'], array_column($response->toArray(false)['violations'], 'propertyPath'));
    }

    public function testCommandeEnLigneLieeAUnEvenementRefusee(): void
    {
        $response = $this->client->request('POST', '/api/commandes', ['json' => self::payloadCommandeEnLigne(['evenement' => $this->evenementIri])]);

        self::assertResponseStatusCodeSame(422);
        self::assertSame(['evenement'], array_column($response->toArray(false)['violations'], 'propertyPath'));
    }

    /**
     * @return iterable<string, array{string, mixed}>
     */
    public static function valeursNonDeserialisables(): iterable
    {
        yield 'canal inconnu' => ['canal', 'pigeon'];
        yield 'statut inconnu' => ['statut', 'perdue'];
        yield 'date au format français' => ['dateCommande', '03/11/2026'];
        yield 'montant en nombre JSON' => ['montant', 79.5];
        yield 'IRI d\'une autre ressource' => ['evenement', '/api/commandes/1'];
    }

    #[DataProvider('valeursNonDeserialisables')]
    public function testValeurNonDeserialisableRefusee(string $champ, mixed $valeur): void
    {
        $this->client->request('POST', '/api/commandes', ['json' => self::payloadCommandeEnLigne([$champ => $valeur])]);

        self::assertContains($this->client->getResponse()->getStatusCode(), [400, 422]);
        self::assertSame(0, $this->em()->getRepository(Commande::class)->count());
    }

    public function testPatchQuiRendLaCommandeIncoherenteRefuse(): void
    {
        $iri = $this->creerCommande(self::payloadCommandeEnLigne());

        $this->client->request('PATCH', $iri, [
            'headers' => ['content-type' => 'application/merge-patch+json'],
            'json' => ['montant' => null],
        ]);

        self::assertResponseStatusCodeSame(422);
        self::assertSame('79.00', $this->client->request('GET', $iri)->toArray()['montant']);
    }
}
