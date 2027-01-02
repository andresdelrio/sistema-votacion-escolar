<?php

namespace App\EventSubscriber;

use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Event\ResponseEvent;
use Symfony\Component\HttpKernel\KernelEvents;

class CabecerasSeguridadSubscriber implements EventSubscriberInterface
{
    private const POLITICA_BASICA = "base-uri 'self'; object-src 'none'; form-action 'self'; frame-ancestors 'none'";

    /**
     * Solo se ejecutan los archivos propios: nada escrito dentro de la página ni de otros sitios.
     * En las plantillas no sirven <script> con código, onclick="", style="" ni <style>; van en public/script y public/css.
     * blob: es para el lector de QR, que crea así su proceso de lectura; child-src hace lo mismo en Safari antiguo.
     * data: es para los íconos de Bootstrap.
     */
    private const POLITICA = self::POLITICA_BASICA."; default-src 'self'; img-src 'self' data:; frame-src 'none'; worker-src 'self' blob:; child-src 'self' blob:";

    public function __construct(
        #[Autowire('%kernel.debug%')] private readonly bool $depurar,
    ) {
    }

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
        // En un equipo compartido, «atrás» no debe mostrar el voto, los códigos ni las listas de quien lo usó antes.
        $cabeceras->addCacheControlDirective('no-store');
        $cabeceras->set('X-Frame-Options', 'DENY');
        $cabeceras->set('X-Content-Type-Options', 'nosniff');
        $cabeceras->set('Referrer-Policy', 'same-origin');
        $cabeceras->set('Permissions-Policy', 'camera=(self), microphone=(), geolocation=()');
        $cabeceras->set('Content-Security-Policy', $this->politica($event->getResponse()));

        if ($event->getRequest()->isSecure()) {
            $cabeceras->set('Strict-Transport-Security', 'max-age=31536000');
        }
    }

    /** La página de errores de Symfony para desarrollo lleva su código dentro. En el servidor no se usa. */
    private function politica(Response $respuesta): string
    {
        return $this->depurar && ($respuesta->isServerError() || $respuesta->isNotFound())
            ? self::POLITICA_BASICA
            : self::POLITICA;
    }
}
