<?php

namespace App\Exceptions;

use RuntimeException;

/**
 * Refused: it would leave the app without any active administrator.
 */
class LastAdminException extends RuntimeException
{
    public function __construct()
    {
        parent::__construct('Il doit rester au moins un administrateur actif.');
    }
}
