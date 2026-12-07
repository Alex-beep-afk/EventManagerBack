<?php

declare(strict_types=1);

namespace App\Serializer;

use Symfony\Component\Serializer\Exception\NotNormalizableValueException;
use Symfony\Component\Serializer\Normalizer\DateTimeNormalizer;
use Symfony\Component\Serializer\Normalizer\DenormalizerAwareInterface;
use Symfony\Component\Serializer\Normalizer\DenormalizerAwareTrait;
use Symfony\Component\Serializer\Normalizer\DenormalizerInterface;

/**
 * Refuse les dates et heures "impossibles" que PHP corrige silencieusement
 * (ex : "2026-02-30" devient le 2 mars, "25:00" devient 01:00 le lendemain).
 *
 * Ne s'applique qu'aux champs déclarant un format explicite (DateTimeNormalizer::FORMAT_KEY) ;
 * la conversion elle-même reste déléguée au DateTimeNormalizer de Symfony.
 */
final class StrictDateDenormalizer implements DenormalizerInterface, DenormalizerAwareInterface
{
    use DenormalizerAwareTrait;

    private const string ALREADY_CHECKED = self::class.'.checked';

    private const array TYPES = [
        \DateTimeInterface::class,
        \DateTimeImmutable::class,
        \DateTime::class,
    ];

    public function denormalize(mixed $data, string $type, ?string $format = null, array $context = []): mixed
    {
        /** @var class-string<\DateTimeImmutable|\DateTime> $class */
        $class = \DateTime::class === $type ? \DateTime::class : \DateTimeImmutable::class;
        $dateFormat = $context[DateTimeNormalizer::FORMAT_KEY];

        // Un échec de parsing complet est déjà signalé par DateTimeNormalizer : on ne traite que les avertissements.
        if (false !== $class::createFromFormat($dateFormat, $data)) {
            $erreurs = $class::getLastErrors();
            if (false !== $erreurs && $erreurs['warning_count'] > 0) {
                // Types attendus vides + message utilisateur : API Platform le reprend tel quel dans la violation (422).
                $formatAffiche = ltrim($dateFormat, '!|');
                $message = str_contains($formatAffiche, 'Y')
                    ? 'La date "%s" est invalide (attendu : une date réelle au format "%s").'
                    : 'L\'heure "%s" est invalide (attendu : une heure réelle au format "%s").';
                throw NotNormalizableValueException::createForUnexpectedDataType(
                    \sprintf($message, $data, $formatAffiche),
                    $data,
                    [],
                    $context['deserialization_path'] ?? null,
                    true,
                );
            }
        }

        return $this->denormalizer->denormalize($data, $type, $format, [self::ALREADY_CHECKED => true] + $context);
    }

    public function supportsDenormalization(mixed $data, string $type, ?string $format = null, array $context = []): bool
    {
        return \is_string($data)
            && \in_array($type, self::TYPES, true)
            && \is_string($context[DateTimeNormalizer::FORMAT_KEY] ?? null)
            && !isset($context[self::ALREADY_CHECKED]);
    }

    public function getSupportedTypes(?string $format): array
    {
        // false : le résultat de supports() dépend du contexte, il ne doit pas être mis en cache.
        return array_fill_keys(self::TYPES, false);
    }
}
