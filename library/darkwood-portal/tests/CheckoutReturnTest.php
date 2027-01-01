<?php

declare(strict_types=1);

namespace App\Tests;

use App\Security\CheckoutReturn;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Session\Session;
use Symfony\Component\HttpFoundation\Session\Storage\MockArraySessionStorage;

final class CheckoutReturnTest extends TestCase
{
    private const string TARGET = '_security.main.target_path';
    private const string REF = '1234567890abcdef1234567890abcdef';

    public function testOneReturnPerSession(): void
    {
        foreach (['fr', 'en', 'de'] as $locale) {
            $request = $this->request($locale);
            self::assertTrue(CheckoutReturn::remember($request));
            self::assertTrue(CheckoutReturn::prepareLogin($request));
            $path = '/' . $locale . '/darks/return';
            self::assertSame($path, $request->getSession()->get(self::TARGET));
            self::assertNull(CheckoutReturn::consume($request));
            $resume = Request::create($path);
            $resume->setSession($request->getSession());
            self::assertSame(self::REF, CheckoutReturn::consume($resume));
            self::assertNull(CheckoutReturn::consume($resume));
            self::assertFalse($request->getSession()->has(self::TARGET));
        }
    }

    public function testSsoTakesPrecedence(): void
    {
        foreach ([true, false] as $before) {
            $request = $this->request();
            $session = $request->getSession();
            $oidc = '/authorize?client_id=game';
            if ($before) {
                $session->set(self::TARGET, $oidc);
            }
            CheckoutReturn::remember($request);
            if (!$before) {
                $session->set(self::TARGET, $oidc);
            }
            self::assertFalse(CheckoutReturn::prepareLogin($request));
            self::assertSame($oidc, $session->get(self::TARGET));
            self::assertFalse($session->has('commerce.pending_return'));
        }
    }

    public function testTimeoutBeforeOrAfterLogin(): void
    {
        foreach ([true, false] as $before) {
            $request = $this->request();
            CheckoutReturn::remember($request);
            CheckoutReturn::prepareLogin($request);
            $session = $request->getSession();
            $data = $session->get('commerce.pending_return');
            $data['until'] = time() - 1;
            $session->set('commerce.pending_return', $data);
            if ($before) {
                self::assertFalse(CheckoutReturn::prepareLogin($request));
            }
            $resume = Request::create('/fr/darks/return');
            $resume->setSession($session);
            self::assertNull(CheckoutReturn::consume($resume));
            self::assertFalse($session->has(self::TARGET));
            self::assertFalse($session->has('commerce.pending_return'));
        }
    }

    public function testRejectInvalidReturns(): void
    {
        self::assertFalse(CheckoutReturn::remember($this->request('/example.org')));
        $request = $this->request();
        $request->setMethod('POST');
        self::assertFalse(CheckoutReturn::remember($request));
        $request->setMethod('GET');
        $request->query->remove('shop');
        self::assertFalse(CheckoutReturn::remember($request));
        $request->query->set('shop', '1');
        $request->query->set('order', self::REF . "\n");
        self::assertFalse(CheckoutReturn::remember($request));
        self::assertFalse(CheckoutReturn::prepareLogin($request));
    }

    private function request(string $locale = 'fr'): Request
    {
        $request = Request::create('/' . $locale . '/darks?shop=1&order=' . self::REF);
        $request->setSession(new Session(new MockArraySessionStorage()));
        $request->setLocale($locale);

        return $request;
    }
}
