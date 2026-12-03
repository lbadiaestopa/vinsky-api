<?php

namespace App\Exceptions;

use Symfony\Component\HttpKernel\Exception\HttpException;

class GoogleAuthException extends HttpException
{
    public function __construct(
        public readonly string $errorCode,
        string $message,
        int $statusCode = 403
    ) {
        parent::__construct($statusCode, $message);
    }
}