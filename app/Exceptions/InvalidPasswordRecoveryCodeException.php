<?php

namespace App\Exceptions;

use RuntimeException;

class InvalidPasswordRecoveryCodeException extends RuntimeException
{
    public function __construct()
    {
        parent::__construct('The recovery information is invalid.');
    }
}
