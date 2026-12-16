<?php

declare(strict_types=1);

namespace Darkwood\Bundle\DarkwoodBundle\Api;

use InvalidArgumentException;
use SensitiveParameter;
use Symfony\Contracts\HttpClient\HttpClientInterface;
use UnexpectedValueException;

/** Bind once to a trusted origin, never to an incoming URL or request. */
final readonly class ApiClient
{
    private string $origin;

    public function __construct(private HttpClientInterface $http, string $origin, private float $timeout = 15.0)
    {
        $this->origin = rtrim($origin, '/');
        if (!preg_match('~\A(?:https://[a-z0-9.-]+|http://(?:127\.0\.0\.1|(?:[a-z0-9.-]+\.)?localhost))(?::[0-9]{1,5})?\z~i', $this->origin)
            || $timeout <= 0 || !is_finite($timeout)) {
            throw new InvalidArgumentException('Invalid API origin or deadline.');
        }
    }

    public function url(string $path): string
    {
        if (!preg_match('~\A(?:/[a-zA-Z0-9_-]+)+\z~', $path)) {
            throw new InvalidArgumentException('Expected an absolute local API path.');
        }

        return $this->origin.$path;
    }

    /** @param array<string, mixed>|null $body
     * @return array<string, mixed>
     */
    public function request(string $method, string $path, #[SensitiveParameter] string $token, #[SensitiveParameter] ?array $body = null, string $format = 'application/json'): array
    {
        if ('' === trim($token) || preg_match('/[\r\n]/', $token)) {
            throw new InvalidArgumentException('Invalid API credential.');
        }
        $options = [
            'auth_bearer' => $token,
            'headers' => [
                'Accept' => $format,
                'Content-Type' => 'PATCH' === $method ? 'application/merge-patch+json' : $format,
                'X-Request-ID' => bin2hex(random_bytes(16)),
            ],
            'max_redirects' => 0,
            'timeout' => $this->timeout,
            'max_duration' => $this->timeout,
        ];
        if (null !== $body) {
            $options['json'] = $body;
        }
        $response = $this->http->request($method, $this->url($path), $options);
        $status = $response->getStatusCode();
        if ($status < 200 || $status >= 300) {
            $response->cancel();
            throw new UnexpectedValueException('Remote API request failed.', $status);
        }

        return 204 === $status ? [] : $response->toArray(false);
    }
}
