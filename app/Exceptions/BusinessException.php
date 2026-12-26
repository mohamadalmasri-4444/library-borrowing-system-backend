<?php

declare(strict_types=1);

namespace App\Exceptions;

use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use RuntimeException;

/**
 * Thrown by services when a business rule is violated
 * (e.g. book out of stock, illegal status transition).
 * It is turned into a clean JSON error and is NOT reported as a bug.
 */
final class BusinessException extends RuntimeException
{
    /**
     * @param  array<string, array<int, string>>|null  $errors
     */
    public function __construct(
        string $message,
        private readonly int $status = 409,
        private readonly ?array $errors = null,
    ) {
        parent::__construct($message);
    }

    /** The action conflicts with the current state (illegal transition, no stock...). */
    public static function conflict(string $message): self
    {
        return new self($message, 409);
    }

    /** The data is well-formed but cannot be processed. */
    public static function unprocessable(string $message, ?array $errors = null): self
    {
        return new self($message, 422, $errors);
    }

    public function render(): JsonResponse
    {
        return ApiResponse::error($this->getMessage(), $this->status, $this->errors);
    }
}
