<?php

declare(strict_types=1);

namespace HeliomarPM\ErrorTracker\Tests\Unit;

use Exception;
use HeliomarPM\ErrorTracker\ErrorContext;
use HeliomarPM\ErrorTracker\Formatters\JsonFormatter;
use HeliomarPM\ErrorTracker\Handlers\FilelogHandler;
use HeliomarPM\ErrorTracker\Severity;
use PHPUnit\Framework\TestCase;

class FilelogHandlerTest extends TestCase
{
    private string $tempLogDir;

    protected function setUp(): void
    {
        $this->tempLogDir = sys_get_temp_dir() . '/error_tracker_test_logs_' . uniqid();
        if (!is_dir($this->tempLogDir)) {
            mkdir($this->tempLogDir, 0777, true);
        }
    }

    protected function tearDown(): void
    {
        if (is_dir($this->tempLogDir)) {
            $files = glob($this->tempLogDir . '/*');
            if ($files !== false) {
                foreach ($files as $file) {
                    if (is_file($file)) {
                        @unlink($file);
                    }
                }
            }
            @rmdir($this->tempLogDir);
        }
    }

    public function testLogsAllSeveritiesByDefault(): void
    {
        $handler = new FilelogHandler($this->tempLogDir);
        $context = new ErrorContext(new Exception('Info test'), [], Severity::INFO);

        $handler->report($context);

        $expectedFile = $handler->getLogFilename($context);
        $this->assertFileExists($expectedFile);

        $content = file_get_contents($expectedFile);
        $this->assertIsString($content);
        $this->assertStringContainsString('Info test', $content);
        $this->assertStringContainsString('[INFO]', $content);
    }

    public function testFiltersByNotifySeverities(): void
    {
        $handler = new FilelogHandler(
            logDirectory: $this->tempLogDir,
            notifySeverities: [Severity::CRITICAL, Severity::WARNING]
        );

        // 1. INFO não deve gravar arquivo
        $infoContext = new ErrorContext(new Exception('Info notice'), [], Severity::INFO);
        $handler->report($infoContext);
        $this->assertFileDoesNotExist($handler->getLogFilename($infoContext));

        // 2. CRITICAL deve gravar arquivo
        $critContext = new ErrorContext(new Exception('Critical crash'), [], Severity::CRITICAL);
        $handler->report($critContext);
        $this->assertFileExists($handler->getLogFilename($critContext));

        $content = file_get_contents($handler->getLogFilename($critContext));
        $this->assertIsString($content);
        $this->assertStringContainsString('Critical crash', $content);
    }

    public function testCustomFormatter(): void
    {
        $handler = new FilelogHandler(
            logDirectory: $this->tempLogDir,
            formatter: fn(ErrorContext $ctx) => "JSON: {$ctx->message}"
        );

        $context = new ErrorContext(new Exception('Custom formatted'), [], Severity::WARNING);
        $entry = $handler->renderEntry($context);

        $this->assertSame('JSON: Custom formatted', $entry);
    }

    public function testRendersContextUserNameInRenderEntry(): void
    {
        $handler = new FilelogHandler(
            logDirectory: $this->tempLogDir
        );

        $context = new ErrorContext(new Exception('Erro com user'), [], Severity::CRITICAL, userName: 'operador_log');
        $entry = $handler->renderEntry($context);

        $this->assertStringContainsString('Usuário:     operador_log', $entry);
    }

    public function testRendersAnonymousWhenContextHasNoUserInRenderEntry(): void
    {
        $handler = new FilelogHandler(
            logDirectory: $this->tempLogDir
        );

        $context = new ErrorContext(new Exception('Erro sem user'), [], Severity::CRITICAL);
        $entry = $handler->renderEntry($context);

        $this->assertStringContainsString('Usuário:     Anônimo / Não autenticado', $entry);
    }

    public function testHandlesUncreatableDirectoryWithoutEmittingWarning(): void
    {
        $invalidDir = PHP_OS_FAMILY === 'Windows'
            ? 'Z:/non_existent_drive_' . uniqid() . '/logs'
            : '/proc/sys/fs/binfmt_misc/invalid_' . uniqid() . '/logs';

        $handler = new FilelogHandler($invalidDir);
        $context = new ErrorContext(new Exception('Silent error on unwritable fs'), [], Severity::CRITICAL);

        $handler->report($context);

        $this->assertNotEmpty($handler->getLogFilename($context));
    }

