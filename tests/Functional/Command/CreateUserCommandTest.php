<?php

declare(strict_types=1);

namespace App\Tests\Functional\Command;

use App\Entity\User;
use App\Tests\Functional\FunctionalTestCase;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

final class CreateUserCommandTest extends FunctionalTestCase
{
    private CommandTester $tester;

    protected function setUp(): void
    {
        parent::setUp();
        $this->tester = new CommandTester((new Application(self::$kernel))->find('app:user:create'));
    }

    public function testCreationDUnCompte(): void
    {
        $this->tester->setInputs([self::PASSWORD, self::PASSWORD]);

        $code = $this->tester->execute(['email' => '  Nouveau@AfroDreamz.local ']);

        self::assertSame(Command::SUCCESS, $code, $this->tester->getDisplay());
        self::assertStringContainsString('nouveau@afrodreamz.local', $this->tester->getDisplay());

        $user = $this->em()->getRepository(User::class)->findOneBy(['email' => 'nouveau@afrodreamz.local']);
        self::assertInstanceOf(User::class, $user);
        self::assertNotSame(self::PASSWORD, $user->getPassword(), 'Le mot de passe doit être hashé.');
        self::assertTrue(static::getContainer()->get(UserPasswordHasherInterface::class)->isPasswordValid($user, self::PASSWORD));
        self::assertSame(['ROLE_USER'], $user->getRoles());

        // Le compte créé peut se connecter.
        $this->client->request('POST', '/api/login', ['json' => ['email' => 'nouveau@afrodreamz.local', 'password' => self::PASSWORD]]);
        self::assertResponseIsSuccessful();
    }

    public function testConfirmationDifferenteRefusee(): void
    {
        $this->tester->setInputs([self::PASSWORD, 'autre-mot-de-passe']);

        self::assertSame(Command::FAILURE, $this->tester->execute(['email' => self::EMAIL]));
        self::assertStringContainsString('ne correspondent pas', $this->tester->getDisplay());
        self::assertSame(0, $this->em()->getRepository(User::class)->count());
    }

    public function testMotDePasseTropCourtRefuse(): void
    {
        // 3 tentatives trop courtes : la commande abandonne (et ne boucle pas indéfiniment).
        $this->tester->setInputs(['court', 'court-2', 'court-3']);

        $exception = null;
        try {
            $this->tester->execute(['email' => self::EMAIL]);
        } catch (\RuntimeException $e) {
            $exception = $e;
        }

        self::assertNotNull($exception, 'Un mot de passe trop court aurait dû être refusé.');
        self::assertStringContainsString('au moins 12 caractères', $exception->getMessage());
        self::assertSame(0, $this->em()->getRepository(User::class)->count());
    }

    public function testEntreeFermeeNeBouclePas(): void
    {
        // Aucune saisie disponible (stdin fermé / redirigé) : échec rapide au lieu d'une boucle infinie.
        $this->tester->setInputs([]);

        $this->expectException(\RuntimeException::class);
        $this->tester->execute(['email' => self::EMAIL]);
    }

    public function testDeuxiemeTentativeValideAcceptee(): void
    {
        $this->tester->setInputs(['court', self::PASSWORD, self::PASSWORD]);

        self::assertSame(Command::SUCCESS, $this->tester->execute(['email' => self::EMAIL]), $this->tester->getDisplay());
        self::assertSame(1, $this->em()->getRepository(User::class)->count());
    }

    public function testEmailInvalideRefuse(): void
    {
        $this->tester->setInputs([self::PASSWORD, self::PASSWORD]);

        self::assertSame(Command::FAILURE, $this->tester->execute(['email' => 'pas-un-email']));
        self::assertStringContainsString('email', $this->tester->getDisplay());
        self::assertSame(0, $this->em()->getRepository(User::class)->count());
    }

    public function testEmailDejaUtiliseRefuse(): void
    {
        $this->creerUtilisateur();
        $this->tester->setInputs([self::PASSWORD, self::PASSWORD]);

        self::assertSame(Command::FAILURE, $this->tester->execute(['email' => strtoupper(self::EMAIL)]));
        self::assertStringContainsString('existe déjà', $this->tester->getDisplay());
        self::assertSame(1, $this->em()->getRepository(User::class)->count());
    }
}
