<?php

declare(strict_types=1);

use App\Kernel;
use Doctrine\ORM\Tools\SchemaValidator;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Console\Output\NullOutput;
use Symfony\Component\Dotenv\Dotenv;

// Executed from the card root in a separate process. Never emit SQL or connection details.
try {
    require getcwd() . '/vendor/autoload.php';
    $dotenv = new Dotenv();
    if (is_file('.env') || is_file('.env.dist') || is_file('.env.local.php')) {
        $dotenv->bootEnv(getcwd() . '/.env');
    } else {
        foreach (['.env.local', '.env.prod', '.env.prod.local'] as $file) {
            if (is_file($file)) {
                $dotenv->load($file);
            }
        }
    }
    $kernel = new Kernel('prod', false);
    $kernel->boot();
    $manager = $kernel->getContainer()->get('doctrine')->getManager();
    $connection = $manager->getConnection();
    $params = $connection->getParams();
    if ('pdo_sqlite' === $params['driver'] && is_file($params['path'] ?? '')) {
        $connection->executeStatement('PRAGMA query_only = ON');
        $connection->beginTransaction();
    } elseif ('pdo_pgsql' === $params['driver']) {
        $connection->beginTransaction();
        $connection->executeStatement('SET TRANSACTION READ ONLY');
        $connection->executeStatement("SET LOCAL statement_timeout = '15s'");
    } else {
        throw new RuntimeException();
    }

    try {
        // Use the real console listener chain, including the migrations table filter.
        $application = new Application($kernel);
        $application->setAutoExit(false);
        $application->setCatchExceptions(false);
        $invalid = $application->run(new ArrayInput(['command' => 'doctrine:schema:validate', '--skip-sync' => true]), new NullOutput());
        $validator = new SchemaValidator($manager);
        $changes = $invalid ? null : count($validator->getUpdateSchemaList());
        $status = $invalid ? 'invalid' : ($changes ? 'drift' : 'ok');
    } finally {
        $connection->rollBack();
    }
    echo json_encode(compact('status', 'invalid', 'changes'), JSON_THROW_ON_ERROR);
    exit('ok' === $status ? 0 : 1);
} catch (Throwable) {
    echo '{"status":"unavailable"}';
    exit(2);
}
