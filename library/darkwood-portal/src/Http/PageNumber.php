<?php

declare(strict_types=1);

namespace App\Http;

use Symfony\Component\HttpFoundation\Request;

final class PageNumber
{
    public static function fromRequest(Request $request, int $pageSize): int
    {
        $value = $request->query->all()['page'] ?? 1;
        $page = filter_var($value, \FILTER_VALIDATE_INT);

        // KnpPaginator computes the integer offset as (page - 1) * pageSize.
        if (false === $page || $page - 1 > intdiv(\PHP_INT_MAX, $pageSize)) {
            throw new InvalidPageException('Invalid page number.');
        }

        return max(1, $page);
    }
}
