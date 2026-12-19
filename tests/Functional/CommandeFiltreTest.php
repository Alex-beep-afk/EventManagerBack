<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use PHPUnit\Framework\Attributes\DataProvider;

final class CommandeFiltreTest extends FunctionalTestCase
{
    private const string FESTIVAL = '/api/evenements/1';
    private const string MARCHE = '/api/evenements/2';

    protected function setUp(): void
    {
        parent::setUp();
        $this->clientAuthentifie();

        // Identifiants prévisibles (tables vidées par TRUNCATE) : Festival = 1, Marché = 2.
        $this->creerEvenement(['titre' => 'Festival Afro', 'dateDebut' => '2026-06-13', 'dateFin' => '2026-06-14']);
        $this->creerEvenement(['titre' => 'Marché de Noël', 'dateDebut' => '2025-12-06', 'dateFin' => '2025-12-07']);

        $this->creerCommande(self::payloadCommande(self::FESTIVAL, ['clientNom' => 'Aïssatou Diallo', 'deadline' => '2026-06-30']));
        $this->creerCommande(self::payloadCommande(self::FESTIVAL, ['clientNom' => 'Moussa Keita', 'deadline' => null,
            'statut' => 'envoyee', 'dateEnvoi' => '2026-06-18']));
        $this->creerCommande(self::payloadCommande(self::MARCHE, ['clientNom' => 'Fatou Ndiaye', 'deadline' => '2025-12-20']));
        $this->creerCommande(self::payloadCommandeEnLigne(['clientNom' => 'Paul Ngoma', 'canal' => 'instagram',
            'dateCommande' => '2026-11-03', 'deadline' => '2026-11-12']));
        $this->creerCommande(self::payloadCommandeEnLigne(['clientNom' => 'Awa Cissé', 'canal' => 'whatsapp',
            'dateCommande' => '2026-11-18', 'deadline' => '2026-12-03', 'statut' => 'faite']));
    }

    public function testCollectionTrieeParDeadlineCroissanteParDefautSansDeadlineEnDernier(): void
    {
        $data = $this->client->request('GET', '/api/commandes')->toArray();

        self::assertResponseIsSuccessful();
        self::assertSame(5, $data['totalItems']);
        self::assertSame(['Fatou Ndiaye', 'Aïssatou Diallo', 'Paul Ngoma', 'Awa Cissé', 'Moussa Keita'], array_column($data['member'], 'clientNom'));
    }

    /**
     * @return iterable<string, array{string, list<string>}>
     */
    public static function filtres(): iterable
    {
        yield 'client partiel' => ['clientNom=diallo', ['Aïssatou Diallo']];
        yield 'client insensible à la casse' => ['clientNom=AWA', ['Awa Cissé']];
        yield 'client sans accent' => ['clientNom=aissatou', ['Aïssatou Diallo']];
        yield 'statut exact' => ['statut=envoyee', ['Moussa Keita']];
        yield 'canal événement' => ['canal=evenement', ['Fatou Ndiaye', 'Aïssatou Diallo', 'Moussa Keita']];
        yield 'canal en ligne' => ['canal=instagram', ['Paul Ngoma']];
        yield 'événement (IRI)' => ['evenement='.self::FESTIVAL, ['Aïssatou Diallo', 'Moussa Keita']];
        yield 'autre événement' => ['evenement='.self::MARCHE, ['Fatou Ndiaye']];
        yield 'filtres combinés' => ['evenement='.self::FESTIVAL.'&statut=passee', ['Aïssatou Diallo']];
        yield 'aucun résultat' => ['clientNom=inconnu', []];
    }

    /**
     * @param list<string> $clientsAttendus
     */
    #[DataProvider('filtres')]
    public function testFiltre(string $query, array $clientsAttendus): void
    {
        $data = $this->client->request('GET', '/api/commandes?'.$query)->toArray();

        self::assertResponseIsSuccessful();
        $clients = array_column($data['member'], 'clientNom');
        // Le tri secondaire (id) n'est garanti que pour les tris explicites : on compare l'ensemble pour les filtres.
        if (str_contains($query, 'order[')) {
            self::assertSame($clientsAttendus, $clients);
        } else {
            self::assertEqualsCanonicalizing($clientsAttendus, $clients);
        }
    }

    public function testTriExpliciteParDeadline(): void
    {
        $croissant = ['Fatou Ndiaye', 'Aïssatou Diallo', 'Paul Ngoma', 'Awa Cissé', 'Moussa Keita'];

        // Sans deadline (Moussa) : en dernier en croissant, en premier en décroissant.
        foreach (['asc' => $croissant, 'desc' => array_reverse($croissant)] as $sens => $attendus) {
            $data = $this->client->request('GET', '/api/commandes?order[deadline]='.$sens)->toArray();
            self::assertSame($attendus, array_column($data['member'], 'clientNom'), $sens);
        }
    }

    public function testLaPaginationParcourtChaqueCommandeUneSeuleFoisMalgreLesEgalites(): void
    {
        $ids = [];
        for ($page = 1; $page <= 5; ++$page) {
            $data = $this->client->request('GET', "/api/commandes?order[dateCommande]=asc&itemsPerPage=1&page=$page")->toArray();
            $ids[] = $data['member'][0]['id'];
        }

        // 1 et 2 ont la même date (début du Festival) : départagées par l'id.
        self::assertSame([3, 1, 2, 4, 5], $ids);
    }

    public function testTriParDateDeCommandeDecroissante(): void
    {
        $data = $this->client->request('GET', '/api/commandes?order[dateCommande]=desc')->toArray();

        // Les deux commandes du Festival partagent la même date (début de l'événement) : on vérifie les dates.
        self::assertSame(
            ['2026-11-18', '2026-11-03', '2026-06-13', '2026-06-13', '2025-12-06'],
            array_column($data['member'], 'dateCommande'),
        );
    }

    public function testPagination(): void
    {
        $data = $this->client->request('GET', '/api/commandes?itemsPerPage=2&page=2')->toArray();

        self::assertSame(5, $data['totalItems']);
        self::assertCount(2, $data['member']);
    }
}
