<?php

declare(strict_types=1);

namespace HeliomarPM\ErrorTracker\Tests\Unit;

use Exception;
use HeliomarPM\ErrorTracker\ErrorContext;
use HeliomarPM\ErrorTracker\Handlers\StreamHandler;
use HeliomarPM\ErrorTracker\Severity;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

final class StreamHandlerTest extends TestCase
{
    public function testWritesNdjsonLinesToResourceStream(): void
    {
        $stream = fopen('php://memory', 'r+b');
        $this->assertIsResource($stream);

        try {
            $handler = new StreamHandler($stream);
            $handler->report(new ErrorContext(new Exception('First error'), [], Severity::WARNING));
            $handler->report(new ErrorContext(new Exception('Second error'), [], Severity::CRITICAL));

            rewind($stream);
            $content = (string)stream_get_contents($stream);
            $lines = array_values(array_filter(explode(PHP_EOL, trim($content))));

            $this->assertCount(2, $lines);
            $first = json_decode($lines[0], true, 512, JSON_THROW_ON_ERROR);
            $second = json_decode($lines[1], true, 512, JSON_THROW_ON_ERROR);

            $this->assertSame('First error', $first['message']);
            $this->assertSame('WARNING', $first['severity']);
            $this->assertSame('Second error', $second['message']);
            $this->assertSame('CRITICAL', $second['severity']);
        } finally {
            fclose($stream);
        }
    }

    public function testWritesToFilePathWithLockingAndFiltersSeverities(): void
    {
        $tmpDir = sys_get_temp_dir() . '/et_stream_test_' . uniqid();
        $tmpFile = "{$tmpDir}/errors.jsonl";

        try {
            $handler = new StreamHandler(
                stream: $tmpFile,
                notifySeverities: [Severity::CRITICAL],
                useLocking: true
            );

            $handler->report(new ErrorContext(new Exception('Ignored info'), [], Severity::INFO));
            $this->assertFileDoesNotExist($tmpFile);

            $handler->report(new ErrorContext(new Exception('Recorded critical'), [], Severity::CRITICAL));
            $this->assertFileExists($tmpFile);

            $line = trim((string)file_get_contents($tmpFile));
            $decoded = json_decode($line, true, 512, JSON_THROW_ON_ERROR);
            $this->assertSame('Recorded critical', $decoded['message']);
        } finally {
            @unlink($tmpFile);
            @rmdir($tmpDir);
        }
    }

    public function testSupportsCustomFormatterAndRejectsInvalidStream(): void
    {
        $stream = fopen('php://memory', 'r+b');
        $this->assertIsResource($stream);

        try {
            $handler = new StreamHandler(
                stream: $stream,
                formatter: static fn(ErrorContext $c): string => "[{$c->severity->name}] {$c->message}"
            );
            $handler->report(new ErrorContext(new Exception('Custom stream'), [], Severity::NOTICE));

            rewind($stream);
            $this->assertSame('[NOTICE] Custom stream' . PHP_EOL, stream_get_contents($stream));
        } finally {
            fclose($stream);
        }

        $this->expectException(InvalidArgumentException::class);
        /** @phpstan-ignore argument.type */
        new StreamHandler(123);
    }

    public function testRejectsEmptyStreamString(): void
    {
        $this->expectException(InvalidArgumentException::class);
        new StreamHandler('   ');
    }
}
