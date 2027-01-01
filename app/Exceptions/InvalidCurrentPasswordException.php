<?php

namespace App\Exceptions;

use RuntimeException;

class InvalidCurrentPasswordException extends RuntimeException
{
    public function __construct()
    {
        parent::__construct('The current password is invalid.');
    }
}
