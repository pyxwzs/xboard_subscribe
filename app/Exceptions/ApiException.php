<?php

namespace App\Exceptions;

use Exception;

class ApiException extends Exception
{
    protected $code;
    protected $message;
    protected $errors;

    public function __construct($message = null, $code = 400, $errors = null)
    {
        $this->message = $message;
        $this->code = $code;
        $this->errors = $errors;
        parent::__construct((string) $message, (int) $code);
    }

    public function errors()
    {
        return $this->errors;
    }
}
