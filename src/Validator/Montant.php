<?php

declare(strict_types=1);

namespace App\Validator;

use Symfony\Component\Validator\Constraints as Assert;
use Symfony\Component\Validator\Constraints\Compound;

/**
 * Montant obligatoire, positif ou nul, 2 décimales max.
 * Compatible avec une colonne DECIMAL(10,2) : 99 999 999,99 maximum.
 */
#[\Attribute(\Attribute::TARGET_PROPERTY | \Attribute::TARGET_METHOD)]
final class Montant extends Compound
{
    /** Format d'un montant en chaîne : "0", "12.5", "99999999.99". Source unique pour toute l'application. */
    public const string PATTERN = '/^\d{1,8}(\.\d{1,2})?$/';
    public const string MESSAGE_FORMAT = 'Le montant doit être un nombre positif ou nul avec 2 décimales maximum (ex : "12.50").';
    /** Plus grande valeur stockable dans une colonne DECIMAL(10,2). */
    public const string MAXIMUM = '99999999.99';

    public static function estValide(?string $valeur): bool
    {
        return null !== $valeur && 1 === preg_match(self::PATTERN, $valeur);
    }

    protected function getConstraints(array $options): array
    {
        return [
            // NotBlank (et non NotNull) : Regex ignore la chaîne vide, qui ferait échouer l'INSERT DECIMAL.
            new Assert\NotBlank(message: 'Ce montant est obligatoire (0 si aucun).'),
            new Assert\Regex(pattern: self::PATTERN, message: self::MESSAGE_FORMAT),
        ];
    }
}
