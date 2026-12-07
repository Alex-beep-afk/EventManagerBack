<?php

declare(strict_types=1);

namespace App\Tests\Unit\Serializer;

use App\Serializer\StrictDateDenormalizer;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Serializer\Exception\NotNormalizableValueException;
use Symfony\Component\Serializer\Normalizer\DateTimeNormalizer;
use Symfony\Component\Serializer\Serializer;

final class StrictDateDenormalizerTest extends TestCase
{
    private const array CONTEXTE = [DateTimeNormalizer::FORMAT_KEY => '!Y-m-d'];

    private Serializer $serializer;

    protected function setUp(): void
    {
        // Même ordre que dans l'application : le dénormaliseur strict passe avant celui de Symfony.
        $this->serializer = new Serializer([new StrictDateDenormalizer(), new DateTimeNormalizer()]);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function datesInexistantes(): iterable
    {
        yield '30 février' => ['2026-02-30'];
        yield '29 février non bissextile' => ['2027-02-29'];
        yield '31 juin' => ['2026-06-31'];
        yield 'mois 13' => ['2026-13-01'];
        yield 'mois 0' => ['2026-00-10'];
        yield 'jour 0' => ['2026-06-00'];
    }

    #[DataProvider('datesInexistantes')]
    public function testDateInexistanteRefusee(string $date): void
    {
        $this->expectException(NotNormalizableValueException::class);
        $this->expectExceptionMessage(\sprintf('La date "%s" est invalide', $date));

        $this->serializer->denormalize($date, \DateTimeImmutable::class, null, self::CONTEXTE);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function datesValides(): iterable
    {
        yield 'jour ordinaire' => ['2026-06-13'];
        yield '29 février bissextile' => ['2028-02-29'];
        yield '31 décembre' => ['2026-12-31'];
        yield '1er janvier' => ['2026-01-01'];
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function heuresInexistantes(): iterable
    {
        yield '25 heures' => ['25:00'];
        yield 'minuit noté 24:00' => ['24:00'];
        yield '60 minutes' => ['23:60'];
    }

    #[DataProvider('heuresInexistantes')]
    public function testHeureInexistanteRefuseeAvecMessageDHeure(string $heure): void
    {
        $this->expectException(NotNormalizableValueException::class);
        $this->expectExceptionMessage(\sprintf('L\'heure "%s" est invalide (attendu : une heure réelle au format "H:i")', $heure));

        $this->serializer->denormalize($heure, \DateTimeImmutable::class, null, [DateTimeNormalizer::FORMAT_KEY => '!H:i']);
    }

    public function testHeureValideAcceptee(): void
    {
        $resultat = $this->serializer->denormalize('23:59', \DateTimeImmutable::class, null, [DateTimeNormalizer::FORMAT_KEY => '!H:i']);

        self::assertInstanceOf(\DateTimeImmutable::class, $resultat);
        self::assertSame('1970-01-01 23:59', $resultat->format('Y-m-d H:i'));
    }

    #[DataProvider('datesValides')]
    public function testDateValideAcceptee(string $date): void
    {
        $resultat = $this->serializer->denormalize($date, \DateTimeImmutable::class, null, self::CONTEXTE);

        self::assertInstanceOf(\DateTimeImmutable::class, $resultat);
        self::assertSame($date.' 00:00:00', $resultat->format('Y-m-d H:i:s'));
    }

    public function testTypeDateTimeMutableConserve(): void
    {
        $resultat = $this->serializer->denormalize('2026-06-13', \DateTime::class, null, self::CONTEXTE);

        self::assertInstanceOf(\DateTime::class, $resultat);
    }

    public function testFormatIllisibleLaisseAuNormaliseurSymfony(): void
    {
        // Échec de parsing complet (pas un simple avertissement) : message standard de Symfony.
        $this->expectException(NotNormalizableValueException::class);
        $this->expectExceptionMessage('Parsing datetime string "13/06/2026"');

        $this->serializer->denormalize('13/06/2026', \DateTimeImmutable::class, null, self::CONTEXTE);
    }

    public function testSansFormatExpliciteNonApplique(): void
    {
        $denormalizer = new StrictDateDenormalizer();

        self::assertFalse($denormalizer->supportsDenormalization('2026-02-30', \DateTimeImmutable::class));
        self::assertFalse($denormalizer->supportsDenormalization(1234, \DateTimeImmutable::class, null, self::CONTEXTE));
        self::assertFalse($denormalizer->supportsDenormalization('2026-02-30', \stdClass::class, null, self::CONTEXTE));
        self::assertTrue($denormalizer->supportsDenormalization('2026-02-30', \DateTimeImmutable::class, null, self::CONTEXTE));
    }
}
