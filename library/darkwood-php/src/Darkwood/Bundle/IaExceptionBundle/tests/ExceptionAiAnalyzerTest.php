<?php

declare(strict_types=1);

namespace Darkwood\IaExceptionBundle\Tests;

use Darkwood\IaExceptionBundle\Service\ExceptionAiAnalyzer;
use Generator;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use Symfony\AI\Agent\AgentInterface;
use Symfony\AI\Agent\Execution\Execution;
use Symfony\AI\Agent\Execution\Update\Result;
use Symfony\AI\Platform\Message\MessageBag;
use Symfony\AI\Platform\Result\TextResult;
use Symfony\Component\Cache\Adapter\ArrayAdapter;

final class ExceptionAiAnalyzerTest extends TestCase
{
    public function testAnalysisConsumesTheFinalResultAndCachesIt(): void
    {
        $agent = $this->createMock(AgentInterface::class);
        $agent->expects(self::once())->method('call')
            ->with(self::isInstanceOf(MessageBag::class))
            ->willReturn(new Execution(static function (): Generator {
                yield new Result(new TextResult('{"english_exception":"Missing entry","confidence":0.9}'));
            }))
        ;

        $analyzer = new ExceptionAiAnalyzer($agent, new ArrayAdapter(), 60, 1000, false);
        $exception = new RuntimeException('Sample');
        self::assertSame('Missing entry', $analyzer->analyze($exception)?->englishException);
        self::assertSame(0.9, $analyzer->analyze($exception)?->confidence);
    }
}
