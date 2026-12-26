<?php

declare(strict_types=1);

namespace HeliomarPM\ErrorTracker\Tests\Unit;

use Exception;
use HeliomarPM\ErrorTracker\ErrorContext;
use HeliomarPM\ErrorTracker\Handlers\InMemoryHandler;
use HeliomarPM\ErrorTracker\Severity;
use PHPUnit\Framework\TestCase;

final class InMemoryHandlerTest extends TestCase
{
    public function testCapturesInspectsAndClearsRecords(): void
    {
        $handler = new InMemoryHandler();

        $this->assertSame(0, $handler->count());
        $this->assertNull($handler->getLastRecord());
        $this->assertFalse($handler->hasRecordWithSeverity(Severity::CRITICAL));

        $warning = new ErrorContext(new Exception('Slow query detected'), [], Severity::WARNING);
        $critical = new ErrorContext(new Exception('Database offline'), [], Severity::CRITICAL);

        $handler->report($warning);
        $handler->report($critical);

        $this->assertSame(2, $handler->count());
        $this->assertCount(2, $handler->getRecords());
        $this->assertSame($critical, $handler->getLastRecord());
        $this->assertTrue($handler->hasRecordWithSeverity(Severity::WARNING));
        $this->assertTrue($handler->hasRecordWithSeverity(Severity::CRITICAL));
        $this->assertFalse($handler->hasRecordWithSeverity(Severity::INFO));
        $this->assertTrue($handler->hasRecordWithMessage('Slow query', Severity::WARNING));
        $this->assertFalse($handler->hasRecordWithMessage('Slow query', Severity::CRITICAL));
        $this->assertTrue($handler->hasRecordWithMessage('Database offline'));

        $handler->clear();
        $this->assertSame(0, $handler->count());

        $handler->report($warning);
        $this->assertSame(1, $handler->count());
        $handler->reset();
        $this->assertSame(0, $handler->count());
    }

    public function testFiltersByNotifySeverities(): void
    {
        $handler = new InMemoryHandler(notifySeverities: [Severity::CRITICAL]);

        $handler->report(new ErrorContext(new Exception('Ignored info'), [], Severity::INFO));
        $handler->report(new ErrorContext(new Exception('Ignored warning'), [], Severity::WARNING));
        $this->assertSame(0, $handler->count());

        $handler->report(new ErrorContext(new Exception('Captured critical'), [], Severity::CRITICAL));
        $this->assertSame(1, $handler->count());
        $this->assertTrue($handler->hasRecordWithMessage('Captured critical', Severity::CRITICAL));
    }
}
