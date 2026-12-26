<?php

declare(strict_types=1);

namespace HeliomarPM\ErrorTracker\Handlers;

use HeliomarPM\ErrorTracker\ErrorContext;
use HeliomarPM\ErrorTracker\Severity;
use Psr\Log\LoggerInterface;
use Psr\Log\LogLevel;

/**
 * Encaminha incidentes capturados pelo ErrorTracker para qualquer logger PSR-3 existente (ex.: Monolog no Laravel/Symfony).
 */
final class PsrLoggerHandler extends AbstractHandler
{
    /**
     * @param LoggerInterface $logger Logger PSR-3 de destino.
     * @param array<Severity>|null $notifySeverities Níveis aceitos (null aceita todos).
     * @param bool $includePayload Se true, anexa o payload sanitizado no contexto do log PSR-3.
     * @param bool $includeBreadcrumbs Se true, anexa os breadcrumbs no contexto do log PSR-3.
     */
    public function __construct(
        private readonly LoggerInterface $logger,
        ?array $notifySeverities = null,
        private readonly bool $includePayload = true,
        private readonly bool $includeBreadcrumbs = true
    ) {
        parent::__construct($notifySeverities);
    }

    public function report(ErrorContext $context): void
    {
        if (!$this->shouldReport($context)) {
            return;
        }

        $level = match ($context->severity) {
            Severity::CRITICAL => LogLevel::CRITICAL,
            Severity::WARNING => LogLevel::WARNING,
            Severity::NOTICE, Severity::DEPRECATED => LogLevel::NOTICE,
            Severity::INFO => LogLevel::INFO,
        };

        $logContext = [
            'app_name' => $context->appName,
            'environment' => $context->environment,
            'server_name' => $context->serverName,
            'exception_class' => $context->exceptionClass,
            'file' => $context->relativeFile,
            'line' => $context->line,
            'hash' => $context->hash,
            'user' => $context->userName,
            'request_method' => $context->requestMethod,
            'request_uri' => $context->requestUri,
            'client_ip' => $context->clientIp,
        ];

        if ($context->isException && $context->trace !== '') {
            $logContext['trace'] = $context->trace;
        }

        if ($context->previousClass !== null || $context->previousMessage !== null) {
            $logContext['previous'] = [
                'class' => $context->previousClass,
                'message' => $context->previousMessage,
            ];
        }

        if ($this->includeBreadcrumbs && $context->breadcrumbs !== []) {
            $logContext['breadcrumbs'] = $context->breadcrumbs;
        }

        if ($this->includePayload && $context->requestData !== []) {
            $logContext['payload'] = $context->requestData;
        }

        $this->logger->log($level, $context->message, $logContext);
    }
}
