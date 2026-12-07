<?php

declare(strict_types=1);

namespace App\Enum;

/**
 * Cycle de vie d'une commande client : passée → faite → envoyée → reçue.
 */
enum StatutCommande: string
{
    case Passee = 'passee';
    case Faite = 'faite';
    case Envoyee = 'envoyee';
    case Recue = 'recue';

    /** Une commande expédiée (envoyée ou reçue) doit avoir une date d'envoi. */
    public function estExpediee(): bool
    {
        return self::Envoyee === $this || self::Recue === $this;
    }
}
