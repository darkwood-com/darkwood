<?php

declare(strict_types=1);

namespace App\Tests;

use App\Job\SymfonyCertification\CertificationIndex;
use PHPUnit\Framework\TestCase;
use Symfony\AI\Platform\Bridge\Ollama\Factory as Ollama;
use Symfony\AI\Platform\Bridge\OpenAi\Factory as OpenAi;
use Symfony\AI\Store\Document\Metadata;
use Symfony\AI\Store\Document\TextDocument;
use Symfony\Component\Cache\Adapter\ArrayAdapter;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\JsonMockResponse;

final class AppTest extends TestCase
{
    public function testCertificationIndexUsesCachedEmbeddingsAndRetrievesContext(): void
    {
        foreach (['openai', 'ollama'] as $provider) {
            $embeddings = 0;
            $client = new MockHttpClient(static function (string $method, string $url, array $options) use (&$embeddings): JsonMockResponse {
                $body = $options['body'];
                $vector = [0.1, 0.2, 0.3];
                if (str_ends_with($url, '/show')) {
                    return new JsonMockResponse(['capabilities' => [str_contains($body, 'nomic') ? 'embedding' : 'completion']]);
                }
                if (str_ends_with($url, '/embed')) {
                    $embeddings++;

                    return new JsonMockResponse(['embeddings' => [$vector]]);
                }
                if (str_ends_with($url, '/embeddings')) {
                    $embeddings++;

                    return new JsonMockResponse(['data' => [['embedding' => $vector, 'index' => 0]]]);
                }

                self::assertStringContainsString('example-source', $body);
                self::assertStringContainsString('example text', $body);
                if (str_ends_with($url, '/chat')) {
                    return new JsonMockResponse(['message' => ['content' => 'done', 'role' => 'assistant'], 'done' => true]);
                }

                self::assertStringEndsWith('/responses', $url);

                return new JsonMockResponse(['id' => 'response', 'output' => [[
                    'id' => 'id',
                    'type' => 'message',
                    'role' => 'assistant',
                    'content' => [['type' => 'output_text', 'text' => 'done']],
                ]]]);
            });

            [$platform, $chat, $embedding] = 'openai' === $provider
                ? [OpenAi::createPlatform('sk-test', $client), 'gpt-4o-mini', 'text-embedding-3-small']
                : [Ollama::createPlatform('http://localhost:11434/', httpClient: $client), 'llama3.2', 'nomic-embed-text'];
            $path = tempnam(sys_get_temp_dir(), 'certification');
            self::assertNotFalse($path);

            try {
                $index = new CertificationIndex($platform, $chat, $embedding, $path, new ArrayAdapter());
                $documents = [new TextDocument('doc', str_repeat('example text ', 30), new Metadata([Metadata::KEY_SOURCE => 'example-source']))];
                $index->rebuild($documents);
                $index->rebuild($documents);
                $index->load();
                self::assertSame('done', $index->answerQuestion('test question'));
                self::assertSame(3, $embeddings, 'Two unique chunks and one query');
            } finally {
                unlink($path);
            }
        }
    }
}
