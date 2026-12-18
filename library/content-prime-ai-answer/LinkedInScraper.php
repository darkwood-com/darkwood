<?php

declare(strict_types=1);

use Facebook\WebDriver\Chrome\ChromeDriver;
use Facebook\WebDriver\Chrome\ChromeOptions;
use Facebook\WebDriver\Exception\TimeoutException;
use Facebook\WebDriver\WebDriverBy;
use Facebook\WebDriver\WebDriverExpectedCondition;

require_once __DIR__ . '/vendor/autoload.php';

final class LinkedInScraper
{
    private const string LOGIN_URL = 'https://www.linkedin.com/login';

    public static function isLinkedInUrl(string $url): bool
    {
        $parts = parse_url($url);

        return filter_var($url, FILTER_VALIDATE_URL) !== false
            && ($parts['scheme'] ?? null) === 'https'
            && !isset($parts['user'])
            && !isset($parts['pass'])
            && ($parts['port'] ?? 443) === 443
            && preg_match('/^(?:[a-z0-9-]+\.)*linkedin\.com$/iD', $parts['host'] ?? '') === 1;
    }

    /** @return list<string> */
    public function scrape(string $url, string $sessionCookie): array
    {
        return $this->visit($url, static function (ChromeDriver $browser) use ($sessionCookie): void {
            $result = $browser->getDevTools()->execute('Network.setCookie', [
                'name' => 'li_at',
                'value' => $sessionCookie,
                'domain' => '.linkedin.com',
                'path' => '/',
                'secure' => true,
                'httpOnly' => true,
            ]);
            if (($result['success'] ?? false) !== true) {
                throw new DomainException('Chromium could not set the LinkedIn session cookie');
            }
        });
    }

    /** @return list<string> */
    public function scrapeWithPassword(string $url, string $email, string $password): array
    {
        return $this->visit($url, static function (ChromeDriver $browser) use ($email, $password): void {
            $browser->get(self::LOGIN_URL);
            if (!self::isLinkedInUrl($browser->getCurrentURL())) {
                throw new DomainException('LinkedIn login redirected to an unexpected site');
            }
            $browser->findElement(WebDriverBy::name('session_key'))->sendKeys($email);
            $browser->findElement(WebDriverBy::name('session_password'))->sendKeys($password);
            $browser->findElement(WebDriverBy::cssSelector('button[type="submit"]'))->click();
            try {
                $browser->wait(15)->until(WebDriverExpectedCondition::not(
                    WebDriverExpectedCondition::presenceOfElementLocated(WebDriverBy::name('session_password')),
                ));
            } catch (TimeoutException) {
                throw new DomainException('LinkedIn login did not complete');
            }
            self::assertAuthenticatedPage($browser);
        }, allowEmpty: true);
    }

    /** @return list<string> */
    private function visit(string $url, callable $authenticate, bool $allowEmpty = false): array
    {
        if (!self::isLinkedInUrl($url)) {
            throw new InvalidArgumentException('A valid HTTPS LinkedIn profile URL is required');
        }

        $options = new ChromeOptions();
        $options->addArguments(['--headless', '--disable-dev-shm-usage']);
        if (getenv('CHROMIUM_BINARY')) {
            $options->setBinary(getenv('CHROMIUM_BINARY'));
        }
        if (getenv('CHROMIUM_NO_SANDBOX') === '1') {
            $options->addArguments(['--no-sandbox']);
        }
        $browser = ChromeDriver::start($options->toCapabilities());
        try {
            $authenticate($browser);
            $browser->manage()->timeouts()->pageLoadTimeout(30);
            $browser->get($url);
            self::assertAuthenticatedPage($browser);

            $selector = WebDriverBy::cssSelector('div.feed-shared-update-v2');
            try {
                $browser->wait(5)->until(WebDriverExpectedCondition::presenceOfElementLocated($selector));
            } catch (TimeoutException) {
                if ($allowEmpty) {
                    return [];
                }
                throw new DomainException('No posts found on the LinkedIn profile');
            }

            return array_map(static fn (\Facebook\WebDriver\Remote\RemoteWebElement $post): string => $post->getText(), $browser->findElements($selector));
        } finally {
            $browser->quit();
        }
    }

    private static function assertAuthenticatedPage(ChromeDriver $browser): void
    {
        $url = $browser->getCurrentURL();
        $path = parse_url($url, PHP_URL_PATH) ?? '';
        if (!self::isLinkedInUrl($url) || preg_match('~^/(?:login|uas|checkpoint|challenge|authwall)(?:/|$)~', $path)) {
            throw new DomainException('LinkedIn authentication did not complete or requires action in the browser');
        }
    }
}
