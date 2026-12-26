<?php

declare(strict_types=1);

namespace HeliomarPM\ErrorTracker\Tests\Unit;

use HeliomarPM\ErrorTracker\ErrorContext;
use HeliomarPM\ErrorTracker\Formatters\JsonFormatter;
use HeliomarPM\ErrorTracker\Severity;
use PDOException;
use PHPUnit\Framework\TestCase;
use RuntimeException;

final class JsonFormatterTest extends TestCase
{
    public function testFormatsCompleteContextAsSingleLineNdjson(): void
    {
        $root = new PDOException('Connection refused', 2002);
        $exception = new RuntimeException('Payment failed', 500, $root);
        $context = new ErrorContext(
            $exception,
            [
                'post' => ['password' => '********'],
                'context' => [
                    'sql' => 'SELECT * FROM orders WHERE id = :id',
                    'sql_params' => ['id' => 42],
                ],
            ],
            Severity::CRITICAL,
            userName: 'ana_dev',
            appName: 'Checkout API',
            environment: 'production',
            serverName: 'web-01',
            breadcrumbs: [
                [
                    'timestamp' => '2026-12-26 00:50:00',
                    'level' => 'INFO',
                    'category' => 'checkout',
                    'message' => 'Started',
                    'data' => ['cart' => 10],
                ],
            ]
        );

        $formatter = new JsonFormatter();
        $json = $formatter->format($context);

        $this->assertStringNotContainsString("\n", $json);

        $decoded = json_decode($json, true, 512, JSON_THROW_ON_ERROR);
        $this->assertSame('CRITICAL', $decoded['severity']);
        $this->assertSame('critical', $decoded['severity_value']);
        $this->assertSame('Checkout API', $decoded['app_name']);
        $this->assertSame('production', $decoded['environment']);
        $this->assertSame('web-01', $decoded['server_name']);
        $this->assertSame('RuntimeException', $decoded['exception_class']);
        $this->assertSame('Payment failed', $decoded['message']);
        $this->assertSame('ana_dev', $decoded['user']);
        $this->assertSame($context->hash, $decoded['hash']);
        $this->assertSame('PDOException', $decoded['previous']['class']);
        $this->assertSame('SELECT * FROM orders WHERE id = :id', $decoded['sql']['query']);
        $this->assertArrayHasKey('trace', $decoded);
        $this->assertArrayHasKey('breadcrumbs', $decoded);
        $this->assertArrayHasKey('payload', $decoded);
        $this->assertArrayHasKey('request', $decoded);
    }

    public function testRespectsOptionalFlagsAndPrettyPrint(): void
    {
        $context = new ErrorContext(
            new RuntimeException('Slim log'),
            ['post' => ['a' => 1]],
            Severity::WARNING,
            breadcrumbs: [
                [
                    'timestamp' => '2026-12-26 00:50:00',
                    'level' => 'INFO',
                    'category' => 'app',
                    'message' => 'step',
                    'data' => [],
                ],
            ]
        );

        $formatter = new JsonFormatter(
            includeTrace: false,
            includePayload: false,
            includeBreadcrumbs: false,
            prettyPrint: true
        );

        $json = $formatter($context);

        $this->assertStringContainsString("\n", $json);
        $decoded = json_decode($json, true, 512, JSON_THROW_ON_ERROR);
        $this->assertArrayNotHasKey('trace', $decoded);
        $this->assertArrayNotHasKey('payload', $decoded);
        $this->assertArrayNotHasKey('breadcrumbs', $decoded);
        $this->assertSame('Slim log', $decoded['message']);
    }
}
