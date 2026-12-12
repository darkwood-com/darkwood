<?php

return [
    'dsn' => env('SENTRY_LARAVEL_DSN', env('SENTRY_DSN')),
    'environment' => env('SENTRY_ENVIRONMENT', env('APP_ENV', 'production')),
    'release' => env('SENTRY_RELEASE'),
    'send_default_pii' => false,
    'max_request_body_size' => 'none',
    'traces_sample_rate' => 0.0,
    'enable_logs' => false,
    'enable_metrics' => false,
    'ignore_exceptions' => [
        Symfony\Component\HttpKernel\Exception\BadRequestHttpException::class,
        Symfony\Component\HttpKernel\Exception\NotFoundHttpException::class,
        Symfony\Component\HttpKernel\Exception\MethodNotAllowedHttpException::class,
        Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException::class,
        Symfony\Component\HttpKernel\Exception\TooManyRequestsHttpException::class,
    ],
];
