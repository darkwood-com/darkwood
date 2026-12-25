<?php

declare(strict_types=1);

namespace Darkwood\IaExceptionBundle\EventSubscriber;

use Darkwood\IaExceptionBundle\Model\ExceptionAiAnalysis;
use Darkwood\IaExceptionBundle\Model\ExceptionContext;
use Darkwood\IaExceptionBundle\Service\ExceptionAiAnalyzer;
use Darkwood\IaExceptionBundle\Service\ExceptionContextStore;
use Symfony\Component\ErrorHandler\ErrorRenderer\ErrorRendererInterface;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Event\ExceptionEvent;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Symfony\Component\HttpKernel\KernelEvents;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Throwable;
use Twig\Environment;

use function in_array;

final readonly class IaExceptionSubscriber implements EventSubscriberInterface
{
    /** @param list<int> $onlyStatusCodes */
    public function __construct(
        private ExceptionAiAnalyzer $analyzer,
        private ExceptionContextStore $contextStore,
        private ErrorRendererInterface $renderer,
        private UrlGeneratorInterface $urls,
        private Environment $twig,
        private bool $debug,
        private bool $enabled,
        private array $onlyStatusCodes,
        private bool $async,
    ) {}

    public static function getSubscribedEvents(): array
    {
        return [KernelEvents::EXCEPTION => ['onKernelException', -64]];
    }

    public function onKernelException(ExceptionEvent $event): void
    {
        $request = $event->getRequest();
        if (!$this->debug || !$this->enabled || !$event->isMainRequest()
            || $request->getRequestFormat() !== 'html'
            || $request->getPreferredFormat() !== 'html'
            || $request->attributes->get('_route') === 'darkwood_ia_exception_async') {
            return;
        }

        $exception = $event->getThrowable();
        $statusCode = $exception instanceof HttpExceptionInterface ? $exception->getStatusCode() : 500;
        if (!in_array($statusCode, $this->onlyStatusCodes, true)) {
            return;
        }

        try {
            $error = $this->renderer->render($exception);
            $page = $error->getAsString();
            $bodyEnd = strrpos($page, '</body>');
            if ($bodyEnd === false) {
                return;
            }

            $errorId = bin2hex(random_bytes(16));
            $context = ExceptionContext::fromThrowable($exception);
            if ($this->async) {
                $url = $this->urls->generate('darkwood_ia_exception_async', ['error_id' => $errorId]);
                $this->contextStore->store($errorId, $context);
                $variables = ['url' => $url];
            } else {
                $analysis = $this->analyzer->analyzeFromContext($context);
                if (!$analysis instanceof ExceptionAiAnalysis) {
                    return;
                }

                $variables = [
                    'analysis' => $analysis,
                    'error_id' => $errorId,
                ];
            }

            $panel = $this->twig->render('@DarkwoodIaException/_ai_panel.html.twig', $variables);
            $trace = strpos($page, '<div class="container exception-content">');

            // Insert from right to left to preserve offsets. Extend only the renderer's existing assets, preserving its CSP nonces.
            // These templates are static. Never interpolate exception or model data here.
            if ($trace !== false) {
                $style = strpos($page, '</style>');
                $script = strrpos($page, '</script>');
                if ($this->async && $script !== false && $script > $trace && $script < $bodyEnd) {
                    $page = substr_replace($page, $this->twig->render('@DarkwoodIaException/_ai_panel.js.twig'), $script, 0);
                }
                $page = substr_replace($page, $panel, $trace, 0);
                if ($style !== false && $style < $trace) {
                    $page = substr_replace($page, $this->twig->render('@DarkwoodIaException/_ai_panel.css.twig'), $style, 0);
                }
            } else {
                $page = substr_replace($page, $panel, $bodyEnd, 0);
            }

            $response = new Response($page, $error->getStatusCode(), $error->getHeaders());
            $response->headers->set('Cache-Control', 'private, no-store');
            $response->headers->set('X-Robots-Tag', 'noindex');
            $event->setResponse($response);
        } catch (Throwable) {
            // Leave the exception to Symfony if the optional analysis cannot be presented.
        }
    }
}
