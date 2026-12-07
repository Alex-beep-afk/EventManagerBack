<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use PHPUnit\Framework\Attributes\DataProvider;

final class EvenementFiltreTest extends FunctionalTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->clientAuthentifie();

        $this->creerEvenement(['titre' => 'Festival Afro', 'ville' => 'Lyon', 'organisateurNom' => 'Asso Kanaga',
            'dateDebut' => '2026-06-13', 'dateFin' => '2026-06-14', 'paiementCb' => '600.00', 'paiementEspeces' => '220.00']);
        $this->creerEvenement(['titre' => 'Marché de Noël', 'ville' => 'Paris', 'organisateurNom' => 'Mairie du 18e',
            'dateDebut' => '2025-12-06', 'dateFin' => '2025-12-07', 'paiementCb' => '1000.00', 'paiementEspeces' => '500.00', 'statut' => 'termine']);
        $this->creerEvenement(['titre' => 'Salon Afro Beauté', 'ville' => 'Villeurbanne', 'organisateurNom' => 'Kanaga Events',
            'dateDebut' => '2025-03-01', 'dateFin' => '2025-03-01', 'paiementCb' => '0.00', 'paiementEspeces' => '300.00', 'statut' => 'annule']);
    }

    public function testCollectionTrieeParDateDebutDecroissanteParDefaut(): void
    {
        $data = $this->client->request('GET', '/api/evenements')->toArray();

        self::assertResponseIsSuccessful();
        self::assertSame(3, $data['totalItems']);
        self::assertSame(['Festival Afro', 'Marché de Noël', 'Salon Afro Beauté'], array_column($data['member'], 'titre'));
    }

    /**
     * @return iterable<string, array{string, list<string>}>
     */
    public static function filtres(): iterable
    {
        yield 'titre partiel' => ['titre=afro', ['Festival Afro', 'Salon Afro Beauté']];
        yield 'titre insensible à la casse' => ['titre=MARCHÉ', ['Marché de Noël']];
        yield 'ville partielle' => ['ville=lyon', ['Festival Afro']];
        yield 'ville partielle (sous-chaîne)' => ['ville=ville', ['Salon Afro Beauté']];
        yield 'organisateur partiel' => ['organisateurNom=kanaga', ['Festival Afro', 'Salon Afro Beauté']];
        yield 'statut exact' => ['statut=termine', ['Marché de Noël']];
        yield 'dateDebut after' => ['dateDebut[after]=2025-12-06', ['Festival Afro', 'Marché de Noël']];
        yield 'dateDebut strictly_after' => ['dateDebut[strictly_after]=2025-12-06', ['Festival Afro']];
        yield 'dateDebut before' => ['dateDebut[before]=2025-12-31', ['Marché de Noël', 'Salon Afro Beauté']];
        yield 'année 2025' => ['dateDebut[after]=2025-01-01&dateDebut[before]=2025-12-31', ['Marché de Noël', 'Salon Afro Beauté']];
        yield 'tri CA croissant' => ['order[chiffreAffaires]=asc', ['Salon Afro Beauté', 'Festival Afro', 'Marché de Noël']];
        yield 'tri CA décroissant' => ['order[chiffreAffaires]=desc', ['Marché de Noël', 'Festival Afro', 'Salon Afro Beauté']];
        yield 'tri date croissant' => ['order[dateDebut]=asc', ['Salon Afro Beauté', 'Marché de Noël', 'Festival Afro']];
        yield 'filtres combinés' => ['titre=afro&statut=prevu', ['Festival Afro']];
        yield 'aucun résultat' => ['ville=Marseille', []];
    }

    /**
     * @param list<string> $titresAttendus
     */
    #[DataProvider('filtres')]
    public function testFiltre(string $query, array $titresAttendus): void
    {
        $data = $this->client->request('GET', '/api/evenements?'.$query)->toArray();

        self::assertResponseIsSuccessful();
        self::assertSame($titresAttendus, array_column($data['member'], 'titre'));
        self::assertSame(\count($titresAttendus), $data['totalItems']);
    }

    public function testPagination(): void
    {
        $data = $this->client->request('GET', '/api/evenements?itemsPerPage=2&page=2')->toArray();

        self::assertSame(3, $data['totalItems']);
        self::assertSame(['Salon Afro Beauté'], array_column($data['member'], 'titre'));
        self::assertArrayHasKey('view', $data);
    }
}
