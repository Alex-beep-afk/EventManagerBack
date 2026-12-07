<?php

declare(strict_types=1);

namespace App\Enum;

/**
 * Canal par lequel la commande a été passée.
 * « evenement » : prise sur un stand, rattachée à un Evenement et datée par lui ; les autres sont des ventes en ligne.
 */
enum CanalCommande: string
{
    case Evenement = 'evenement';
    case Site = 'site';
    case Instagram = 'instagram';
    case Facebook = 'facebook';
    case Tiktok = 'tiktok';
    case Whatsapp = 'whatsapp';
    case Autre = 'autre';

    public function estEnLigne(): bool
    {
        return self::Evenement !== $this;
    }
}
