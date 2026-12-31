<?php

namespace App\EventListener;

use App\Security\CodeAttenduException;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Event\ExceptionEvent;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

/** Ramène au clavier plutôt que d'afficher une erreur sur la tablette. */
#[AsEventListener(priority: 10)]
class CodeAttenduListener
{
    public function __construct(private readonly UrlGeneratorInterface $urls)
    {
    }

    public function __invoke(ExceptionEvent $event): void
    {
        $exception = $event->getThrowable();

        if ($exception instanceof CodeAttenduException) {
            $event->setResponse(new RedirectResponse(
                $this->urls->generate('pointage_code', ['intervenant' => $exception->intervenant->getId()]),
                Response::HTTP_SEE_OTHER,
            ));
        }
    }
}
