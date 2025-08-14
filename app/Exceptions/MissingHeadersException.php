<?php

namespace App\Exceptions;

use Exception;
use Illuminate\Support\Facades\Log;


class MissingHeadersException extends Exception
{
    public function __construct($message = "Dynamic headers or macAddress columns could not be fetched.", $code = 0, Exception $previous = null)
    {
        parent::__construct($message, $code, $previous);
    }

    public function report()
    {
        Log::error($this->getMessage());
    }

    public function render($request)
    {
        return response()->json([
            'error' => 'MissingHeadersException',
            'message' => $this->getMessage(),
            'request' => $request->all()
        ], 500);
    }
}
