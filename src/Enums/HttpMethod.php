<?php

declare(strict_types=1);

namespace Optinet\SelcomPgw\Enums;

/**
 * HTTP methods supported by the Selcom Payment Gateway API.
 */
enum HttpMethod: string
{
    case GET = 'GET';
    case POST = 'POST';
    case DELETE = 'DELETE';
}
