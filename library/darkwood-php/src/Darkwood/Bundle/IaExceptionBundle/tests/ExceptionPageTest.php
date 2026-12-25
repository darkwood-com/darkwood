<?php

declare(strict_types=1);

namespace Darkwood\IaExceptionBundle\Tests;

use Darkwood\IaExceptionBundle\Controller\AiExceptionController;
use Darkwood\IaExceptionBundle\EventSubscriber\IaExceptionSubscriber;
use Darkwood\IaExceptionBundle\Service\ExceptionAiAnalyzer;
use Darkwood\IaExceptionBundle\Service\ExceptionContextStore;
use Generator;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use Symfony\AI\Agent\AgentInterface;
use Symfony\AI\Agent\Execution\Execution;
use Symfony\AI\Agent\Execution\Update\Result;
use Symfony\AI\Platform\Result\TextResult;
use Symfony\Component\Cache\Adapter\ArrayAdapter;
use Symfony\Component\ErrorHandler\ErrorRenderer\HtmlErrorRenderer;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Event\ExceptionEvent;
use Symfony\Component\HttpKernel\HttpKernelInterface;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Twig\Environment;
use Twig\Loader\FilesystemLoader;

use function dirname;

final class ExceptionPageTest extends TestCase
{
    #[DataProvider('provideDebugPanelCases')]
    public function testDebugPanel(bool $async, bool $debug): void
    {
        $loader = new FilesystemLoader();
        $loader->addPath(dirname(__DIR__) . '/src/Resources/views', 'DarkwoodIaException');
        $twig = new Environment($loader, ['strict_variables' => true, 'autoescape' => 'html']);
        $renderer = new HtmlErrorRenderer(true);
        $renderer->setNonce('test-script', 'test-style');
        $agent = $this->createMock(AgentInterface::class);
        $agent->expects($debug ? self::once() : self::never())->method('call')
            ->willReturn(new Execution(static function (): Generator {
                yield new Result(new TextResult('{"english_exception":"Missing entry <script>alert(1)</script>","probable_causes":["Key not found"],"suggested_fixes":["Check the lookup key"],"confidence":0.9}'));
            }))
        ;
        $cache = new ArrayAdapter();
        $store = new ExceptionContextStore($cache, 300);
        $analyzer = new ExceptionAiAnalyzer($agent, $cache, 60, 1000, false);
        $urls = self::createStub(UrlGeneratorInterface::class);
        $urls->method('generate')->willReturnCallback(static fn ($name, $params) => '/analysis/' . $params['error_id']);
        $subscriber = new IaExceptionSubscriber($analyzer, $store, $renderer, $urls, $twig, $debug, true, [500], $async);
        $event = new ExceptionEvent(self::createStub(HttpKernelInterface::class), Request::create('/'), HttpKernelInterface::MAIN_REQUEST, new RuntimeException('Product not found', 0, new RuntimeException('Invalid catalog key')));
        $subscriber->onKernelException($event);
        if (!$debug) {
            self::assertNull($event->getResponse());

            return;
        }

        $response = $event->getResponse();
        self::assertNotNull($response);
        self::assertSame(500, $response->getStatusCode());
        self::assertTrue($response->headers->hasCacheControlDirective('no-store'));
        $html = (string) $response->getContent();
        self::assertMatchesRegularExpression('/exception-chain.*dw-analysis-card".*container exception-content"/s', $html);
        self::assertStringContainsString('<style nonce="test-style">', $html);
        self::assertStringContainsString('<script nonce="test-script">', $html);
        self::assertSame($async, str_contains($html, 'Analyze with AI'));
        if ($async) {
            self::assertSame(1, preg_match('~action="/analysis/([a-f0-9]{32})"~', $html, $matches));
            $controller = new AiExceptionController($store, $analyzer, $twig, true, true);
            $result = (string) $controller(Request::create('/analysis/' . $matches[1], 'POST', server: ['HTTP_ACCEPT' => 'text/html']), $matches[1])->getContent();
        } else {
            $result = $html;
        }
        self::assertStringContainsString('Missing entry', $result);
        self::assertStringNotContainsString('<script>alert(1)</script>', $result);
    }

    /** @return iterable<string, array{bool, bool}> */
    public static function provideDebugPanelCases(): iterable
    {
        yield 'manual' => [true, true];
        yield 'immediate' => [false, true];
        yield 'production' => [true, false];
    }
}
