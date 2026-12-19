<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Entity\Commande;

final class CommandeCrudTest extends FunctionalTestCase
{
    private const array PATCH = ['content-type' => 'application/merge-patch+json'];

    private string $evenementIri;

    protected function setUp(): void
    {
        parent::setUp();
        $this->clientAuthentifie();
        $this->evenementIri = $this->creerEvenement(['dateDebut' => '2026-06-13', 'dateFin' => '2026-06-14']);
    }

    public function testCreationDUneCommandeDEvenement(): void
    {
        $response = $this->client->request('POST', '/api/commandes', ['json' => self::payloadCommande($this->evenementIri)]);

        self::assertResponseStatusCodeSame(201);
        self::assertJsonContains([
            '@type' => 'Commande',
            'canal' => 'evenement',
            'evenement' => $this->evenementIri,
            'dateCommande' => '2026-06-13',
            'statut' => 'passee',
            'clientNom' => 'Aïssatou Diallo',
            'telephone' => '06 12 34 56 78',
            'deadline' => '2026-06-30',
        ]);
        $data = $response->toArray();
        // Les valeurs null sont omises de la réponse (skip_null_values d'API Platform).
        self::assertArrayNotHasKey('montant', $data);
        self::assertArrayNotHasKey('dateEnvoi', $data);
        self::assertNotEmpty($data['createdAt']);
        self::assertSame(1, $this->em()->getRepository(Commande::class)->count());
    }

    public function testLaDateDeCommandeEnvoyeeEstIgnoreePourUneCommandeDEvenement(): void
    {
        $iri = $this->creerCommande(self::payloadCommande($this->evenementIri, ['dateCommande' => '2030-01-01']));

        self::assertSame('2026-06-13', $this->client->request('GET', $iri)->toArray()['dateCommande']);
    }

    public function testCreationDUneCommandeEnLigne(): void
    {
        $response = $this->client->request('POST', '/api/commandes', ['json' => self::payloadCommandeEnLigne(['montant' => '79.9'])]);

        self::assertResponseStatusCodeSame(201);
        self::assertJsonContains([
            'canal' => 'instagram',
            'dateCommande' => '2026-11-03',
            'montant' => '79.90',
        ]);
        // Les valeurs null sont omises de la réponse (skip_null_values d'API Platform).
        self::assertArrayNotHasKey('evenement', $response->toArray());
    }

    public function testLesChampsEnLectureSeuleSontIgnores(): void
    {
        $response = $this->client->request('POST', '/api/commandes', ['json' => self::payloadCommandeEnLigne([
            'createdAt' => '2000-01-01T00:00:00+00:00',
        ])]);

        self::assertResponseStatusCodeSame(201);
        self::assertStringStartsNotWith('2000-01-01', $response->toArray()['createdAt']);
    }

    public function testEvenementInexistantRefuse(): void
    {
        $this->client->request('POST', '/api/commandes', ['json' => self::payloadCommande('/api/evenements/999999')]);

        self::assertContains($this->client->getResponse()->getStatusCode(), [400, 422]);
        self::assertSame(0, $this->em()->getRepository(Commande::class)->count());
    }

    public function testModificationPartielle(): void
    {
        $iri = $this->creerCommande(self::payloadCommande($this->evenementIri));

        $this->client->request('PATCH', $iri, [
            'headers' => self::PATCH,
            'json' => ['statut' => 'envoyee', 'dateEnvoi' => '2026-06-20', 'numeroSuivi' => ' 6A12345678901 '],
        ]);

        self::assertResponseIsSuccessful();
        $data = $this->client->request('GET', $iri)->toArray();
        self::assertSame('envoyee', $data['statut']);
        self::assertSame('2026-06-20', $data['dateEnvoi']);
        self::assertSame('6A12345678901', $data['numeroSuivi']);
        // Champs non envoyés conservés, dont la relation et la date de commande.
        self::assertSame($this->evenementIri, $data['evenement']);
        self::assertSame('2026-06-13', $data['dateCommande']);
        self::assertSame('Aïssatou Diallo', $data['clientNom']);
    }

    public function testPassageDUnStandAUneCommandeEnLigne(): void
    {
        $iri = $this->creerCommande(self::payloadCommande($this->evenementIri));

        $this->client->request('PATCH', $iri, [
            'headers' => self::PATCH,
            'json' => ['canal' => 'site', 'evenement' => null, 'dateCommande' => '2026-11-01', 'montant' => '45.00', 'deadline' => null],
        ]);

        self::assertResponseIsSuccessful();
        self::assertJsonContains(['canal' => 'site', 'dateCommande' => '2026-11-01', 'montant' => '45.00']);
        $data = $this->client->request('GET', $iri)->toArray();
        self::assertArrayNotHasKey('evenement', $data);
        self::assertArrayNotHasKey('deadline', $data);
    }

    public function testLeChangementDeDateDeLEvenementRepercuteSurSesCommandes(): void
    {
        $commandeIri = $this->creerCommande(self::payloadCommande($this->evenementIri, ['deadline' => null]));
        $enLigneIri = $this->creerCommande(self::payloadCommandeEnLigne());

        $this->client->request('PATCH', $this->evenementIri, [
            'headers' => self::PATCH,
            'json' => ['dateDebut' => '2026-06-20', 'dateFin' => '2026-06-21'],
        ]);

        self::assertResponseIsSuccessful();
        self::assertSame('2026-06-20', $this->client->request('GET', $commandeIri)->toArray()['dateCommande']);
        // Une commande en ligne n'est pas concernée.
        self::assertSame('2026-11-03', $this->client->request('GET', $enLigneIri)->toArray()['dateCommande']);
    }

    public function testSuppression(): void
    {
        $iri = $this->creerCommande(self::payloadCommande($this->evenementIri));

        $this->client->request('DELETE', $iri);
        self::assertResponseStatusCodeSame(204);

        $this->client->request('GET', $iri);
        self::assertResponseStatusCodeSame(404);
    }

    public function testSupprimerUnEvenementSupprimeSesCommandesMaisPasLesAutres(): void
    {
        $this->creerCommande(self::payloadCommande($this->evenementIri));
        $this->creerCommande(self::payloadCommande($this->evenementIri, ['clientNom' => 'Moussa Keita']));
        $enLigneIri = $this->creerCommande(self::payloadCommandeEnLigne());

        $this->client->request('DELETE', $this->evenementIri);

        self::assertResponseStatusCodeSame(204);
        self::assertSame(1, $this->em()->getRepository(Commande::class)->count());
        $this->client->request('GET', $enLigneIri);
        self::assertResponseIsSuccessful();
    }

    public function testPutNonSupporte(): void
    {
        $iri = $this->creerCommande(self::payloadCommandeEnLigne());

        $this->client->request('PUT', $iri, ['json' => self::payloadCommandeEnLigne()]);

        self::assertResponseStatusCodeSame(405);
    }
}
