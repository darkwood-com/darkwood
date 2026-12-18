<?php

declare(strict_types=1);

namespace App\Validator;

use App\Validator\Constraints\Recaptcha as RecaptchaConstraint;
use ReCaptcha\ReCaptcha;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\Validator\Constraint;
use Symfony\Component\Validator\ConstraintValidator;
use Symfony\Component\Validator\Exception\UnexpectedTypeException;
use Symfony\Contracts\HttpClient\Exception\ExceptionInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;

use function is_string;
use function strlen;

final class RecaptchaValidator extends ConstraintValidator
{
    private const string DISABLED_SECRET = 'recaptcha_disabled';

    public function __construct(
        #[Autowire(service: 'app.recaptcha')]
        private readonly ReCaptcha $reCaptcha,
        private readonly RequestStack $requestStack,
        #[Autowire(param: 'recaptcha.secret')]
        private readonly string $secret,
        #[Autowire(param: 'turnstile.site_key')]
        private readonly string $turnstileSiteKey = '',
        #[Autowire(param: 'turnstile.secret')]
        private readonly string $turnstileSecret = '',
        private readonly ?HttpClientInterface $httpClient = null,
    ) {}

    public function validate(mixed $value, Constraint $constraint): void
    {
        if (!$constraint instanceof RecaptchaConstraint) {
            throw new UnexpectedTypeException($constraint, RecaptchaConstraint::class);
        }

        $request = $this->requestStack->getCurrentRequest();
        if ($this->turnstileSiteKey !== '') {
            if (!$this->verifyTurnstile($request, $constraint->action)) {
                $this->context->buildViolation($constraint->message)->addViolation();
            }

            return;
        }

        if ($this->secret === self::DISABLED_SECRET || $this->secret === '') {
            return;
        }

        $token = is_string($value) ? trim($value) : '';
        if ($token === '') {
            $submitted = $request?->request->all()['g-recaptcha-response'] ?? '';
            $token = is_string($submitted) ? trim($submitted) : '';
        }

        if ($token === '') {
            $this->context->buildViolation($constraint->message)
                ->addViolation()
            ;

            return;
        }

        $remoteIp = $request?->getClientIp() ?? '';

        $response = $this->reCaptcha->verify($token, $remoteIp);
        if (!$response->isSuccess()) {
            $this->context->buildViolation($constraint->message)
                ->addViolation()
            ;
        }
    }

    private function verifyTurnstile(?Request $request, string $action): bool
    {
        if (!$request instanceof Request || $action === '' || $this->turnstileSecret === '' || !$this->httpClient instanceof HttpClientInterface) {
            return false;
        }
        $token = $request->request->all()['cf-turnstile-response'] ?? '';
        if (!is_string($token) || $token === '' || strlen($token) > 2048) {
            return false;
        }

        try {
            $verification = $this->httpClient->request('POST', 'https://challenges.cloudflare.com/turnstile/v0/siteverify', [
                'body' => ['secret' => $this->turnstileSecret, 'response' => $token],
                'max_duration' => 5,
                'max_redirects' => 0,
            ])->toArray();
        } catch (ExceptionInterface) {
            return false;
        }

        return ($verification['success'] ?? false) === true
            && ($verification['hostname'] ?? null) === $request->getHost()
            && ($verification['action'] ?? null) === $action;
    }
}
