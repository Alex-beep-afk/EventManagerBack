<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use Psr\Clock\ClockInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

final class FuseauHoraireTest extends KernelTestCase
{
    public function testLApplicationEstALHeureDeParisMemeSiLeServeurEstEnUtc(): void
    {
        date_default_timezone_set('UTC');

        self::bootKernel();

        self::assertSame('Europe/Paris', date_default_timezone_get());
        self::assertSame('Europe/Paris', self::getContainer()->get(ClockInterface::class)->now()->getTimezone()->getName());
    }
}
