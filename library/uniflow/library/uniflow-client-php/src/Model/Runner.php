<?php

namespace App\Model;

include __DIR__ . '/../../lib/js2php/build/JSInterpreter.php';

use App\Bridge\AgentBridge;
use App\Bridge\ConsoleBridge;
use NeuronAI\Chat\Messages\UserMessage;

class Runner {

    public function __construct(private readonly AgentBridge $agentBridge) {
    }

    public function run($flows): void {
        $context = [
            //'console' => (new ConsoleBridge())->getBridge(),
            'log' => function(...$args): void {
                echo implode(' ', $args) . PHP_EOL;
            },
            'agent' => $this->agentBridge->getBridge(),
        ];

        /*$message = new UserMessage("I would like to respond to important emails.

        Please find important unread emails in my inbox and summarize them here (leave out details, because people are watching).

        Then, find a free slot this week (May 14 2025) in my calendar that would be ideal to respond to ALL important emails and create a calendar event.");*/
        $message = new UserMessage("fetch my last email subject from gmail");
        //$message = new UserMessage("recherche l'entreprise LaPoste à Paris");
        $agent = $context['agent'];
        echo $agent->chat($message)->getMessage()?->getContent()."\n";
    }
}