    public function testPrunesOldFilesBeyondMaxFilesLimit(): void
    {
        $dates = ['20260101', '20260102', '20260103', '20260104', '20260105'];
        foreach ($dates as $date) {
            file_put_contents("{$this->tempLogDir}/CRITICAL_{$date}.log", "old log {$date}\n");
        }

        $handler = new FilelogHandler(
            logDirectory: $this->tempLogDir,
            maxFiles: 3
        );
        $context = new ErrorContext(new Exception('Current failure'), [], Severity::CRITICAL);

        $handler->report($context);

        $this->assertFileDoesNotExist("{$this->tempLogDir}/CRITICAL_20260101.log");
        $this->assertFileDoesNotExist("{$this->tempLogDir}/CRITICAL_20260102.log");
        $this->assertFileDoesNotExist("{$this->tempLogDir}/CRITICAL_20260103.log");
        $this->assertFileExists("{$this->tempLogDir}/CRITICAL_20260104.log");
        $this->assertFileExists("{$this->tempLogDir}/CRITICAL_20260105.log");
        $this->assertFileExists($handler->getLogFilename($context));
    }

    public function testMaxFilesZeroKeepsAllHistoricalFiles(): void
    {
        $dates = ['20260101', '20260102', '20260103', '20260104', '20260105'];
        foreach ($dates as $date) {
            file_put_contents("{$this->tempLogDir}/CRITICAL_{$date}.log", "old log {$date}\n");
        }

        $handler = new FilelogHandler(
            logDirectory: $this->tempLogDir,
            maxFiles: 0
        );
        $context = new ErrorContext(new Exception('Current failure'), [], Severity::CRITICAL);

        $handler->report($context);

        foreach ($dates as $date) {
            $this->assertFileExists("{$this->tempLogDir}/CRITICAL_{$date}.log");
        }
        $this->assertFileExists($handler->getLogFilename($context));
    }

    public function testPruningOnlyAffectsMatchingSeverityAndDatePattern(): void
    {
        file_put_contents("{$this->tempLogDir}/CRITICAL_20260101.log", "old critical 1\n");
        file_put_contents("{$this->tempLogDir}/CRITICAL_20260102.log", "old critical 2\n");
        file_put_contents("{$this->tempLogDir}/CRITICAL_custom.log", "custom file\n");
        file_put_contents("{$this->tempLogDir}/WARNING_20260101.log", "warning file\n");

        $handler = new FilelogHandler(
            logDirectory: $this->tempLogDir,
            maxFiles: 2
        );
        $context = new ErrorContext(new Exception('Critical today'), [], Severity::CRITICAL);

        $handler->report($context);

        $this->assertFileDoesNotExist("{$this->tempLogDir}/CRITICAL_20260101.log");
        $this->assertFileExists("{$this->tempLogDir}/CRITICAL_20260102.log");
        $this->assertFileExists($handler->getLogFilename($context));
        $this->assertFileExists("{$this->tempLogDir}/CRITICAL_custom.log");
        $this->assertFileExists("{$this->tempLogDir}/WARNING_20260101.log");
    }

    public function testSupportsCustomExtensionWithJsonFormatterAndPruning(): void
    {
        file_put_contents("{$this->tempLogDir}/CRITICAL_20260101.jsonl", "{}\n");
        file_put_contents("{$this->tempLogDir}/CRITICAL_20260102.jsonl", "{}\n");

        $handler = new FilelogHandler(
            logDirectory: $this->tempLogDir,
            formatter: new JsonFormatter(includeTrace: false),
            maxFiles: 2,
            extension: '.jsonl'
        );
        $context = new ErrorContext(new Exception('NDJSON log'), [], Severity::CRITICAL);

        $handler->report($context);

        $todayFile = $handler->getLogFilename($context);
        $this->assertStringEndsWith('.jsonl', $todayFile);
        $this->assertFileExists($todayFile);
        $this->assertFileDoesNotExist("{$this->tempLogDir}/CRITICAL_20260101.jsonl");
        $this->assertFileExists("{$this->tempLogDir}/CRITICAL_20260102.jsonl");

        $decoded = json_decode(trim((string)file_get_contents($todayFile)), true, 512, JSON_THROW_ON_ERROR);
        $this->assertSame('NDJSON log', $decoded['message']);
        $this->assertArrayNotHasKey('trace', $decoded);
    }
}
