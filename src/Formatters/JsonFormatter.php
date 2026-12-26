<?php

declare(strict_types=1);

namespace HeliomarPM\ErrorTracker\Formatters;

use HeliomarPM\ErrorTracker\ErrorContext;

/**
 * Serializa um ErrorContext em JSON de linha única (NDJSON / JSON Lines) para containers e agregadores de log.
 */
final class JsonFormatter
{
    public function __construct(
        private readonly bool $includeTrace = true,
        private readonly bool $includePayload = true,
        private readonly bool $includeBreadcrumbs = true,
        private readonly bool $prettyPrint = false,
    ) {}

    public function __invoke(ErrorContext $context): string
    {
        return $this->format($context);
    }

    public function format(ErrorContext $context): string
    {
        $record = [
            'timestamp' => date(DATE_ATOM),
            'severity' => $context->severity->name,
            'severity_value' => $context->severity->value,
            'app_name' => $context->appName,
            'environment' => $context->environment,
            'server_name' => $context->serverName,
            'is_exception' => $context->isException,
            'exception_class' => $context->exceptionClass,
            'message' => $context->message,
            'code' => $context->code,
            'file' => $context->relativeFile,
            'line' => $context->line,
            'hash' => $context->hash,
            'user' => $context->userName,
            'php_version' => $context->phpVersion,
            'memory_usage' => $context->memoryUsage,
            'request' => [
                'method' => $context->requestMethod,
                'uri' => $context->requestUri,
                'client_ip' => $context->clientIp,
                'referer' => $context->referer,
            ],
        ];

        if ($context->previousClass !== null || $context->previousMessage !== null) {
            $record['previous'] = [
                'class' => $context->previousClass,
                'message' => $context->previousMessage,
            ];
        }

        if ($context->sqlQuery !== null) {
            $record['sql'] = [
                'query' => $context->sqlQuery,
                'params' => $context->sqlParams,
            ];
        }

        if ($this->includeTrace && $context->isException && $context->trace !== '') {
            $record['trace'] = $context->trace;
        }

        if ($this->includeBreadcrumbs && $context->breadcrumbs !== []) {
            $record['breadcrumbs'] = $context->breadcrumbs;
        }

        if ($this->includePayload && $context->requestData !== []) {
            $record['payload'] = $context->requestData;
        }

        $flags = JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE;
        if ($this->prettyPrint) {
            $flags |= JSON_PRETTY_PRINT;
        }

        $encoded = json_encode($record, $flags);

        return $encoded !== false ? $encoded : '{}';
    }
}
