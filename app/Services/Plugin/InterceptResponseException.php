<?php

namespace App\Services\Plugin;

use Exception;

class InterceptResponseException extends Exception
{
    public function __construct(public mixed $response)
    {
        parent::__construct('Response intercepted by hook');
    }
}
