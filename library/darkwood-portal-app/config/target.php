<?php

declare(strict_types=1);

// Development default. A build chooses an explicit target before packaging.
if (PHP_SAPI === 'cli-server' && getenv('TARGET') === 'production') {
    return ['production', 'https://api.darkwood.com'];
}

return ['development', 'http://127.0.0.1:18951'];
