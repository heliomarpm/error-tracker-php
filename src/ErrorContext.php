<?php

declare(strict_types=1);

namespace HeliomarPM\ErrorTracker;

use HeliomarPM\ErrorTracker\Formatters\StackTraceFormatter;
use Stringable;
use Throwable;

final class ErrorContext
{
    public readonly Severity $severity;
    public readonly string $message;
    public readonly int|string $code;
    public readonly string $file;
    public readonly string $relativeFile;
    public readonly int $line;
    public readonly string $trace;
    public readonly string $rawTrace;
    public readonly string $compactTrace;
    public readonly string $detailedTrace;
    /** @var array<string|int, mixed> */
    public readonly array $requestData;
    public readonly string $hash;

    public readonly bool $isException;
    public readonly string $exceptionClass;
    public readonly ?string $previousClass;
    public readonly ?string $previousMessage;
    public readonly string $requestMethod;
    public readonly string $requestUri;
    public readonly string $serverName;
    public readonly string $appName;
    public readonly string $environment;
    public readonly string $phpVersion;
    public readonly string $memoryUsage;
    public readonly ?string $userName;
    public readonly string $clientIp;
    public readonly ?string $referer;
    public readonly ?string $sqlQuery;
    public readonly ?string $sqlParams;
    /** @var list<array{timestamp: string, level: string, category: string, message: string, data: array<string|int, mixed>}> */
    public readonly array $breadcrumbs;

    /**
     * @param array<string|int, mixed> $sanitizedRequest
     * @param list<array{timestamp: string, level: string, category: string, message: string, data: array<string|int, mixed>}> $breadcrumbs
     */
    public function __construct(
        Throwable $e,
        array $sanitizedRequest,
        Severity $severity = Severity::CRITICAL,
        ?string $userName = null,
        bool $includeCallInTrace = true,
        bool $isException = true,
        ?string $appName = null,
        ?string $environment = null,
        ?string $serverName = null,
        ?DataSanitizer $sanitizer = null,
        array $breadcrumbs = []
    ) {
        $this->isException = $isException;
        $this->severity = $severity;
        $this->message = self::sanitizeText($e->getMessage(), $sanitizer);
        $this->code = $e->getCode();
        $this->file = $e->getFile();
        $this->relativeFile = StackTraceFormatter::normalizePath($this->file);
        $this->line = $e->getLine();

        [$this->rawTrace, $this->compactTrace, $this->detailedTrace, $this->trace] = self::buildTraces(
            $e,
            $isException,
            $includeCallInTrace,
            $sanitizer
        );

        $this->requestData = $sanitizedRequest;
        $this->exceptionClass = $isException ? get_class($e) : strtoupper($severity->name);
        [$this->previousClass, $this->previousMessage] = self::extractPrevious($e, $isException, $sanitizer);

        $server = self::resolveServerData($sanitizedRequest);
        $this->requestMethod = self::resolveRequestMethod($server);
        $this->requestUri = self::resolveRequestUri($server, $sanitizer);
        $this->serverName = self::resolveServerName($serverName, $server);
        $this->appName = ($appName !== null && $appName !== '') ? $appName : 'ErrorTracker';
        $this->environment = self::resolveEnvironment($environment);
        $this->phpVersion = PHP_VERSION;
        $this->clientIp = self::resolveClientIp($server);
        $this->referer = self::resolveReferer($server, $sanitizer);

        [$this->sqlQuery, $this->sqlParams] = self::extractSqlMetadata($sanitizedRequest);
        $this->memoryUsage = self::formatMemoryUsage(memory_get_peak_usage(true));
        $this->userName = self::resolveUserName($userName, $sanitizedRequest);
        $this->breadcrumbs = $breadcrumbs;

        // O segredo da deduplicação: Um hash único para este erro exato
        $this->hash = md5($this->file . $this->line . $this->message);
    }

    private static function sanitizeText(string $text, ?DataSanitizer $sanitizer): string
    {
        return $sanitizer !== null ? $sanitizer->sanitizeText($text) : $text;
    }

    /**
     * @return array{string, string, string, string}
     */
    private static function buildTraces(
        Throwable $e,
        bool $isException,
        bool $includeCallInTrace,
        ?DataSanitizer $sanitizer
    ): array {
        if (!$isException) {
            return ['', '', '', ''];
        }

        $rawTrace = self::sanitizeText($e->getTraceAsString(), $sanitizer);
        $compactTrace = StackTraceFormatter::format($e, includeCall: false);
        $detailedTrace = StackTraceFormatter::format($e, includeCall: true);
        $trace = $includeCallInTrace ? $detailedTrace : $compactTrace;

        return [$rawTrace, $compactTrace, $detailedTrace, $trace];
    }

