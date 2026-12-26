<?php

declare(strict_types=1);

namespace HeliomarPM\ErrorTracker\Handlers;

use HeliomarPM\ErrorTracker\ErrorContext;
use HeliomarPM\ErrorTracker\Formatters\JsonFormatter;
use HeliomarPM\ErrorTracker\Severity;
use InvalidArgumentException;

/**
 * Grava incidentes em qualquer stream PHP (`php://stderr`, `php://stdout`, resource) ou arquivo único (ex: `.jsonl`).
 */
final class StreamHandler extends AbstractHandler
{
    /** @var string|resource */
    private mixed $stream;

    /** @var callable(ErrorContext): string */
    private $formatter;

    private bool $useLocking;

    /**
     * @param string|resource $stream URI de stream (ex: php://stderr, php://stdout), caminho de arquivo ou resource aberto.
     * @param array<Severity>|null $notifySeverities Níveis aceitos (null aceita todos).
     * @param (callable(ErrorContext): string)|null $formatter Formatador customizado (padrão: JsonFormatter).
     * @param bool $useLocking Se true, aplica LOCK_EX ao gravar em arquivos locais (ignorado em streams php://).
     */
    public function __construct(
        mixed $stream = 'php://stderr',
        ?array $notifySeverities = null,
        ?callable $formatter = null,
        bool $useLocking = false
    ) {
        parent::__construct($notifySeverities);

        if (!is_string($stream) && !is_resource($stream)) {
            throw new InvalidArgumentException('StreamHandler expects a stream URI/path string or an open resource.');
        }

        if (is_string($stream) && trim($stream) === '') {
            throw new InvalidArgumentException('StreamHandler stream path/URI cannot be empty.');
        }

        $this->stream = $stream;
        $this->formatter = $formatter ?? new JsonFormatter();
        $this->useLocking = $useLocking;
    }

    public function renderEntry(ErrorContext $context): string
    {
        return ($this->formatter)($context);
    }

    public function report(ErrorContext $context): void
    {
        if (!$this->shouldReport($context)) {
            return;
        }

        $entry = $this->renderEntry($context) . PHP_EOL;

        $stream = $this->stream;
        if (is_resource($stream)) {
            @fwrite($stream, $entry);
            return;
        }

        if (!is_string($stream)) {
            return;
        }

        $isPhpStream = str_starts_with($stream, 'php://');
        if (!$isPhpStream) {
            $dir = dirname($stream);
            if (!is_dir($dir)) {
                @mkdir($dir, 0777, true);
            }
        }

        $handle = @fopen($stream, 'ab');
        if ($handle === false) {
            return;
        }

        $locked = false;
        if ($this->useLocking && !$isPhpStream) {
            $locked = @flock($handle, LOCK_EX);
        }

        @fwrite($handle, $entry);

        if ($locked) {
            @flock($handle, LOCK_UN);
        }

        @fclose($handle);
    }
}
