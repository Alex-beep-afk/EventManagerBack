<?php

declare(strict_types=1);

namespace App\Tests\Unit\Entity;

use App\Entity\User;
use PHPUnit\Framework\TestCase;

final class UserTest extends TestCase
{
    public function testEmailNormaliseEnMinusculesSansEspaces(): void
    {
        $user = (new User())->setEmail('  Alice.Dupont@Example.FR ');

        self::assertSame('alice.dupont@example.fr', $user->getEmail());
        self::assertSame('alice.dupont@example.fr', $user->getUserIdentifier());
    }

    public function testNormaliserEmailGereLesCaracteresAccentues(): void
    {
        self::assertSame('éloïse@exemple.fr', User::normaliserEmail(" ÉLOÏSE@Exemple.FR\n"));
    }

    public function testIdentifiantVideSiAucunEmail(): void
    {
        self::assertSame('', (new User())->getUserIdentifier());
    }

    public function testRoleUserToujoursPresentEtSansDoublon(): void
    {
        self::assertSame(['ROLE_USER'], (new User())->getRoles());

        $user = (new User())->setRoles(['ROLE_ADMIN', 'ROLE_USER']);
        self::assertSame(['ROLE_ADMIN', 'ROLE_USER'], $user->getRoles());
    }

    public function testLaSerialisationNExposePasLeHash(): void
    {
        $hash = '$2y$13$abcdefghijklmnopqrstuuJ3Xk1mY7Qd0gXo0yVv9nY9qkqNwYxO';
        $user = (new User())->setEmail('a@b.fr')->setPassword($hash);

        $serialise = serialize($user);

        self::assertStringNotContainsString($hash, $serialise);
        self::assertStringContainsString(hash('crc32c', $hash), $serialise);
        // L'objet en mémoire garde bien son hash.
        self::assertSame($hash, $user->getPassword());
    }
}
