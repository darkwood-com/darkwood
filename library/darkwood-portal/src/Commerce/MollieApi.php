<?php

declare(strict_types=1);

namespace App\Commerce;

use DomainException;
use SensitiveParameter;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Contracts\HttpClient\HttpClientInterface;

use function is_array;
use function is_string;
use function sprintf;

final readonly class MollieApi
{
    public function __construct(
        private HttpClientInterface $http,
        #[Autowire(param: 'kernel.environment')]
        private string $environment,
        #[Autowire('%env(default::MOLLIE_API_KEY)%')]
        #[SensitiveParameter]
        private ?string $key = null,
    ) {}

    public function mode(): ?string
    {
        if (!$this->key || !preg_match('/^(test|live)_[a-zA-Z0-9]{20,100}$/D', $this->key, $m)) {
            return null;
        }

        return $m[1] === ($this->environment === 'prod' ? 'live' : 'test') ? $m[1] : null;
    }

    public function request(string $method, string $resource, array $data = [], ?string $idempotency = null): array
    {
        if (!$this->mode() || !preg_match('~^(customers|payments)(/[A-Za-z0-9_-]+)*$~D', $resource)) {
            throw new DomainException('Mollie unavailable');
        }
        $options = ['auth_bearer' => $this->key, 'max_redirects' => 0, 'timeout' => 6, 'max_duration' => 12];
        if ($data !== []) {
            $options['json'] = $data;
        }
        if ($idempotency) {
            $options['headers'] = ['Idempotency-Key' => $idempotency];
        }

        return $this->http->request($method, 'https://api.mollie.com/v2/' . $resource, $options)->toArray();
    }

    public static function amount(int $cents): array
    {
        return ['currency' => 'EUR', 'value' => sprintf('%d.%02d', intdiv($cents, 100), $cents % 100)];
    }

    public static function reversalCents(mixed $amount): int
    {
        if ($amount === null) {
            return 0;
        }
        if (!is_array($amount) || ($amount['currency'] ?? null) !== 'EUR' || !is_string($amount['value'] ?? null)
            || !preg_match('/^(0|[1-9][0-9]{0,6})[.]([0-9]{2})$/D', $amount['value'], $parts)) {
            throw new DomainException('Invalid reversal amount');
        }

        return 100 * (int) $parts[1] + (int) $parts[2];
    }

    public static function id(mixed $value, string $type): string
    {
        if (!is_string($value) || !preg_match('/^' . $type . '_[a-zA-Z0-9]{4,48}$/D', $value)) {
            throw new DomainException('Invalid provider identifier');
        }

        return $value;
    }

    public static function matches(array $payment, array $order): bool
    {
        return ($payment['mode'] ?? null) === $order['environment']
            && ($payment['metadata']['order'] ?? null) === $order['ref']
            && ($payment['amount']['currency'] ?? null) === 'EUR'
            && ($payment['amount']['value'] ?? null) === self::amount((int) $order['cents'])['value']
            && ($payment['customerId'] ?? null) === $order['customer'];
    }

    public static function checkout(array $payment): string
    {
        $url = $payment['_links']['checkout']['href'] ?? '';
        if (!is_string($url) || !preg_match('~^https://(?:www|checkout|payment)\.mollie\.com/[^\s]+$~D', $url)) {
            throw new DomainException('Unavailable checkout');
        }

        return $url;
    }
}
