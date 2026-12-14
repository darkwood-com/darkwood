<?php

declare(strict_types=1);

namespace App\Http;

use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;

final class InvalidPageException extends BadRequestHttpException
{
}
