<?php

declare(strict_types=1);

namespace HeliomarPM\ErrorTracker\Processors;

/**
 * Enriquecedor de contexto que anexa um identificador único da requisição atual (`request_id`).
 */
final class RequestIdProcessor
{
    private ?string $generatedId = null;

    public function __construct(
        private readonly string $headerKey = 'HTTP_X_REQUEST_ID',
        private readonly string $contextKey = 'request_id',
        private readonly bool $generateIfMissing = true,
    ) {}

    /**
     * @param array<string, mixed> $context
     * @return array<string, mixed>
     */
    public function __invoke(array $context): array
    {
        $headerValue = $_SERVER[$this->headerKey] ?? null;
        if (is_string($headerValue) && trim($headerValue) !== '') {
            return array_merge($context, [$this->contextKey => trim($headerValue)]);
        }

        if ($this->generateIfMissing) {
            $this->generatedId ??= bin2hex(random_bytes(8));

            return array_merge($context, [$this->contextKey => $this->generatedId]);
        }

        return $context;
    }

    public function reset(): void
    {
        $this->generatedId = null;
    }
}
