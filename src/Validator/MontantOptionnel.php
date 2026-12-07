<?php

declare(strict_types=1);

namespace App\Validator;

use Symfony\Component\Validator\Constraints as Assert;
use Symfony\Component\Validator\Constraints\Compound;

/**
 * Montant facultatif : null accepté, sinon même format que {@see Montant}.
 * Le setter de l'entité doit convertir "" en null (Regex ignore la chaîne vide, que DECIMAL refuserait).
 */
#[\Attribute(\Attribute::TARGET_PROPERTY | \Attribute::TARGET_METHOD)]
final class MontantOptionnel extends Compound
{
    protected function getConstraints(array $options): array
    {
        return [
            new Assert\Regex(pattern: Montant::PATTERN, message: Montant::MESSAGE_FORMAT),
        ];
    }
}
