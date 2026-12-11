<?php

declare(strict_types=1);

namespace Darkwood\Bundle\DarkwoodBundle\Landing;

use Darkwood\Bundle\DarkwoodBundle\Customer\Customers;
use DateTimeImmutable;
use DateTimeZone;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;
use Darkwood\Bundle\DarkwoodBundle\Landing\Entity\LandingPage;
use Darkwood\Bundle\DarkwoodBundle\Landing\Entity\LandingSubscription;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

final readonly class LandingSubscriptions
{
    public function __construct(
        private EntityManagerInterface $entityManager,
        private Customers $customers,
        private UrlGeneratorInterface $urls,
        private string $secret,
    ) {}

    /** @return array{string, LandingSubscription}|null */
    public function request(LandingPage $landing, string $email): ?array
    {
        return $this->entityManager->wrapInTransaction(function () use ($landing, $email): ?array {
            $this->entityManager->lock($landing, LockMode::PESSIMISTIC_WRITE);
            $customerUid = $this->customers->findOrCreate($email)['uid'];
            $subscription = $this->entityManager->getRepository(LandingSubscription::class)->findOneBy([
                'landingPage' => $landing,
                'customerUid' => $customerUid,
            ]) ?? new LandingSubscription($landing, $customerUid);
            $token = bin2hex(random_bytes(32));
            if (!$subscription->requestConfirmation($token, $this->now())) {
                return null;
            }

            $this->entityManager->persist($subscription);

            return [$token, $subscription];
        });
    }

    public function confirm(LandingPage $landing, string $token): bool
    {
        return $this->entityManager->wrapInTransaction(function () use ($landing, $token): bool {
            $this->entityManager->lock($landing, LockMode::PESSIMISTIC_WRITE);
            $subscription = $this->entityManager->getRepository(LandingSubscription::class)->findOneBy([
                'landingPage' => $landing,
                'confirmationHash' => hash('sha256', $token),
            ]);

            return $subscription?->confirm($this->now()) ?? false;
        });
    }

    public function unsubscribe(LandingPage $landing, string $token): bool
    {
        [$nonce, $signature] = explode('.', $token, 2);
        if (!hash_equals($this->sign($landing, $nonce), $signature)) {
            return false;
        }

        return $this->entityManager->wrapInTransaction(function () use ($landing, $nonce): bool {
            $this->entityManager->lock($landing, LockMode::PESSIMISTIC_WRITE);
            $subscription = $this->entityManager->getRepository(LandingSubscription::class)->findOneBy([
                'landingPage' => $landing,
                'unsubscribeNonce' => $nonce,
            ]);
            $subscription?->unsubscribe($this->now());

            return $subscription !== null;
        });
    }

    public function unsubscribePath(LandingSubscription $subscription, ?string $locale = null): string
    {
        $nonce = $subscription->unsubscribeNonce();

        return $this->urls->generate('darkwood_landing_unsubscribe', [
            'slug' => $subscription->landingPage->slug,
            'token' => $nonce.'.'.$this->sign($subscription->landingPage, $nonce),
            'lang' => $locale,
        ]);
    }

    /** @return iterable<LandingSubscription> */
    public function confirmed(LandingPage $landing): iterable
    {
        return $this->entityManager->getRepository(LandingSubscription::class)->createQueryBuilder('subscription')
            ->where('subscription.landingPage = :landing')
            ->andWhere('subscription.confirmedAt IS NOT NULL AND subscription.unsubscribedAt IS NULL')
            ->setParameter('landing', $landing)
            ->orderBy('subscription.id', 'ASC')
            ->getQuery()
            ->toIterable();
    }

    private function sign(LandingPage $landing, string $nonce): string
    {
        return hash_hmac('sha256', 'darkwood-landing-unsubscribe:'.$landing->slug.':'.$nonce, $this->secret);
    }

    private function now(): DateTimeImmutable
    {
        return new DateTimeImmutable('now', new DateTimeZone('UTC'));
    }
}
