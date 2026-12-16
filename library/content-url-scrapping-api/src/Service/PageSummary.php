<?php

declare(strict_types=1);

namespace App\Service;

use Flow\FlowFactory;
use Flow\Ip;
use Symfony\Component\HttpClient\NoPrivateNetworkHttpClient;
use Symfony\Contracts\HttpClient\HttpClientInterface;

class PageSummary
{
    private readonly NoPrivateNetworkHttpClient $web;

    public function __construct(HttpClientInterface $httpClient, private readonly string $openaiApiKey)
    {
        $this->web = new NoPrivateNetworkHttpClient($httpClient);
    }

    public function generate(string $url): string
    {
        $summary = null;
        $flow = (new FlowFactory())->create(function () use (&$summary) {
            yield function (string $url) use (&$summary): void {
                $content = $this->web->request('GET', $url, [
                    'timeout' => 5,
                    'max_duration' => 10,
                    'max_redirects' => 0,
                    'on_progress' => static function (int $received, int $total): void {
                        if (max($received, $total) > 2_000_000) {
                            throw new \RuntimeException('Page too large.');
                        }
                    },
                ])->getContent();
                $result = \OpenAI::client($this->openaiApiKey)->chat()->create([
                    'model' => 'gpt-6-luna',
                    'reasoning_effort' => 'none',
                    'messages' => [
                        ['role' => 'system', 'content' => 'First provide a concise summary of the webpage content. Then on a new line after "TAGS:", list up to 10 relevant single-word or short-phrase tags, separated by commas.'],
                        ['role' => 'user', 'content' => $content],
                    ],
                    'max_completion_tokens' => 400,
                ]);
                $summary = $result->choices[0]->message->content;
            };
        });

        $flow(new Ip($url));
        $flow->await();

        return $summary ?? throw new \RuntimeException('No summary returned.');
    }
}
