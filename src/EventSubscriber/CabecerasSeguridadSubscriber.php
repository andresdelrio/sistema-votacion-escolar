<?php

namespace App\EventSubscriber;

use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpKernel\Event\ResponseEvent;
use Symfony\Component\HttpKernel\KernelEvents;

class CabecerasSeguridadSubscriber implements EventSubscriberInterface
{
    public static function getSubscribedEvents(): array
    {
        return [KernelEvents::RESPONSE => 'onResponse'];
    }

    public function onResponse(ResponseEvent $event): void
    {
        if (!$event->isMainRequest()) {
            return;
        }

        $cabeceras = $event->getResponse()->headers;
        $cabeceras->set('X-Frame-Options', 'DENY');
        $cabeceras->set('X-Content-Type-Options', 'nosniff');
        $cabeceras->set('Referrer-Policy', 'same-origin');
        $cabeceras->set('Permissions-Policy', 'camera=(self), microphone=(), geolocation=()');
        // No limita los scripts todavía: las plantillas usan scripts en línea y de otros sitios.
        $cabeceras->set('Content-Security-Policy', "base-uri 'self'; object-src 'none'; form-action 'self'; frame-ancestors 'none'");

        if ($event->getRequest()->isSecure()) {
            $cabeceras->set('Strict-Transport-Security', 'max-age=31536000');
        }
    }
}
