<?php

declare(strict_types=1);

namespace Darkwood\Bundle\DarkwoodBundle\Landing;

use Doctrine\ORM\EntityManagerInterface;
use Darkwood\Bundle\DarkwoodBundle\Customer\Entity\Customer;
use Darkwood\Bundle\DarkwoodBundle\Landing\Entity\LandingPage;
use Psr\Log\LoggerInterface;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;
use Symfony\Component\Mailer\Transport\TransportInterface;
use Symfony\Component\Mime\Address;
use Symfony\Component\Mime\Email;
use Symfony\Component\RateLimiter\RateLimiterFactoryInterface;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Security\Csrf\CsrfToken;
use Symfony\Component\Security\Csrf\CsrfTokenManagerInterface;
use Symfony\Contracts\Translation\TranslatorInterface;
use Twig\Environment;

#[Route('/landing/{slug}', requirements: ['slug' => '[a-z0-9][a-z0-9-]{0,79}'])]
final readonly class LandingController
{
    private const array PRIVATE_HEADERS = [
        'Cache-Control' => 'private, no-store',
        'Referrer-Policy' => 'no-referrer',
    ];

    public function __construct(
        private readonly EntityManagerInterface $entities,
        private readonly LandingSubscriptions $subscriptions,
        private readonly TransportInterface $mailTransport,
        private readonly RateLimiterFactoryInterface $signupLimiter,
        private readonly TranslatorInterface $translator,
        private readonly LoggerInterface $logger,
        private readonly CsrfTokenManagerInterface $csrf,
        private readonly Environment $twig,
        private readonly UrlGeneratorInterface $urls,
        private readonly string $layout,
        private readonly string $origin,
        private readonly string $senderEmail,
        private readonly string $senderName,
        private readonly bool $acceptSignups,
    ) {}

    #[Route('', name: 'darkwood_landing_show', methods: ['GET', 'POST'])]
    public function show(string $slug, Request $request): Response
    {
        $landing = $this->entities->getRepository(LandingPage::class)->findOneBy(['slug' => $slug]);
        if (!$landing?->enabled) {
            throw new NotFoundHttpException();
        }
        if (!$this->acceptSignups) {
            return $this->page($landing, $request, 'done', 'signup_closed', Response::HTTP_SERVICE_UNAVAILABLE);
        }
        if (!$request->isMethod('POST')) {
            return $this->page($landing, $request, 'signup');
        }

        $this->checkCsrf($request, 'signup:'.$slug);
        if (!$this->signupLimiter->create($request->getClientIp() ?? 'anonymous')->consume()->isAccepted()) {
            return $this->page($landing, $request, 'signup', 'rate_limited', Response::HTTP_TOO_MANY_REQUESTS);
        }

        $email = Customer::normalizeEmail($request->request->getString('email'));
        if (strlen($email) > 254 || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            return $this->page($landing, $request, 'signup', 'invalid_email', Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        $pending = $this->subscriptions->request($landing, $email);
        if ($pending !== null) {
            [$token, $subscription] = $pending;
            $locale = $request->getLocale();
            $confirm = $this->origin.$this->urls->generate('darkwood_landing_confirm', ['slug' => $slug, 'token' => $token, 'lang' => $locale]);
            $unsubscribe = $this->origin.$this->subscriptions->unsubscribePath($subscription, $locale);
            $title = $landing->copy($locale)['title'];
            $t = fn (string $id, array $parameters): string => $this->translator->trans($id, $parameters, 'darkwood_landing', $locale);
            $message = (new Email())
                ->from(new Address($this->senderEmail, $this->senderName))
                ->to($email)
                ->subject($t('email.subject', ['%title%' => $title]))
                ->text($t('email.body', ['%title%' => $title, '%confirm%' => $confirm, '%unsubscribe%' => $unsubscribe]));
            try {
                $this->mailTransport->send($message);
            } catch (TransportExceptionInterface $exception) {
                $this->logger->warning('Landing confirmation delivery failed.', ['landing' => $slug, 'exception_type' => $exception::class]);

                return $this->page($landing, $request, 'signup', 'delivery_failed', Response::HTTP_SERVICE_UNAVAILABLE);
            }
        }

        $session = $request->getSession();
        if (!$session instanceof \Symfony\Component\HttpFoundation\Session\FlashBagAwareSessionInterface) {
            throw new \LogicException('A flash bag is required.');
        }
        $session->getFlashBag()->add('darkwood_landing:'.$slug, 'check_email');

        return $this->returnToLanding($slug, $request);
    }

    #[Route('/confirm/{token}', name: 'darkwood_landing_confirm', requirements: ['token' => '[a-f0-9]{64}'], methods: ['GET', 'POST'])]
    #[Route('/unsubscribe/{token}', name: 'darkwood_landing_unsubscribe', requirements: ['token' => '[a-f0-9]{64}\.[a-f0-9]{64}'], methods: ['GET', 'POST'])]
    public function emailAction(string $slug, string $token, Request $request): Response
    {
        // Symfony also matches HEAD on GET routes. Probes must not consume a link.
        if ($request->isMethod('HEAD') || str_contains(strtolower($request->headers->get('Sec-Purpose', '').' '.$request->headers->get('Purpose', '')), 'prefetch')) {
            return new Response(null, Response::HTTP_NO_CONTENT, self::PRIVATE_HEADERS);
        }

        $landing = $this->entities->getRepository(LandingPage::class)->findOneBy(['slug' => $slug]) ?? throw new NotFoundHttpException();
        $action = $request->attributes->get('_route') === 'darkwood_landing_confirm' ? 'confirm' : 'unsubscribe';
        if ($action === 'confirm' && !$landing->enabled) {
            throw new NotFoundHttpException();
        }

        if (!$request->isMethod('POST')) {
            return $this->page($landing, $request, $action);
        }

        $this->checkCsrf($request, $action.':'.$slug.':'.$token);
        $success = match ($action) {
            'confirm' => $this->subscriptions->confirm($landing, $token),
            'unsubscribe' => $this->subscriptions->unsubscribe($landing, $token),
        };

        if (!$landing->enabled) {
            return $this->page($landing, $request, 'done', $success ? 'unsubscribed' : 'invalid_link');
        }

        $session = $request->getSession();
        if (!$session instanceof \Symfony\Component\HttpFoundation\Session\FlashBagAwareSessionInterface) {
            throw new \LogicException('A flash bag is required.');
        }
        $session->getFlashBag()->add('darkwood_landing:'.$slug, $success ? ($action === 'confirm' ? 'confirmed' : 'unsubscribed') : 'invalid_link');

        return $this->returnToLanding($slug, $request);
    }

    private function checkCsrf(Request $request, string $id): void
    {
        if (!$this->csrf->isTokenValid(new CsrfToken('darkwood_landing:'.$id, $request->request->getString('_token')))) {
            throw new AccessDeniedHttpException('Invalid CSRF token.');
        }
    }

    private function returnToLanding(string $slug, Request $request): RedirectResponse
    {
        return new RedirectResponse($this->urls->generate('darkwood_landing_show', ['slug' => $slug, 'lang' => $request->query->get('lang')]), Response::HTTP_SEE_OTHER, self::PRIVATE_HEADERS);
    }

    private function page(LandingPage $landing, Request $request, string $action, ?string $notice = null, int $status = Response::HTTP_OK): Response
    {
        $copy = $landing->copy($request->getLocale());
        $slug = $landing->slug;
        $csrfId = 'darkwood_landing:'.$action.':'.$slug;
        if ('confirm' === $action || 'unsubscribe' === $action) {
            $csrfId .= ':'.$request->attributes->getString('token');
        }

        $html = $this->twig->render('@Darkwood/landing/page.html.twig', [
            'layout' => $this->layout,
            'landing' => $landing,
            'copy' => $copy,
            'action' => $action,
            'csrf_id' => $csrfId,
            'notice' => $notice,
            'page' => [
                'title' => $copy['title'],
                'description' => $copy['description'],
                'page' => 'landing-'.$slug,
                'canonical' => $this->origin.$this->urls->generate('darkwood_landing_show', ['slug' => $slug]),
                'keywords' => [],
                'section' => null,
                'imageWidth' => null,
                'imageHeight' => null,
                'jsonLd' => null,
            ],
        ]);

        return new Response($html, $status, self::PRIVATE_HEADERS + ($action === 'signup' ? [] : ['X-Robots-Tag' => 'noindex, nofollow']));
    }
}
