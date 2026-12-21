<?php

namespace App\Modules\Auth\Exceptions;

use Illuminate\Http\JsonResponse;
use RuntimeException;

class InvalidCredentialsException extends RuntimeException
{
    /**
     * Render the exception as an HTTP response.
     */
    public function render(): JsonResponse
    {
        return response()->json([
            'message' => 'As credenciais fornecidas são inválidas.',
            'errors' => [
                'email' => ['As credenciais fornecidas são inválidas.'],
            ],
        ], 401);
    }
}
