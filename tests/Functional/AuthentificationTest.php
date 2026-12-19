<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use PHPUnit\Framework\Attributes\DataProvider;

final class AuthentificationTest extends FunctionalTestCase
{
    public function testLoginRenvoieUnTokenUtilisable(): void
    {
        $this->creerUtilisateur();

        $response = $this->client->request('POST', '/api/login', ['json' => ['email' => self::EMAIL, 'password' => self::PASSWORD]]);

        self::assertResponseIsSuccessful();
        $token = $response->toArray()['token'] ?? null;
        self::assertIsString($token);

        $this->client->request('GET', '/api/evenements', ['auth_bearer' => $token]);
        self::assertResponseIsSuccessful();
    }

    public function testLoginInsensibleALaCasseEtAuxEspacesDeLEmail(): void
    {
        $this->creerUtilisateur();

        $response = $this->client->request('POST', '/api/login', ['json' => ['email' => '  Test@AfroDreamz.LOCAL ', 'password' => self::PASSWORD]]);

        self::assertResponseIsSuccessful();
        $token = $response->toArray()['token'];

        // Le token (identifiant normalisé) reste utilisable.
        $this->client->request('GET', '/api/evenements', ['auth_bearer' => $token]);
        self::assertResponseIsSuccessful();
    }

    public function testLoginAvecEmailEnMajusculesEtMauvaisMotDePasseRefuse(): void
    {
        $this->creerUtilisateur();

        $this->client->request('POST', '/api/login', ['json' => ['email' => 'TEST@AFRODREAMZ.LOCAL', 'password' => 'mauvais']]);

        self::assertResponseStatusCodeSame(401);
    }

    /**
     * @return iterable<string, array{array<string, string>}>
     */
    public static function identifiantsInvalides(): iterable
    {
        yield 'mauvais mot de passe' => [['email' => self::EMAIL, 'password' => 'mauvais']];
        yield 'compte inconnu' => [['email' => 'inconnu@afrodreamz.local', 'password' => self::PASSWORD]];
    }

    /**
     * @param array<string, string> $identifiants
     */
    #[DataProvider('identifiantsInvalides')]
    public function testLoginRefuse(array $identifiants): void
    {
        $this->creerUtilisateur();

        $response = $this->client->request('POST', '/api/login', ['json' => $identifiants]);

        self::assertResponseStatusCodeSame(401);
        self::assertArrayNotHasKey('token', $response->toArray(false));
    }

    public function testLoginBloqueApresCinqEchecs(): void
    {
        $this->creerUtilisateur();
        $login = fn (string $email, string $password) => $this->client->request('POST', '/api/login', ['json' => ['email' => $email, 'password' => $password]]);

        for ($i = 0; $i < 5; ++$i) {
            $login(self::EMAIL, 'mauvais');
            self::assertResponseStatusCodeSame(401);
        }

        // Même le bon mot de passe est refusé pendant le blocage.
        $response = $login(self::EMAIL, self::PASSWORD);
        self::assertResponseStatusCodeSame(429);
        self::assertSame('Trop de tentatives de connexion. Réessaie dans quelques minutes.', $response->toArray(false)['message']);

        // Le blocage vise cet email : un autre compte reste accessible.
        $this->creerUtilisateur('autre@afrodreamz.local');
        $login('autre@afrodreamz.local', self::PASSWORD);
        self::assertResponseIsSuccessful();
    }

    public function testUneConnexionReussieRemetLeCompteurAZero(): void
    {
        $this->creerUtilisateur();

        foreach (['mauvais', 'mauvais', 'mauvais', 'mauvais', self::PASSWORD, 'mauvais', 'mauvais', self::PASSWORD] as $password) {
            $this->client->request('POST', '/api/login', ['json' => ['email' => self::EMAIL, 'password' => $password]]);
            self::assertResponseStatusCodeSame(self::PASSWORD === $password ? 200 : 401);
        }
    }

    public function testLoginSansCorpsJsonRefuse(): void
    {
        $this->client->request('POST', '/api/login', ['headers' => ['content-type' => 'application/json'], 'body' => 'pas du json']);

        self::assertResponseStatusCodeSame(400);
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function routesProtegees(): iterable
    {
        yield 'collection' => ['GET', '/api/evenements'];
        yield 'item' => ['GET', '/api/evenements/1'];
        yield 'création' => ['POST', '/api/evenements'];
        yield 'modification' => ['PATCH', '/api/evenements/1'];
        yield 'suppression' => ['DELETE', '/api/evenements/1'];
        yield 'commandes : collection' => ['GET', '/api/commandes'];
        yield 'commandes : item' => ['GET', '/api/commandes/1'];
        yield 'commandes : création' => ['POST', '/api/commandes'];
        yield 'commandes : modification' => ['PATCH', '/api/commandes/1'];
        yield 'commandes : suppression' => ['DELETE', '/api/commandes/1'];
    }

    #[DataProvider('routesProtegees')]
    public function testRoutesInaccessiblesSansToken(string $methode, string $url): void
    {
        $this->client->request($methode, $url);

        self::assertResponseStatusCodeSame(401);
    }

    public function testTokenInvalideRefuse(): void
    {
        $this->client->request('GET', '/api/evenements', ['auth_bearer' => 'eyJhbGciOiJSUzI1NiJ9.faux.token']);

        self::assertResponseStatusCodeSame(401);
    }

    public function testTokenDUnCompteSupprimeRefuse(): void
    {
        $this->clientAuthentifie();
        $this->em()->getConnection()->executeStatement('DELETE FROM app_user');

        $this->client->request('GET', '/api/evenements');

        self::assertResponseStatusCodeSame(401);
    }

    public function testDocumentationPubliqueEnDev(): void
    {
        $this->client->request('GET', '/api/docs', ['headers' => ['accept' => 'application/vnd.openapi+json']]);

        self::assertResponseIsSuccessful();
    }
}
