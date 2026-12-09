<?php

declare(strict_types=1);

namespace App\Tests;

use App\Validator\Constraints\Recaptcha;
use App\Validator\RecaptchaValidator;
use PHPUnit\Framework\Attributes\DataProvider;
use ReCaptcha\ReCaptcha as GoogleRecaptcha;
use ReCaptcha\RequestMethod;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\Validator\Test\ConstraintValidatorTestCase;

final class RecaptchaValidatorTest extends ConstraintValidatorTestCase
{
    private RequestStack $requests;
    private MockHttpClient $httpClient;

    #[DataProvider('provideTurnstileRequiresSuccessAndMatchingHostnameAndActionCases')]
    public function testTurnstileRequiresSuccessAndMatchingHostnameAndAction(int $code, array $response, bool $valid): void
    {
        $this->requests->push(Request::create('https://darkwood.com/register', 'POST', ['cf-turnstile-response' => 'widget-token']));
        $this->httpClient->setResponseFactory(static function (string $method, string $url, array $options) use ($code, $response): MockResponse {
            self::assertSame('POST', $method);
            self::assertSame('https://challenges.cloudflare.com/turnstile/v0/siteverify', $url);
            self::assertSame('secret=turnstile-secret&response=widget-token', $options['body']);

            return new MockResponse(json_encode($response, JSON_THROW_ON_ERROR), ['http_code' => $code]);
        });
        $constraint = new Recaptcha('register');
        $this->validate(null, $constraint);

        if ($valid) {
            $this->assertNoViolation();

            return;
        }
        $this->buildViolation($constraint->message)->assertRaised();
    }

    public static function provideTurnstileRequiresSuccessAndMatchingHostnameAndActionCases(): iterable
    {
        yield 'valid' => [200, ['success' => true, 'hostname' => 'darkwood.com', 'action' => 'register'], true];
        yield 'wrong hostname' => [200, ['success' => true, 'hostname' => 'www.darkwood.com', 'action' => 'register'], false];
        yield 'wrong form' => [200, ['success' => true, 'hostname' => 'darkwood.com', 'action' => 'contact'], false];
        yield 'token rejected' => [200, ['success' => false], false];
        yield 'provider unavailable' => [503, [], false];
    }

    public function testTurnstileDoesNotAcceptARecaptchaToken(): void
    {
        $this->requests->push(Request::create('https://darkwood.com/register', 'POST', ['g-recaptcha-response' => 'legacy-token']));
        $constraint = new Recaptcha('register');
        $this->validate('legacy-token', $constraint);

        $this->buildViolation($constraint->message)->assertRaised();
        self::assertSame(0, $this->httpClient->getRequestsCount());
    }

    public function testRecaptchaStillVerifiesTokensWithoutTurnstileConfiguration(): void
    {
        $this->requests->push(Request::create('https://darkwood.com/register', 'POST', ['g-recaptcha-response' => 'legacy-token']));
        $method = $this->createMock(RequestMethod::class);
        $method->expects(self::once())->method('submit')->willReturnCallback(static function ($parameters): string {
            self::assertSame('legacy-token', $parameters->toArray()['response']);

            return '{"success":true}';
        });
        $validator = new RecaptchaValidator(
            new GoogleRecaptcha('recaptcha-secret', $method),
            $this->requests,
            'recaptcha-secret',
            '',
            '',
            $this->httpClient
        );
        $validator->validateInContext(null, new Recaptcha('register'), $this->context);

        $this->assertNoViolation();
        self::assertSame(0, $this->httpClient->getRequestsCount());
    }

    protected function createValidator(): RecaptchaValidator
    {
        $this->requests = new RequestStack();
        $this->httpClient = new MockHttpClient();

        return new RecaptchaValidator(
            new GoogleRecaptcha('recaptcha_disabled'),
            $this->requests,
            'recaptcha_disabled',
            'turnstile-site-key',
            'turnstile-secret',
            $this->httpClient
        );
    }
}
