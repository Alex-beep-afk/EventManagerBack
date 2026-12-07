<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Entity\Evenement;

final class EvenementCrudTest extends FunctionalTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->clientAuthentifie();
    }

    public function testCreation(): void
    {
        $response = $this->client->request('POST', '/api/evenements', ['json' => self::payloadEvenement()]);

        self::assertResponseStatusCodeSame(201);
        self::assertResponseHeaderSame('content-type', 'application/ld+json');
        self::assertJsonContains([
            '@type' => 'Evenement',
            'titre' => 'Festival Afro',
            'dateDebut' => '2026-06-13',
            'dateFin' => '2026-06-14',
            'ville' => 'Lyon',
            'prix' => '150.00',
            'paiementCb' => '620.00',
            'paiementEspeces' => '200.00',
            'chiffreAffaires' => '820.00',
            'statut' => 'prevu',
            'marge' => '594.50',
        ]);

        $data = $response->toArray();
        self::assertNotEmpty($data['createdAt']);
        self::assertSame($data['createdAt'], $data['updatedAt']);
        self::assertSame(1, $this->em()->getRepository(Evenement::class)->count());
    }

    public function testLesMontantsSontRenvoyesEnChainesADeuxDecimales(): void
    {
        $iri = $this->creerEvenement(['prix' => '150', 'coutRepas' => '0', 'paiementCb' => '1000.5', 'paiementEspeces' => '0']);

        $data = $this->client->request('GET', $iri)->toArray();

        self::assertSame('150.00', $data['prix']);
        self::assertSame('0.00', $data['coutRepas']);
        self::assertSame('1000.50', $data['paiementCb']);
        self::assertSame('0.00', $data['paiementEspeces']);
        self::assertSame('1000.50', $data['chiffreAffaires']);
        self::assertSame('805.50', $data['marge']);
    }

    public function testLesChampsEnLectureSeuleSontIgnores(): void
    {
        $response = $this->client->request('POST', '/api/evenements', ['json' => self::payloadEvenement([
            'marge' => '1000000.00',
            'chiffreAffaires' => '999999.00',
            'createdAt' => '2000-01-01T00:00:00+00:00',
            'updatedAt' => '2000-01-01T00:00:00+00:00',
        ])]);

        self::assertResponseStatusCodeSame(201);
        $data = $response->toArray();
        self::assertSame('594.50', $data['marge']);
        self::assertSame('820.00', $data['chiffreAffaires'], 'Le CA est toujours CB + espèces, jamais la valeur envoyée.');
        self::assertStringStartsNotWith('2000-01-01', $data['createdAt']);
        self::assertStringStartsNotWith('2000-01-01', $data['updatedAt']);
    }

    public function testIdentifiantDansLeCorpsRefuse(): void
    {
        $this->client->request('POST', '/api/evenements', ['json' => self::payloadEvenement(['id' => 999])]);

        self::assertResponseStatusCodeSame(400);
        self::assertSame(0, $this->em()->getRepository(Evenement::class)->count());
    }

    public function testLesDatesSontAuFormatJourSansHeure(): void
    {
        $iri = $this->creerEvenement(['dateDebut' => '2026-01-10', 'dateFin' => '2026-07-20']);

        // Hiver et été : aucun fuseau / heure d'été ne doit apparaître ni décaler le jour.
        $data = $this->client->request('GET', $iri)->toArray();
        self::assertSame('2026-01-10', $data['dateDebut']);
        self::assertSame('2026-07-20', $data['dateFin']);
    }

    public function testLesHeuresSontAuFormatHeuresMinutes(): void
    {
        $iri = $this->creerEvenement(['heureDebut' => '09:30', 'heureFin' => '18:00']);

        $data = $this->client->request('GET', $iri)->toArray();
        self::assertSame('09:30', $data['heureDebut']);
        self::assertSame('18:00', $data['heureFin']);
    }

    public function testLesHeuresAbsentesSontOmisesEtPeuventEtreRetirees(): void
    {
        $iri = $this->creerEvenement();
        self::assertArrayNotHasKey('heureDebut', $this->client->request('GET', $iri)->toArray());

        $this->client->request('PATCH', $iri, [
            'json' => ['heureDebut' => '10:00'],
            'headers' => ['content-type' => 'application/merge-patch+json'],
        ]);
        self::assertSame('10:00', $this->client->request('GET', $iri)->toArray()['heureDebut']);

        $this->client->request('PATCH', $iri, [
            'json' => ['heureDebut' => null],
            'headers' => ['content-type' => 'application/merge-patch+json'],
        ]);
        self::assertResponseIsSuccessful();
        self::assertArrayNotHasKey('heureDebut', $this->client->request('GET', $iri)->toArray());
    }

    public function testEvenementDUnJourQuelQueSoitLOrdreDesChamps(): void
    {
        $payload = self::payloadEvenement(['dateDebut' => '2026-06-13', 'dateFin' => '2026-06-13']);
        // dateFin désérialisée avant dateDebut.
        $payload = ['dateFin' => $payload['dateFin']] + $payload;

        $this->client->request('POST', '/api/evenements', ['json' => $payload]);

        self::assertResponseStatusCodeSame(201);
    }

    public function testLecture(): void
    {
        $iri = $this->creerEvenement();

        $this->client->request('GET', $iri);

        self::assertResponseIsSuccessful();
        self::assertJsonContains(['@id' => $iri, 'titre' => 'Festival Afro', 'description' => 'Stand n°12, plein soleil']);
    }

    public function testLectureInexistante(): void
    {
        $this->client->request('GET', '/api/evenements/999999');

        self::assertResponseStatusCodeSame(404);
    }

    public function testFormatJsonSimple(): void
    {
        $iri = $this->creerEvenement();

        $response = $this->client->request('GET', $iri, ['headers' => ['accept' => 'application/json']]);

        self::assertResponseHeaderSame('content-type', 'application/json');
        self::assertArrayNotHasKey('@id', $response->toArray());
        self::assertSame('594.50', $response->toArray()['marge']);
    }

    public function testModificationPartielle(): void
    {
        $iri = $this->creerEvenement();
        $avant = $this->client->request('GET', $iri)->toArray();
        // updated_at est un TIMESTAMP(0) (précision à la seconde) : il faut changer de seconde pour voir la différence.
        sleep(1);

        $this->client->request('PATCH', $iri, [
            'headers' => ['content-type' => 'application/merge-patch+json'],
            'json' => ['statut' => 'termine', 'paiementEspeces' => '380.00'],
        ]);

        self::assertResponseIsSuccessful();
        $apres = $this->client->request('GET', $iri)->toArray();
        self::assertSame('termine', $apres['statut']);
        // Un seul paiement modifié : le CA est recalculé avec l'autre, conservé (620 + 380).
        self::assertSame('620.00', $apres['paiementCb']);
        self::assertSame('1000.00', $apres['chiffreAffaires']);
        self::assertSame('774.50', $apres['marge']);
        // Champs non envoyés conservés.
        self::assertSame($avant['titre'], $apres['titre']);
        self::assertSame($avant['prix'], $apres['prix']);
        // Horodatage.
        self::assertSame($avant['createdAt'], $apres['createdAt']);
        self::assertGreaterThan(new \DateTimeImmutable($avant['updatedAt']), new \DateTimeImmutable($apres['updatedAt']));
    }

    public function testModificationAvecMauvaisContentTypeRefusee(): void
    {
        $iri = $this->creerEvenement();

        $this->client->request('PATCH', $iri, ['headers' => ['content-type' => 'application/ld+json'], 'json' => ['statut' => 'termine']]);

        self::assertResponseStatusCodeSame(415);
    }

    public function testPutNonSupporte(): void
    {
        $iri = $this->creerEvenement();

        $this->client->request('PUT', $iri, ['json' => self::payloadEvenement()]);

        self::assertResponseStatusCodeSame(405);
    }

    public function testSuppression(): void
    {
        $iri = $this->creerEvenement();

        $this->client->request('DELETE', $iri);
        self::assertResponseStatusCodeSame(204);

        $this->client->request('GET', $iri);
        self::assertResponseStatusCodeSame(404);
        self::assertSame(0, $this->em()->getRepository(Evenement::class)->count());
    }
}
