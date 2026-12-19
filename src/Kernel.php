<?php

namespace App;

use Symfony\Bundle\FrameworkBundle\Kernel\MicroKernelTrait;
use Symfony\Component\HttpKernel\Kernel as BaseKernel;

class Kernel extends BaseKernel
{
    use MicroKernelTrait;

    private const string FUSEAU = 'Europe/Paris';

    /**
     * Fuseau fixé ici et non dans php.ini : identique pour le web, le cron et la console, quel que soit l'hébergeur.
     */
    public function boot(): void
    {
        date_default_timezone_set(self::FUSEAU);

        parent::boot();
    }

    /**
     * @return list<string> An array of allowed values for APP_ENV
     */
    private function getAllowedEnvs(): array
    {
        return ['prod', 'dev', 'test'];
    }
}
