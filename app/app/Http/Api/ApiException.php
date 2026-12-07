<?php

namespace App\Http\Api;

use Illuminate\Http\JsonResponse;
use RuntimeException;

/**
 * Renders as {"error": {"code": "...", "message": "..."}} with the code's HTTP status.
 */
class ApiException extends RuntimeException
{
    public function __construct(public readonly ApiError $error)
    {
        parent::__construct($error->message());
    }

    public function render(): JsonResponse
    {
        return response()->json([
            'error' => [
                'code' => $this->error->value,
                'message' => $this->error->message(),
            ],
        ], $this->error->status());
    }
}
