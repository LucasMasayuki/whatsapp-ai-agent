<?php

namespace App\WhatsApp\Exceptions;

use RuntimeException;

final class WhatsAppApiException extends RuntimeException
{
    public function __construct(
        public readonly int $httpStatus,
        public readonly ?int $metaCode,
        string $message,
        public readonly array $error = [],
    ) {
        parent::__construct($message, $httpStatus);
    }

    public static function fromResponse(int $httpStatus, array $body): self
    {
        $error = $body['error'] ?? [];

        return new self(
            httpStatus: $httpStatus,
            metaCode: isset($error['code']) ? (int) $error['code'] : null,
            message: $error['message'] ?? "WhatsApp API returned HTTP {$httpStatus}",
            error: $error,
        );
    }

    /**
     * Rate limits and server errors are worth retrying. Other 4xx (bad
     * number, outside the 24h window, invalid token) will fail again.
     */
    public function isRetryable(): bool
    {
        return $this->httpStatus === 429 || $this->httpStatus >= 500 || $this->httpStatus === 0;
    }
}
