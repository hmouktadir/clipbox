<?php

namespace App\Exceptions;

use App\Enums\ErrorCode;
use Illuminate\Http\JsonResponse;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Throwable;

/**
 * Convertit toute exception levée sous /api en réponse
 * { "error": { "code", "message", "details" } }.
 *
 * Seuls les messages prévus pour l'utilisateur sortent : les exceptions
 * inattendues donnent un message générique (la trace est journalisée par
 * le gestionnaire d'exceptions de Laravel, jamais renvoyée).
 */
final class ApiErrorRenderer
{
    public static function render(Throwable $e): JsonResponse
    {
        return match (true) {
            $e instanceof ApiException => self::response($e->errorCode, $e->getMessage(), $e->details, $e->httpStatus()),
            $e instanceof ValidationException => self::validation($e),
            $e instanceof HttpExceptionInterface => self::http($e),
            default => self::response(ErrorCode::InternalError),
        };
    }

    /**
     * @param  array<string, mixed>  $details
     * @param  array<string, string>  $headers
     */
    public static function response(
        ErrorCode $code,
        ?string $message = null,
        array $details = [],
        ?int $status = null,
        array $headers = [],
    ): JsonResponse {
        return new JsonResponse([
            'error' => [
                'code' => $code->value,
                'message' => $message ?? $code->message(),
                'details' => (object) $details,
            ],
        ], $status ?? $code->httpStatus(), $headers);
    }

    private static function validation(ValidationException $e): JsonResponse
    {
        $errors = $e->errors();
        $first = collect($errors)->flatten()->first();

        return self::response(
            ErrorCode::ValidationFailed,
            is_string($first) ? $first : null,
            ['fields' => $errors],
            422,
        );
    }

    private static function http(HttpExceptionInterface $e): JsonResponse
    {
        $status = $e->getStatusCode();
        $headers = array_map(
            fn ($value) => is_array($value) ? implode(', ', $value) : (string) $value,
            $e->getHeaders(),
        );

        $code = match (true) {
            $status === 403 => ErrorCode::Forbidden,
            $status === 404 => ErrorCode::NotFound,
            $status === 405 => ErrorCode::MethodNotAllowed,
            $status === 429 => ErrorCode::RateLimited,
            $status >= 400 && $status < 500 => ErrorCode::BadRequest,
            default => ErrorCode::InternalError,
        };

        $details = [];
        if ($status === 429 && isset($headers['Retry-After'])) {
            $details['retry_after'] = (int) $headers['Retry-After'];
        }

        return self::response($code, null, $details, $status, $headers);
    }
}
