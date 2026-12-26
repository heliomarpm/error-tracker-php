<?php

declare(strict_types=1);

namespace HeliomarPM\ErrorTracker\Handlers;

use HeliomarPM\ErrorTracker\ErrorContext;
use HeliomarPM\ErrorTracker\Severity;

final class FilelogHandler extends AbstractHandler
{
  private string $logDirectory;
  private string $templatePath;
  private int $maxFiles;
  private string $extension;

  /** @var array<string, true> */
  private array $prunedKeys = [];

  /** @var (callable(ErrorContext): string)|null */
  private $formatter = null;

  /**
   * @param string $logDirectory O diretório onde serão armazenados os logs.
   * @param string|null $templateOrPath Caminho do arquivo de template ou string customizada.
   * @param array<Severity>|null $notifySeverities Níveis de severidade que gravam log (null grava todas).
   * @param (callable(ErrorContext): string)|null $formatter Callback customizado para formatação.
   * @param int $maxFiles Quantidade máxima de arquivos diários mantidos por severidade (0 = ilimitado).
   * @param string $extension Extensão dos arquivos gerados (padrão: `log`, ex.: `jsonl` para NDJSON).
   */
  public function __construct(
      string $logDirectory,
      ?string $templateOrPath = null,
      ?array $notifySeverities = null,
      ?callable $formatter = null,
      int $maxFiles = 0,
      string $extension = 'log'
  ) {
    parent::__construct($notifySeverities);
    $this->logDirectory = rtrim($logDirectory, '/\\');
    $this->templatePath = $templateOrPath ?? dirname(__DIR__) . '/Templates/filelog.tpl';
    $this->formatter = $formatter;
    $this->maxFiles = max(0, $maxFiles);
    $normalizedExt = ltrim(trim($extension), '.');
    $this->extension = $normalizedExt !== '' ? $normalizedExt : 'log';

    // Garante que o diretório de logs exista
    if (!is_dir($this->logDirectory)) {
      @mkdir($this->logDirectory, 0777, true);
    }
  }

  public function report(ErrorContext $context): void
  {
    if (!$this->shouldReport($context)) {
      return;
    }

    $logEntry = $this->renderEntry($context);

    // Nome do arquivo rotacionado por dia e severidade
    $file = $this->getLogFilename($context);

    // Salva preservando o UTF-8 natural do PHP com bloqueio exclusivo
    @file_put_contents($file, $logEntry . PHP_EOL, FILE_APPEND | LOCK_EX);

    if ($this->maxFiles > 0) {
      $pruneKey = $context->severity->name . '_' . date('Ymd');
      if (!isset($this->prunedKeys[$pruneKey])) {
        $this->pruneOldFiles($context->severity);
        $this->prunedKeys[$pruneKey] = true;
      }
    }
  }

  /**
   * Renderiza a entrada de log (público para permitir pré-visualização no Demo).
   */
  public function renderEntry(ErrorContext $context): string
  {
    if ($this->formatter !== null) {
      return ($this->formatter)($context);
    }

    return $this->renderer()->render($this->templatePath, $context);
  }

  /**
   * Retorna o caminho do arquivo de log rotacionado para a severidade e data.
   */
  public function getLogFilename(ErrorContext $context, ?string $date = null): string
  {
    $dateStr = $date ?? date('Ymd');
    return "{$this->logDirectory}/{$context->severity->name}_{$dateStr}.{$this->extension}";
  }

  /**
   * Remove arquivos diários antigos da severidade informada, mantendo apenas os `$maxFiles` mais recentes.
   */
  private function pruneOldFiles(Severity $severity): void
  {
    $files = @glob("{$this->logDirectory}/{$severity->name}_*.{$this->extension}");
    if ($files === false) {
      return;
    }

    $pattern = '/^' . preg_quote($severity->name, '/') . '_\d{8}\.' . preg_quote($this->extension, '/') . '$/';
    $matchedFiles = array_values(array_filter(
        $files,
        static fn(string $path): bool => preg_match($pattern, basename($path)) === 1
    ));

    if (count($matchedFiles) <= $this->maxFiles) {
      return;
    }

    sort($matchedFiles, SORT_STRING);

    $filesToDelete = array_slice($matchedFiles, 0, count($matchedFiles) - $this->maxFiles);
    foreach ($filesToDelete as $oldFile) {
      @unlink($oldFile);
    }
  }
}
