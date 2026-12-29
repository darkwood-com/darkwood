<?php

declare(strict_types=1);

use Flow\Attribute\AsJob;
use Flow\Ip;
use Flow\JobCatalogue;

require getenv('FLOW_AUTOLOAD') ?: dirname(__DIR__) . '/vendor/autoload.php';

#[AsJob('clean', 'Remove surrounding whitespace')]
function cleanInput(string $value): string
{
    return trim($value);
}

$jobs = new JobCatalogue();
$jobs->register(cleanInput(...));
$jobs->register(static fn (string $value): int => strlen($value), 'length');
$jobs->register(static fn (int $value): bool => $value % 2 === 0, 'even');
$jobs->register(static function (bool $even): void {
    echo $even ? "even\n" : "odd\n";
}, 'display', ['console']);
$plan = json_decode('{"version":1,"steps":[{"job":"clean"},{"job":"length","capacity":2},{"job":"even"},{"job":"display"}]}', true, 16, JSON_THROW_ON_ERROR);
$report = $jobs->check($plan['steps']);
if ($report['unchecked'] || $report['errors']) {
    throw new LogicException('Expected a checked pipeline.');
}
$flow = $jobs->prepare($plan, ['console']);
foreach ([' Flow ', 'PHP'] as $value) {
    $flow(new Ip($value));
    $flow->await();
}
