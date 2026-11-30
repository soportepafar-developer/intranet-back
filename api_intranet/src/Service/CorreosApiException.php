<?php

namespace App\Service;

/**
 * Exception thrown when the external Correos API returns an error or cannot be reached.
 */
class CorreosApiException extends \RuntimeException
{
    private int $httpStatus;
    private ?string $apiError;

    public function __construct(string $message, int $httpStatus = 502, ?string $apiError = null, ?\Throwable $previous = null)
    {
        parent::__construct($message, $httpStatus, $previous);
        $this->httpStatus = $httpStatus;
        $this->apiError = $apiError;
    }

    public function getHttpStatus(): int
    {
        return $this->httpStatus;
    }

    public function getApiError(): ?string
    {
        return $this->apiError;
    }
}