    /**
     * @return array{?string, ?string}
     */
    private static function extractPrevious(Throwable $e, bool $isException, ?DataSanitizer $sanitizer): array
    {
        if (!$isException) {
            return [null, null];
        }

        $prev = $e->getPrevious();
        if ($prev === null) {
            return [null, null];
        }

        return [get_class($prev), self::sanitizeText($prev->getMessage(), $sanitizer)];
    }

    /**
     * @param array<string|int, mixed> $sanitizedRequest
     * @return array<string|int, mixed>
     */
    private static function resolveServerData(array $sanitizedRequest): array
    {
        return is_array($sanitizedRequest['server'] ?? null) ? $sanitizedRequest['server'] : $_SERVER;
    }

    /**
     * @param array<string|int, mixed> $server
     */
    private static function resolveRequestMethod(array $server): string
    {
        if (isset($server['REQUEST_METHOD']) && is_string($server['REQUEST_METHOD'])) {
            return $server['REQUEST_METHOD'];
        }

        return PHP_SAPI === 'cli' ? 'CLI' : 'GET';
    }

    /**
     * @param array<string|int, mixed> $server
     */
    private static function resolveRequestUri(array $server, ?DataSanitizer $sanitizer): string
    {
        if (isset($server['REQUEST_URI']) && is_string($server['REQUEST_URI'])) {
            return self::sanitizeText($server['REQUEST_URI'], $sanitizer);
        }

        if (PHP_SAPI === 'cli') {
            $argv = $GLOBALS['argv'] ?? null;
            $cliUri = is_array($argv) && isset($argv[0]) && is_string($argv[0]) ? $argv[0] : 'cli';

            return self::sanitizeText($cliUri, $sanitizer);
        }

        return '/';
    }

    /**
     * @param array<string|int, mixed> $server
     */
    private static function resolveServerName(?string $serverName, array $server): string
    {
        if ($serverName !== null && $serverName !== '') {
            return $serverName;
        }

        if (isset($server['SERVER_NAME']) && is_string($server['SERVER_NAME']) && $server['SERVER_NAME'] !== '') {
            return $server['SERVER_NAME'];
        }

        return gethostname() ?: 'localhost';
    }

    private static function resolveEnvironment(?string $environment): string
    {
        if ($environment !== null && $environment !== '') {
            return $environment;
        }

        $env = getenv('APP_ENV') ?: (getenv('ENVIRONMENT') ?: 'production');

        return is_string($env) ? $env : 'production';
    }

    /**
     * @param array<string|int, mixed> $server
     */
    private static function resolveClientIp(array $server): string
    {
        return isset($server['REMOTE_ADDR']) && is_string($server['REMOTE_ADDR']) ? $server['REMOTE_ADDR'] : '127.0.0.1';
    }

    /**
     * @param array<string|int, mixed> $server
     */
    private static function resolveReferer(array $server, ?DataSanitizer $sanitizer): ?string
    {
        if (!isset($server['HTTP_REFERER']) || !is_string($server['HTTP_REFERER'])) {
            return null;
        }

        return self::sanitizeText($server['HTTP_REFERER'], $sanitizer);
    }

    /**
     * @param array<string|int, mixed> $sanitizedRequest
     * @return array{?string, ?string}
     */
    private static function extractSqlMetadata(array $sanitizedRequest): array
    {
        if (!isset($sanitizedRequest['context']) || !is_array($sanitizedRequest['context'])) {
            return [null, null];
        }

        $ctx = $sanitizedRequest['context'];
        $sql = $ctx['sql'] ?? null;
        $rawParams = $ctx['sql_params'] ?? null;

        $sqlParams = null;
        if ($rawParams !== null) {
            $sqlParams = is_string($rawParams)
                ? $rawParams
                : (json_encode($rawParams, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?: null);
        }

        $sqlQuery = is_string($sql) && trim($sql) !== '' ? trim($sql) : null;

        return [$sqlQuery, $sqlParams];
    }

    private static function formatMemoryUsage(int $bytes): string
    {
        if ($bytes >= 1048576) {
            return sprintf('%.2f MB', $bytes / 1048576);
        }

        if ($bytes >= 1024) {
            return sprintf('%.2f KB', $bytes / 1024);
        }

        return $bytes . ' B';
    }

    /**
     * @param array<string|int, mixed> $sanitizedRequest
     */
    private static function resolveUserName(?string $userName, array $sanitizedRequest): ?string
    {
        if ($userName !== null && trim($userName) !== '') {
            return trim($userName);
        }

        if (!isset($sanitizedRequest['context']) || !is_array($sanitizedRequest['context'])) {
            return null;
        }

        $ctx = $sanitizedRequest['context'];
        $ctxUser = $ctx['user']
            ?? $ctx['userName']
            ?? $ctx['user_name']
            ?? $ctx['username']
            ?? null;

        if (is_string($ctxUser) || is_numeric($ctxUser) || $ctxUser instanceof Stringable) {
            $trimmed = trim((string)$ctxUser);

            return $trimmed !== '' ? $trimmed : null;
        }

        return null;
    }
}
