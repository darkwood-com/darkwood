<?php

declare(strict_types=1);

namespace App\Tests;

use App\Security\OAuthRedirectFilteringClientManager;
use League\Bundle\OAuth2ServerBundle\Manager\ClientFilter;
use League\Bundle\OAuth2ServerBundle\Manager\ClientManagerInterface;
use League\Bundle\OAuth2ServerBundle\Model\Client;
use League\Bundle\OAuth2ServerBundle\ValueObject\Grant;
use League\Bundle\OAuth2ServerBundle\ValueObject\RedirectUri;
use League\Bundle\OAuth2ServerBundle\ValueObject\Scope;
use PHPUnit\Framework\TestCase;

final class OAuthRedirectFilteringClientManagerTest extends TestCase
{
    public function testRedirectMatchesAreExactAndPreserveGrantAndScopeCriteria(): void
    {
        $callback = new RedirectUri('https://example.test/first_callback');
        $second = new RedirectUri('https://example.test/second%20callback');
        $grant = new Grant('authorization_code');
        $scope = new Scope('openid');
        $matching = (new Client('Matching', 'matching', null))->setRedirectUris($callback, $second);
        $partial = (new Client('Partial', 'partial', null))->setRedirectUris($callback);
        $nearMatch = (new Client('Near match', 'near-match', null))
            ->setRedirectUris(new RedirectUri('https://example.test/firstXcallback'), $second)
        ;

        $inner = $this->createMock(ClientManagerInterface::class);
        $inner->expects(self::once())->method('list')->with(self::callback(
            static fn (ClientFilter $criteria): bool => [] === $criteria->getRedirectUris()
                && [$grant] === $criteria->getGrants()
                && [$scope] === $criteria->getScopes(),
        ))->willReturn([$partial, $nearMatch, $matching]);

        $filter = ClientFilter::create()
            ->addGrantCriteria($grant)
            ->addScopeCriteria($scope)
            ->addRedirectUriCriteria($callback, $second)
        ;

        self::assertSame([$matching], (new OAuthRedirectFilteringClientManager($inner))->list($filter));
        self::assertSame([$callback, $second], $filter->getRedirectUris());
    }
}
