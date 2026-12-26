<?php

declare(strict_types=1);

namespace HeliomarPM\ErrorTracker\Handlers;

use HeliomarPM\ErrorTracker\ErrorContext;
use HeliomarPM\ErrorTracker\Severity;

/**
 * Armazena incidentes em memória para facilitar asserções em testes automatizados e previews.
 */
final class InMemoryHandler extends AbstractHandler
{
    /** @var list<ErrorContext> */
    private array $records = [];

    /**
     * @param array<Severity>|null $notifySeverities Níveis aceitos (null aceita todos).
     */
    public function __construct(?array $notifySeverities = null)
    {
        parent::__construct($notifySeverities);
    }

    public function report(ErrorContext $context): void
    {
        if (!$this->shouldReport($context)) {
            return;
        }

        $this->records[] = $context;
    }

    /**
     * @return list<ErrorContext>
     */
    public function getRecords(): array
    {
        return $this->records;
    }

    public function getLastRecord(): ?ErrorContext
    {
        if ($this->records === []) {
            return null;
        }

        return $this->records[count($this->records) - 1];
    }

    public function count(): int
    {
        return count($this->records);
    }

    public function hasRecordWithMessage(string $substring, ?Severity $severity = null): bool
    {
        foreach ($this->records as $record) {
            if ($severity !== null && $record->severity !== $severity) {
                continue;
            }

            if (str_contains($record->message, $substring)) {
                return true;
            }
        }

        return false;
    }

    public function hasRecordWithSeverity(Severity $severity): bool
    {
        foreach ($this->records as $record) {
            if ($record->severity === $severity) {
                return true;
            }
        }

        return false;
    }

    public function clear(): void
    {
        $this->records = [];
    }

    public function reset(): void
    {
        $this->clear();
    }
}
