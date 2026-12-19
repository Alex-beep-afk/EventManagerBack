<?php

declare(strict_types=1);

namespace App\EventListener;

use Lexik\Bundle\JWTAuthenticationBundle\Event\AuthenticationFailureEvent;
use Lexik\Bundle\JWTAuthenticationBundle\Events;
use Lexik\Bundle\JWTAuthenticationBundle\Response\JWTAuthenticationFailureResponse;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Security\Core\Exception\TooManyLoginAttemptsAuthenticationException;

/**
 * Connexion bloquée par `login_throttling` : 429 explicite, au lieu de la 401 par défaut que le client
 * confondrait avec un mauvais mot de passe.
 */
#[AsEventListener(event: Events::AUTHENTICATION_FAILURE)]
final readonly class TropDeTentativesListener
{
    public function __invoke(AuthenticationFailureEvent $event): void
    {
        if ($event->getException() instanceof TooManyLoginAttemptsAuthenticationException) {
            $event->setResponse(new JWTAuthenticationFailureResponse(
                'Trop de tentatives de connexion. Réessaie dans quelques minutes.',
                Response::HTTP_TOO_MANY_REQUESTS,
            ));
        }
    }
}
