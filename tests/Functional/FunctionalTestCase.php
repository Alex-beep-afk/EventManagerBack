<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use ApiPlatform\Test\ApiTestCase;
use ApiPlatform\Test\Client;
use App\Entity\User;
use Doctrine\ORM\EntityManagerInterface;
use Lexik\Bundle\JWTAuthenticationBundle\Services\JWTTokenManagerInterface;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

/**
 * Base des tests fonctionnels : base "_test" vidée avant chaque test, helpers d'authentification.
 */
abstract class FunctionalTestCase extends ApiTestCase
{
    protected const string EMAIL = 'test@afrodreamz.local';
    protected const string PASSWORD = 'MotDePasse-De-Test-2026';

    protected Client $client;

    protected function setUp(): void
    {
        $this->client = static::createClient();

        // Isolation des tests : chaque test part d'une base vide.
        // TRUNCATE remet aussi les identifiants à 1 ; il est refusé sur une table référencée par une clé étrangère active.
        $connexion = $this->em()->getConnection();
        $connexion->executeStatement('SET FOREIGN_KEY_CHECKS = 0');
        foreach (['commande', 'evenement', 'app_user'] as $table) {
            $connexion->executeStatement('TRUNCATE TABLE '.$table);
        }
        $connexion->executeStatement('SET FOREIGN_KEY_CHECKS = 1');
        // Le compteur de tentatives de connexion survit d'un test à l'autre (cache sur disque).
        static::getContainer()->get('cache.rate_limiter')->clear();
    }

    protected function em(): EntityManagerInterface
    {
        return static::getContainer()->get(EntityManagerInterface::class);
    }

    protected function creerUtilisateur(string $email = self::EMAIL, string $password = self::PASSWORD): User
    {
        $user = (new User())->setEmail($email);
        $user->setPassword(static::getContainer()->get(UserPasswordHasherInterface::class)->hashPassword($user, $password));

        $this->em()->persist($user);
        $this->em()->flush();

        return $user;
    }

    /**
     * Client authentifié par un JWT valide (sans passer par /api/login, testé à part).
     */
    protected function clientAuthentifie(): Client
    {
        $token = static::getContainer()->get(JWTTokenManagerInterface::class)->create($this->creerUtilisateur());
        $this->client->setDefaultOptions(['auth_bearer' => $token, 'headers' => ['accept' => 'application/ld+json']]);

        return $this->client;
    }

    /**
     * @param array<string, mixed> $surcharges
     *
     * @return array<string, mixed>
     */
    protected static function payloadEvenement(array $surcharges = []): array
    {
        return array_replace([
            'titre' => 'Festival Afro',
            'description' => 'Stand n°12, plein soleil',
            'dateDebut' => '2026-06-13',
            'dateFin' => '2026-06-14',
            'organisateurNom' => 'Asso Kanaga',
            'organisateurContact' => 'contact@kanaga.fr',
            'lieu' => 'Parc de la Tête d\'Or',
            'ville' => 'Lyon',
            'prix' => '150.00',
            'coutRepas' => '30.50',
            'coutDeplacement' => '45.00',
            'coutHebergement' => '0.00',
            // CA calculé : 620 + 200 = 820.
            'paiementCb' => '620.00',
            'paiementEspeces' => '200.00',
        ], $surcharges);
    }

    /**
     * Crée un événement via l'API et renvoie son IRI.
     *
     * @param array<string, mixed> $surcharges
     */
    protected function creerEvenement(array $surcharges = []): string
    {
        $response = $this->client->request('POST', '/api/evenements', ['json' => self::payloadEvenement($surcharges)]);
        self::assertResponseStatusCodeSame(201);

        return $response->toArray()['@id'];
    }

    /**
     * Commande prise sur un stand (canal « evenement ») : il faut passer l'IRI de l'événement.
     *
     * @param array<string, mixed> $surcharges
     *
     * @return array<string, mixed>
     */
    protected static function payloadCommande(string $evenementIri, array $surcharges = []): array
    {
        return array_replace([
            'canal' => 'evenement',
            'evenement' => $evenementIri,
            'statut' => 'passee',
            'clientNom' => 'Aïssatou Diallo',
            'article' => 'Robe wax taille M',
            'description' => 'Motif bleu/orange',
            'adresse' => '12 rue des Lilas, 75019 Paris',
            'telephone' => '06 12 34 56 78',
            'email' => 'aissatou@example.com',
            'deadline' => '2026-06-30',
        ], $surcharges);
    }

    /**
     * Commande en ligne : pas d'événement, date de commande et montant obligatoires.
     *
     * @param array<string, mixed> $surcharges
     *
     * @return array<string, mixed>
     */
    protected static function payloadCommandeEnLigne(array $surcharges = []): array
    {
        return array_replace([
            'canal' => 'instagram',
            'dateCommande' => '2026-11-03',
            'montant' => '79.00',
            'statut' => 'passee',
            'clientNom' => 'Paul Ngoma',
            'article' => 'Chemise wax L',
            'adresse' => '22 rue de Brest, 35000 Rennes',
            'telephone' => '07 21 43 65 87',
        ], $surcharges);
    }

    /**
     * Crée une commande via l'API et renvoie son IRI.
     *
     * @param array<string, mixed> $payload
     */
    protected function creerCommande(array $payload): string
    {
        $response = $this->client->request('POST', '/api/commandes', ['json' => $payload]);
        self::assertResponseStatusCodeSame(201);

        return $response->toArray()['@id'];
    }
}
