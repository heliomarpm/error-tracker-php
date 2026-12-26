<?php

declare(strict_types=1);

namespace HeliomarPM\ErrorTracker\Tests\Unit;

use Exception;
use HeliomarPM\ErrorTracker\ErrorContext;
use HeliomarPM\ErrorTracker\Handlers\PsrLoggerHandler;
use HeliomarPM\ErrorTracker\Severity;
use PDOException;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use Psr\Log\LoggerTrait;
use Psr\Log\LogLevel;
use Stringable;

final class PsrLoggerHandlerTest extends TestCase
{
    public function testForwardsSeveritiesAndStructuredContextToPsrLogger(): void
    {
        $spy = new class () implements LoggerInterface {
            use LoggerTrait;

            /** @var list<array{level: string, message: string, context: array<string, mixed>}> */
            public array $logs = [];

            /** @param array<string, mixed> $context */
            public function log(mixed $level, string|Stringable $message, array $context = []): void
            {
                $this->logs[] = [
                    'level' => (string)$level,
                    'message' => (string)$message,
                    'context' => $context,
                ];
            }
        };

        $handler = new PsrLoggerHandler($spy);

        $root = new PDOException('Connection lost');
        $context = new ErrorContext(
            new Exception('Checkout failed', 500, $root),
            ['post' => ['password' => '********']],
            Severity::CRITICAL,
            userName: 'maria_dev',
            appName: 'Checkout API',
            environment: 'production',
            serverName: 'web-01',
            breadcrumbs: [
                [
                    'timestamp' => '2026-12-26 01:00:00',
                    'level' => 'INFO',
                    'category' => 'flow',
                    'message' => 'Started',
                    'data' => [],
                ],
            ]
        );

        $handler->report($context);
        $handler->report(new ErrorContext(new Exception('Warn msg'), [], Severity::WARNING));
        $handler->report(new ErrorContext(new Exception('Notice msg'), [], Severity::NOTICE));
        $handler->report(new ErrorContext(new Exception('Deprecated msg'), [], Severity::DEPRECATED));
        $handler->report(new ErrorContext(new Exception('Info msg'), [], Severity::INFO));

        $this->assertCount(5, $spy->logs);
        $this->assertSame(LogLevel::CRITICAL, $spy->logs[0]['level']);
        $this->assertSame('Checkout failed', $spy->logs[0]['message']);
        $this->assertSame('Checkout API', $spy->logs[0]['context']['app_name']);
        $this->assertSame($context->hash, $spy->logs[0]['context']['hash']);
        $this->assertSame('PDOException', $spy->logs[0]['context']['previous']['class']);
        $this->assertArrayHasKey('trace', $spy->logs[0]['context']);
        $this->assertArrayHasKey('breadcrumbs', $spy->logs[0]['context']);
        $this->assertArrayHasKey('payload', $spy->logs[0]['context']);

        $this->assertSame(LogLevel::WARNING, $spy->logs[1]['level']);
        $this->assertSame(LogLevel::NOTICE, $spy->logs[2]['level']);
        $this->assertSame(LogLevel::NOTICE, $spy->logs[3]['level']);
        $this->assertSame(LogLevel::INFO, $spy->logs[4]['level']);
    }

    public function testRespectsSeverityFilterAndOptionalFlags(): void
    {
        $spy = new class () implements LoggerInterface {
            use LoggerTrait;

            /** @var list<array{level: string, message: string, context: array<string, mixed>}> */
            public array $logs = [];

            /** @param array<string, mixed> $context */
            public function log(mixed $level, string|Stringable $message, array $context = []): void
            {
                $this->logs[] = [
                    'level' => (string)$level,
                    'message' => (string)$message,
                    'context' => $context,
                ];
            }
        };

        $handler = new PsrLoggerHandler(
            logger: $spy,
            notifySeverities: [Severity::CRITICAL],
            includePayload: false,
            includeBreadcrumbs: false
        );

        $handler->report(new ErrorContext(new Exception('Ignored warning'), [], Severity::WARNING));
        $this->assertCount(0, $spy->logs);

        $handler->report(new ErrorContext(
            new Exception('Critical only'),
            ['post' => ['a' => 1]],
            Severity::CRITICAL,
            breadcrumbs: [
                [
                    'timestamp' => '2026-12-26 01:00:00',
                    'level' => 'INFO',
                    'category' => 'app',
                    'message' => 'step',
                    'data' => [],
                ],
            ]
        ));

        $this->assertCount(1, $spy->logs);
        $this->assertArrayNotHasKey('payload', $spy->logs[0]['context']);
        $this->assertArrayNotHasKey('breadcrumbs', $spy->logs[0]['context']);
    }
}
