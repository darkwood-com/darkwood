<?php

declare(strict_types=1);

namespace Darkwood\IaExceptionBundle\Service;

use Darkwood\IaExceptionBundle\Model\ExceptionAiAnalysis;
use Darkwood\IaExceptionBundle\Model\ExceptionContext;
use InvalidArgumentException;
use Psr\Cache\CacheItemPoolInterface;
use Symfony\AI\Agent\AgentInterface;
use Symfony\AI\Platform\Message\Message;
use Symfony\AI\Platform\Message\MessageBag;
use Throwable;

use function array_slice;
use function is_array;
use function is_string;

/**
 * Analyzes exceptions via Symfony AI Agent. All failures fallback silently.
 */
final readonly class ExceptionAiAnalyzer
{
    private const string SYSTEM_PROMPT = <<<'PROMPT'
You are an exception analysis assistant. Return ONLY valid JSON. No markdown, no prose, no code blocks.
Never include secrets or sensitive data. Use probabilistic language (e.g. "may", "might", "possibly").
These are hypotheses, not guarantees.

JSON schema:
{
  "english_exception": "string - clear human-readable explanation of the error",
  "probable_causes": ["string", "..."],
  "suggested_fixes": ["string", "..."],
  "confidence": 0.0-1.0,
  "safe_log_summary": "string - brief summary safe for logs, no secrets"
}
PROMPT;

    public function __construct(
        private AgentInterface $agent,
        private CacheItemPoolInterface $cache,
        private int $cacheTtl,
        int $timeoutMs,
        private bool $includeTrace,
    ) {
        if ($timeoutMs <= 0) {
            throw new InvalidArgumentException('Timeout must be positive.');
        }
    }

    /**
     * Returns AI analysis or null on any failure (timeout, parse error, etc).
     */
    public function analyze(Throwable $exception): ?ExceptionAiAnalysis
    {
        return $this->analyzeFromContext(ExceptionContext::fromThrowable($exception));
    }

    /**
     * Analyzes from stored exception context (for async endpoint). Returns null on any failure.
     */
    public function analyzeFromContext(ExceptionContext $context): ?ExceptionAiAnalysis
    {
        $fingerprint = $this->buildFingerprintFromContext($context);

        if ($this->cacheTtl > 0) {
            $cached = $this->cache->getItem($fingerprint);
            if ($cached->isHit()) {
                $data = $cached->get();

                return $this->hydrate($data);
            }
        }

        try {
            $analysis = $this->callAgentWithUserContent($this->buildUserContentFromContext($context));
        } catch (Throwable) {
            return null;
        }

        if ($analysis instanceof ExceptionAiAnalysis && $this->cacheTtl > 0) {
            $item = $this->cache->getItem($fingerprint);
            $item->set($analysis->toArray());
            $item->expiresAfter($this->cacheTtl);
            $this->cache->save($item);
        }

        return $analysis;
    }

    private function buildFingerprintFromContext(ExceptionContext $context): string
    {
        $parts = [
            $context->class,
            (string) $context->line,
        ];

        if ($this->includeTrace && $context->trace !== '') {
            $top = implode("\n", array_slice(explode("\n", $context->trace), 0, 10));
            $parts[] = hash('xxh128', $top);
        }

        return 'darkwood_ia_exception_safe_' . hash('xxh128', implode("\0", $parts));
    }

    private function callAgentWithUserContent(string $userContent): ?ExceptionAiAnalysis
    {
        $messages = new MessageBag(
            Message::forSystem(self::SYSTEM_PROMPT),
            Message::ofUser($userContent)
        );

        // Timeout enforced via AI platform's http_client; configure timeout there
        $result = $this->agent->call($messages);

        $content = $result->getContent();
        if (!is_string($content) || trim($content) === '') {
            return null;
        }

        $content = $this->extractJson($content);
        $data = json_decode($content, true);
        if (!is_array($data)) {
            return null;
        }

        return $this->hydrate($data);
    }

    private function buildUserContentFromContext(ExceptionContext $context): string
    {
        $parts = [
            'Exception: ' . $context->class,
            'Line: ' . (string) $context->line,
        ];

        if ($this->includeTrace && $context->trace !== '') {
            $parts[] = 'Trace:';
            $parts[] = $context->trace;
        }

        return implode("\n", $parts);
    }

    private function extractJson(string $content): string
    {
        $content = trim($content);
        if (str_starts_with($content, '```')) {
            $content = preg_replace('/^```\w*\s*/', '', $content);
            $content = preg_replace('/\s*```\s*$/', '', $content);
        }

        return trim($content);
    }

    /**
     * @param array<string, mixed> $data
     */
    private function hydrate(array $data): ?ExceptionAiAnalysis
    {
        $englishException = $data['english_exception'] ?? '';
        $probableCauses = $data['probable_causes'] ?? [];
        $suggestedFixes = $data['suggested_fixes'] ?? [];
        $confidence = isset($data['confidence']) ? (float) $data['confidence'] : 0.0;
        $safeLogSummary = $data['safe_log_summary'] ?? '';

        if (!is_string($englishException) || $englishException === '') {
            return null;
        }
        if (!is_array($probableCauses)) {
            $probableCauses = [];
        }
        $probableCauses = array_values(array_filter(array_map(strval(...), $probableCauses)));
        if (!is_array($suggestedFixes)) {
            $suggestedFixes = [];
        }
        $suggestedFixes = array_values(array_filter(array_map(strval(...), $suggestedFixes)));
        $confidence = clamp($confidence, 0, 1);
        if (!is_string($safeLogSummary)) {
            $safeLogSummary = '';
        }

        return new ExceptionAiAnalysis(
            englishException: $englishException,
            probableCauses: $probableCauses,
            suggestedFixes: $suggestedFixes,
            confidence: $confidence,
            safeLogSummary: $safeLogSummary ?: $englishException
        );
    }
}
