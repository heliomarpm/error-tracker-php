<?php

declare(strict_types=1);

namespace HeliomarPM\ErrorTracker;

use ErrorException;
use HeliomarPM\ErrorTracker\Contracts\HandlerInterface;
use Psr\Log\LoggerInterface;
use Psr\Log\LoggerTrait;
use Psr\Log\LogLevel;
use Psr\SimpleCache\CacheInterface;
use Stringable;
use Throwable;

final class ErrorTracker implements LoggerInterface
{
  use LoggerTrait;

  /**
   * Chaves essenciais de requisição preservadas em $_SERVER.
   */
  private const ALLOWED_SERVER_KEYS = [
      'REQUEST_METHOD',
      'REQUEST_URI',
      'QUERY_STRING',
      'SERVER_NAME',
      'SERVER_ADDR',
      'SERVER_PORT',
      'SERVER_PROTOCOL',
      'SERVER_SOFTWARE',
      'REMOTE_ADDR',
      'REMOTE_PORT',
      'SCRIPT_NAME',
      'SCRIPT_FILENAME',
      'PHP_SELF',
      'DOCUMENT_ROOT',
      'HTTPS',
      'CONTENT_TYPE',
      'CONTENT_LENGTH',
      'argv',
      'argc',
  ];

  /** @var HandlerInterface[] */
  private array $handlers = [];
  private DataSanitizer $sanitizer;
  private ?CacheInterface $cache;
  private int $cacheTtl;

  /** @var callable|null */
  private $onCriticalCallback = null;

  private string $appName = 'ErrorTracker';
  private string $environment = 'production';
  private ?string $serverName = null;
  private ?string $userName = null;

  /** @var (callable(): (string|Stringable|null))|null */
  private $userResolver = null;

  /** @var array<string, mixed> */
  private array $extraContext = [];

  /** @var list<string> */
  private array $ignoredCallers = [];

  /** @var list<callable(array<string, mixed>): array<string, mixed>> */
  private array $processors = [];

  /** @var list<array{timestamp: string, level: string, category: string, message: string, data: array<string|int, mixed>}> */
  private array $breadcrumbs = [];

  private int $maxBreadcrumbs = 50;
  private bool $bufferLowSeverity = false;

  /**
   * Inicializa o rastreador.
   *
   * @param CacheInterface|null $cache Instância de cache (PSR-16) para evitar flood de alertas.
   * @param int $cacheTtlSeconds Tempo em segundos que um erro idêntico será silenciado (padrão 1 hora).
   * @param string|null $userName Nome ou identificador estático do usuário padrão.
   * @param (callable(): (string|Stringable|null))|null $userResolver Callback dinâmico invocado em runtime para resolver o usuário logado.
   * @param string $appName Nome da aplicação.
   * @param string $environment Ambiente de execução (ex: production, staging, development, local).
   * @param string|null $serverName Nome do host ou servidor.
   * @param array<string, mixed> $extraContext Metadados adicionais compartilhados com todos os handlers.
   * @param array<string> $maskedKeys Chaves adicionais personalizadas para blackout no sanitizador.
   * @param bool $sanitize Habilita ou desabilita o mascaramento de dados sensíveis e de conexão (padrão true).
   * @param int $maxBreadcrumbs Limite máximo de breadcrumbs retidos em memória (padrão 50; 0 desativa).
   * @param bool $bufferLowSeverity Quando true, atua como buffer condicional (FingersCrossed) para logs INFO/NOTICE/DEPRECATED.
   * @return self Nova instância configurada do rastreador.
   *
   * ```php
   * $tracker = new ErrorTracker(appName: 'Meu App', environment: 'production');
   * ```
   */
  public function __construct(
      ?CacheInterface $cache = null,
      int $cacheTtlSeconds = 3600,
      ?string $userName = null,
      ?callable $userResolver = null,
      string $appName = 'ErrorTracker',
      string $environment = 'production',
      ?string $serverName = null,
      array $extraContext = [],
      array $maskedKeys = [],
      bool $sanitize = true,
      int $maxBreadcrumbs = 50,
      bool $bufferLowSeverity = false
  ) {
    $this->sanitizer = new DataSanitizer($maskedKeys, enabled: $sanitize);
    $this->cache = $cache;
    $this->cacheTtl = $cacheTtlSeconds;
    $this->userName = $userName;
    $this->userResolver = $userResolver;
    $this->appName = $appName;
    $this->environment = $environment;
    $this->serverName = $serverName;
    $this->extraContext = $extraContext;
    $this->maxBreadcrumbs = max(0, $maxBreadcrumbs);
    $this->bufferLowSeverity = $bufferLowSeverity;
  }

  /**
   * Factory method para inicialização fluente e de fácil implementação.
   *
   * @param CacheInterface|null $cache Instância de cache (PSR-16) para evitar flood de alertas.
   * @param int $cacheTtlSeconds Tempo em segundos que um erro idêntico será silenciado (padrão 1 hora).
   * @param string|null $userName Nome ou identificador estático do usuário padrão.
   * @param (callable(): (string|Stringable|null))|null $userResolver Callback dinâmico invocado em runtime para resolver o usuário logado.
   * @param string $appName Nome da aplicação.
   * @param string $environment Ambiente de execução (ex: production, staging, development, local).
   * @param string|null $serverName Nome do host ou servidor.
   * @param array<string, mixed> $extraContext Metadados adicionais compartilhados com todos os handlers.
   * @param array<string> $maskedKeys Chaves adicionais personalizadas para blackout no sanitizador.
   * @param bool $sanitize Habilita ou desabilita o mascaramento de dados sensíveis e de conexão (padrão true).
   * @param int $maxBreadcrumbs Limite máximo de breadcrumbs retidos em memória (padrão 50; 0 desativa).
   * @param bool $bufferLowSeverity Quando true, atua como buffer condicional (FingersCrossed) para logs INFO/NOTICE/DEPRECATED.
   * @return self Nova instância configurada do rastreador.
   *
   * ```php
   * $tracker = ErrorTracker::create(appName: 'Meu App');
   * ```
   */
  public static function create(
      ?CacheInterface $cache = null,
      int $cacheTtlSeconds = 3600,
      ?string $userName = null,
      ?callable $userResolver = null,
      string $appName = 'ErrorTracker',
      string $environment = 'production',
      ?string $serverName = null,
      array $extraContext = [],
      array $maskedKeys = [],
      bool $sanitize = true,
      int $maxBreadcrumbs = 50,
      bool $bufferLowSeverity = false
  ): self {
    return new self(
        cache: $cache,
        cacheTtlSeconds: $cacheTtlSeconds,
        userName: $userName,
        userResolver: $userResolver,
        appName: $appName,
        environment: $environment,
        serverName: $serverName,
        extraContext: $extraContext,
        maskedKeys: $maskedKeys,
        sanitize: $sanitize,
        maxBreadcrumbs: $maxBreadcrumbs,
        bufferLowSeverity: $bufferLowSeverity
    );
  }

  /**
   * Restaura os tratadores nativos de erro e exceção do PHP.
   *
   * @return void
   *
   * ```php
   * ErrorTracker::unregister();
   * ```
   */
  public static function unregister(): void
  {
    restore_error_handler();
    restore_exception_handler();
  }

  /**
   * Define ou atualiza os parâmetros globais da aplicação compartilhados com todos os handlers via Named Arguments.
   *
   * ```php
   * $tracker->parameters(
   *     appName: 'ERP Sistema',
   *     environment: 'production',
   *     userResolver: fn() => $_SESSION['usuario']['nome'] ?? null
   * );
   * ```
   *
   * @param string|null $appName Nome da aplicação.
   * @param string|null $environment Ambiente de execução (production, staging, dev, etc.).
   * @param string|null $serverName Nome do host/servidor.
   * @param string|null $userName Nome ou identificador estático do usuário padrão.
   * @param (callable(): (string|Stringable|null))|null $userResolver Callback dinâmico para resolver o usuário ativo.
   * @param array<string, mixed> $extraContext Metadados extras compartilhados.
   * @param array<string> $maskedKeys Chaves adicionais personalizadas para blackout.
   * @param bool|null $sanitize Habilita ou desabilita o mascaramento de dados sensíveis e de conexão.
   * @param int|null $maxBreadcrumbs Limite máximo de breadcrumbs retidos em memória (0 desativa).
   * @param bool|null $bufferLowSeverity Quando true, ativa o buffer condicional (FingersCrossed) para logs de baixa severidade.
   * @return self
   */
  public function parameters(
      ?string $appName = null,
      ?string $environment = null,
      ?string $serverName = null,
      ?string $userName = null,
      ?callable $userResolver = null,
      array $extraContext = [],
      array $maskedKeys = [],
      ?bool $sanitize = null,
      ?int $maxBreadcrumbs = null,
      ?bool $bufferLowSeverity = null
  ): self {
    if ($appName !== null) {
      $this->appName = $appName;
    }
    if ($environment !== null) {
      $this->environment = $environment;
    }
    if ($serverName !== null) {
      $this->serverName = $serverName;
    }
    if ($userName !== null) {
      $this->userName = $userName;
    }
    if ($userResolver !== null) {
      $this->userResolver = $userResolver;
    }
    if (!empty($extraContext)) {
      $this->extraContext = array_merge($this->extraContext, $extraContext);
    }
    if (!empty($maskedKeys)) {
      $this->sanitizer->addMaskedKeys($maskedKeys);
    }
    if ($sanitize !== null) {
      $this->sanitizer->setEnabled($sanitize);
    }
    if ($maxBreadcrumbs !== null) {
      $this->maxBreadcrumbs = max(0, $maxBreadcrumbs);
    }
    if ($bufferLowSeverity !== null) {
      $this->bufferLowSeverity = $bufferLowSeverity;
    }

    return $this;
  }

  /**
   * Retorna os parâmetros globais configurados.
   *
   * @return array<string, mixed>
   *
   * ```php
   * $parameters = $tracker->getParameters();
   * ```
   */
  public function getParameters(): array
  {
    return [
        'appName' => $this->appName,
        'environment' => $this->environment,
        'serverName' => $this->serverName,
        'userName' => $this->userName,
        'extraContext' => $this->extraContext,
        'maskedKeys' => $this->sanitizer->getMaskedKeys(),
        'sanitize' => $this->sanitizer->isEnabled(),
        'maxBreadcrumbs' => $this->maxBreadcrumbs,
        'bufferLowSeverity' => $this->bufferLowSeverity,
    ];
  }

  /**
   * Adiciona chaves adicionais para sofrerem blackout total no sanitizador.
   *
   * @param array<string> $keys
   * @return self
   *
   * ```php
   * $tracker->addMaskedKeys(['cpf', 'cartao']);
   * ```
   */
  public function addMaskedKeys(array $keys): self
  {
    $this->sanitizer->addMaskedKeys($keys);
    return $this;
  }

  /**
   * Retorna a instância do sanitizador de dados.
   *
   * @return DataSanitizer
   *
   * ```php
   * $sanitizer = $tracker->getSanitizer();
   * ```
   */
  public function getSanitizer(): DataSanitizer
  {
    return $this->sanitizer;
  }

  /**
   * Adiciona caminhos de arquivos, classes ou padrões para ignorar no backtrace ao determinar a origem da mensagem manual.
   *
   * @param string $classOrPath Caminho, classe ou padrão a ignorar.
   * @return self
   *
   * ```php
   * $tracker->addIgnoredCaller('Vendor\\Package\\Internal');
   * ```
   */
  public function addIgnoredCaller(string $classOrPath): self
  {
    $normalized = str_replace('\\', '/', $classOrPath);
    if (!in_array($normalized, $this->ignoredCallers, true)) {
      $this->ignoredCallers[] = $normalized;
    }

    return $this;
  }

  /**
   * Retorna os callers configurados para serem ignorados na detecção da origem.
   *
   * @return list<string>
   *
   * ```php
   * $callers = $tracker->getIgnoredCallers();
   * ```
   */
  public function getIgnoredCallers(): array
  {
    return $this->ignoredCallers;
  }

  /**
   * Registra um processor para enriquecer dinamicamente o contexto antes da sanitização e do envio aos handlers.
   *
   * @param (callable(array<string, mixed>): array<string, mixed>) $processor Callback que recebe e retorna o array de contexto.
   * @return self
   *
   * ```php
   * $tracker->addProcessor(fn(array $context): array => [...$context, 'request_id' => 'req-123']);
   * ```
   */
  public function addProcessor(callable $processor): self
  {
    $this->processors[] = $processor;

    return $this;
  }

  /**
   * Retorna os processors registrados no rastreador.
   *
   * @return list<callable(array<string, mixed>): array<string, mixed>>
   *
   * ```php
   * $processors = $tracker->getProcessors();
   * ```
   */
  public function getProcessors(): array
  {
    return $this->processors;
  }

  /**
   * Registra um breadcrumb (evento intermediário) em memória para ser anexado em falhas WARNING ou CRITICAL.
   *
   * @param string $message Descrição curta do evento.
   * @param string $category Categoria do evento (ex: app, auth, db, http).
   * @param Severity $level Severidade do breadcrumb.
   * @param array<string|int, mixed> $data Metadados adicionais (sanitizados automaticamente).
   * @return self
   *
   * ```php
   * $tracker->addBreadcrumb('Checkout started', 'checkout', Severity::INFO, ['order_id' => 1042]);
   * ```
   */
  public function addBreadcrumb(
      string $message,
      string $category = 'app',
      Severity $level = Severity::INFO,
      array $data = []
  ): self {
    if ($this->maxBreadcrumbs === 0) {
      return $this;
    }

    if (count($this->breadcrumbs) >= $this->maxBreadcrumbs) {
      array_shift($this->breadcrumbs);
    }

    $this->breadcrumbs[] = [
        'timestamp' => date('Y-m-d H:i:s'),
        'level' => $level->name,
        'category' => $category,
        'message' => $this->sanitizer->sanitizeText($message),
        'data' => $this->sanitizer->sanitize($data),
    ];

    return $this;
  }

  /**
   * Retorna os breadcrumbs atualmente armazenados em memória.
   *
   * @return list<array{timestamp: string, level: string, category: string, message: string, data: array<string|int, mixed>}>
   *
   * ```php
   * $breadcrumbs = $tracker->getBreadcrumbs();
   * ```
   */
  public function getBreadcrumbs(): array
  {
    return $this->breadcrumbs;
  }

  /**
   * Limpa os breadcrumbs armazenados em memória.
   *
   * @return self
   *
   * ```php
   * $tracker->clearBreadcrumbs();
   * ```
   */
  public function clearBreadcrumbs(): self
  {
    $this->breadcrumbs = [];

    return $this;
  }

  /**
   * Reseta o estado transitório do rastreador entre ciclos/jobs em workers longos (Swoole, RoadRunner, FrankenPHP).
   *
   * Limpa breadcrumbs em memória e invoca `reset()` nos processors e handlers que suportarem o método.
   *
   * @return void
   *
   * ```php
   * $tracker->reset();
   * ```
   */
  public function reset(): void
  {
    $this->breadcrumbs = [];

    foreach ($this->processors as $processor) {
      if (is_object($processor) && method_exists($processor, 'reset')) {
        try {
          $processor->reset();
        } catch (Throwable) {
          // Absorve falhas no reset de processors customizados
        }
      }
    }

    foreach ($this->handlers as $handler) {
      if (method_exists($handler, 'reset')) {
        try {
          $handler->reset();
        } catch (Throwable) {
          // Absorve falhas no reset de handlers customizados
        }
      }
    }
  }

  /**
   * Adiciona um canal de reporte (ex: Banco de Dados, E-mail, GitHub).
   *
   * @param HandlerInterface $handler Tratador a registrar.
   * @return self
   *
   * ```php
   * $tracker->addHandler($handler);
   * ```
   */
  public function addHandler(HandlerInterface $handler): self
  {
    $this->handlers[] = $handler;
    return $this;
  }

  /**
   * Define o comportamento final do sistema caso ocorra um erro CRÍTICO.
   * Ideal para redirecionar o usuário para a tela de erro 500 ou retornar JSON em APIs.
   *
   * @param callable $callback Callback executado em falhas críticas.
   * @return self
   *
   * ```php
   * $tracker->onCritical(fn() => header('Location: /500.php'));
   * ```
   */
  public function onCritical(callable $callback): self
  {
    $this->onCriticalCallback = $callback;
    return $this;
  }

  /**
   * Assume o controle dos tratadores nativos de erro e exceção do PHP.
   * As configurações e parâmetros devem ser definidos no construtor ou via parameters().
   *
   * @return void
   *
   * ```php
   * $tracker->register();
   * ```
   */
  public function register(): void
  {
    error_reporting(E_ALL);
    set_exception_handler([$this, "handleException"]);
    set_error_handler([$this, "handleError"]);
    register_shutdown_function([$this, "handleFatalError"]);
  }

  /**
   * Trata exceções não capturadas. Todas são consideradas falhas críticas.
   *
   * @internal Callback registrado no set_exception_handler do PHP. Não deve ser invocado diretamente pelo utilizador.
   * @param Throwable $exception Exceção não capturada.
   * @return void
   *
   * ```php
   * $tracker->handleException($exception);
   * ```
   */
  public function handleException(Throwable $exception): void
  {
    $this->processError($exception, Severity::CRITICAL);
  }

  /**
   * Trata erros nativos do PHP e traduz o nível para nossa enumeração de Severidade.
   *
   * @internal Callback registrado no set_error_handler do PHP. Não deve ser invocado diretamente pelo utilizador.
   * @param int $level Nível do erro.
   * @param string $message Mensagem do erro.
   * @param string $file Arquivo onde o erro ocorreu.
   * @param int $line Linha onde o erro ocorreu.
   * @return bool Sempre retorna true para evitar o handler padrão do PHP.
   *
   * ```php
   * $handled = $tracker->handleError(E_WARNING, 'Mensagem', __FILE__, __LINE__);
   * ```
   */
  public function handleError(int $level, string $message, string $file = "", int $line = 0): bool
  {
    if (error_reporting() & $level) {
      $loggedMessage = $this->sanitizer->sanitizeText($message);
      error_log($level . ": {$loggedMessage} in {$file}:{$line}");
      $severity = match ($level) {
        E_NOTICE, E_USER_NOTICE => Severity::NOTICE,
        E_DEPRECATED, E_USER_DEPRECATED => Severity::DEPRECATED,
        E_WARNING, E_USER_WARNING => Severity::WARNING,
        default => Severity::CRITICAL,
      };

      $exception = new ErrorException($message, 0, $level, $file, $line);
      $this->processError($exception, $severity);
    }

    // Retornar true evita que o tratador padrão do PHP jogue o erro na tela (vazando dados)
    return true;
  }

  /**
   * Captura erros que quebram a compilação ou estouram limites (Memory Limit, Syntax Error).
   *
   * @internal Callback registrado no register_shutdown_function do PHP. Não deve ser invocado diretamente pelo utilizador.
   * @return void
   *
   * ```php
   * $tracker->handleFatalError();
   * ```
   */
  public function handleFatalError(): void
  {
    $error = error_get_last();
    if ($error !== null && in_array($error["type"], [E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR])) {
      $exception = new ErrorException($error["message"], 0, $error["type"], $error["file"], $error["line"]);
      $this->processError($exception, Severity::CRITICAL);
    }
  }

  /**
   * Implementação obrigatória da PSR-3 (LoggerInterface).
   *
   * @param mixed $level Nível do log (ex: LogLevel::ERROR, LogLevel::INFO)
   * @param string|Stringable $message Mensagem a registrar
   * @param array<string, mixed> $context Metadados adicionais
   * @return void
   *
   * ```php
   * $tracker->log(LogLevel::ERROR, 'Falha ao processar pedido');
   * ```
   */
  public function log(mixed $level, string|Stringable $message, array $context = []): void
  {
    $severity = match (strtolower((string)$level)) {
      LogLevel::EMERGENCY, LogLevel::ALERT, LogLevel::CRITICAL, LogLevel::ERROR => Severity::CRITICAL,
      LogLevel::WARNING => Severity::WARNING,
      LogLevel::NOTICE => Severity::NOTICE,
      LogLevel::INFO, LogLevel::DEBUG => Severity::INFO,
      default => Severity::NOTICE,
    };

    if (isset($context['exception']) && $context['exception'] instanceof Throwable) {
      $this->processError($context['exception'], $severity, $context);
      return;
    }

    $interpolatedMessage = $this->interpolateMessage((string)$message, $context);
    $this->captureMessage($interpolatedMessage, $severity, $context);
  }

  /**
   * Interpola placeholders PSR-3 (`{chave}`) usando valores sanitizados do contexto.
   *
   * @param array<string, mixed> $context
   */
  private function interpolateMessage(string $message, array $context): string
  {
    if ($context === [] || !str_contains($message, '{')) {
      return $message;
    }

    $sanitizedContext = $this->sanitizer->sanitize($context);
    $replace = [];

    foreach ($sanitizedContext as $key => $val) {
      $placeholder = '{' . $key . '}';

      if (is_bool($val)) {
        $replace[$placeholder] = $val ? 'true' : 'false';
      } elseif (is_int($val) || is_float($val) || is_string($val)) {
        $replace[$placeholder] = (string)$val;
      } elseif ($val instanceof Stringable) {
        $stringVal = (string)$val;
        if ($this->sanitizer->isEnabled()) {
          $sanitized = $this->sanitizer->sanitize([(string)$key => $stringVal])[(string)$key];
          $stringVal = is_string($sanitized) ? $sanitized : $stringVal;
        }
        $replace[$placeholder] = $stringVal;
      }
    }

    return $replace === [] ? $message : strtr($message, $replace);
  }

  /**
   * Método interno para transformar uma mensagem manual em um contexto válido.
   *
   * @param array<string, mixed> $extraContext
   */
  private function captureMessage(string $message, Severity $severity, array $extraContext = []): void
  {
    $file = 'UNKNOWN_FILE';
    $line = 0;

    if (!empty($extraContext['file']) && is_string($extraContext['file'])) {
      $file = $extraContext['file'];
      $line = isset($extraContext['line']) ? (int)$extraContext['line'] : 0;
    } else {
      // Usa o backtrace para descobrir exatamente qual arquivo e linha da aplicação chamou o método,
      // ignorando frames internos do ErrorTracker, do LoggerTrait do PSR-3 e wrappers configurados.
      $trace = debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS);

      foreach ($trace as $frame) {
        $frameFile = $frame['file'] ?? '';
        $normalized = str_replace('\\', '/', (string)$frameFile);
        if ($frameFile === '') {
          continue;
        }

        if (str_ends_with($normalized, 'src/ErrorTracker.php')
            || str_contains($normalized, 'psr/log')
        ) {
          continue;
        }

        $isIgnored = false;
        foreach ($this->ignoredCallers as $ignored) {
          if ($ignored !== '' && str_contains($normalized, $ignored)) {
            $isIgnored = true;
            break;
          }
        }

        if ($isIgnored) {
          continue;
        }

        $file = (string)$frameFile;
        $line = (int)($frame['line'] ?? 0);
        break;
      }
    }

    // Criamos uma exceção "sintética" para transportar mensagem, arquivo e linha
    $exception = new ErrorException($message, 0, E_USER_NOTICE, $file, $line);

    // Dispara para o fluxo principal de Handlers marcando como evento manual (isException: false)
    $this->processError($exception, $severity, $extraContext, isException: false);
  }

  /**
   * Núcleo de processamento: sanitiza, constrói o contexto, checa deduplicação e despacha.
   *
   * @param array<string, mixed> $extraContext
   */
  private function processError(
      Throwable $exception,
      Severity $severity,
      array $extraContext = [],
      bool $isException = true
  ): void {
    // 0. Modo FingersCrossed: acumula logs manuais de baixa severidade como breadcrumbs
    if ($this->bufferLowSeverity && !$isException && !in_array($severity, [Severity::WARNING, Severity::CRITICAL], true)) {
      $this->addBreadcrumb($exception->getMessage(), 'log', $severity, $extraContext);
      return;
    }

    // 1. Coleta e sanitiza os dados (mascarando senhas, CPFs, cartões)
    $rawRequest = [
        'post' => $_POST,
        'get' => $_GET,
        'server' => $this->filterServerData($_SERVER),
    ];

    $mergedContext = array_merge($this->extraContext, $extraContext);

    foreach ($this->processors as $processor) {
      try {
        $result = $processor($mergedContext);
        if (is_array($result)) {
          $mergedContext = $result;
        }
      } catch (Throwable) {
        // Absorve falhas em processors customizados para manter a resiliência do rastreamento
      }
    }

    if (!empty($mergedContext)) {
      $rawRequest['context'] = $mergedContext;
    }

    $requestData = $this->sanitizer->sanitize($rawRequest);

    // 2. Constrói o DTO que agrupa todas as informações (incluindo o Hash MD5)
    $resolvedUser = $mergedContext['user']
        ?? $mergedContext['userName']
        ?? $mergedContext['user_name']
        ?? $mergedContext['username']
        ?? null;

    if ($resolvedUser === null && $this->userResolver !== null) {
      try {
        $resolved = ($this->userResolver)();
        if ($resolved !== null && $resolved !== '') {
          $resolvedUser = (string)$resolved;
        }
      } catch (Throwable) {
        // Absorve falhas no resolver customizado para manter a resiliência do rastreamento
      }
    }

    if ($resolvedUser === null && $this->userName !== null) {
      $resolvedUser = $this->userName;
    }

    $attachedBreadcrumbs = in_array($severity, [Severity::WARNING, Severity::CRITICAL], true)
        ? $this->breadcrumbs
        : [];

    $context = new ErrorContext(
        $exception,
        $requestData,
        $severity,
        userName: $resolvedUser !== null ? (string)$resolvedUser : null,
        isException: $isException,
        appName: $this->appName,
        environment: $this->environment,
        serverName: $this->serverName,
        sanitizer: $this->sanitizer,
        breadcrumbs: $attachedBreadcrumbs
    );

    // 3. Verificação de Deduplicação via Cache
    if ($this->cache !== null) {
      $cacheKey = "error_tracker_{$context->hash}";

      if ($this->cache->has($cacheKey)) {
        // Se já reportou recentemente, silencia o envio, mas ainda aciona a rota de fuga se for crítico.
        $this->triggerCriticalFailsafe($context, $severity);
        return;
      }

      // Grava no cache indicando que já lidamos com este erro
      $this->cache->set($cacheKey, true, $this->cacheTtl);
    }

    // 4. Dispara o erro para os canais (Handlers)
    foreach ($this->handlers as $handler) {
      try {
        $handler->report($context);
      } catch (Throwable $e) {
        // Absorve falhas dos próprios adaptadores para não gerar um loop infinito
        error_log("HeliomarPM ErrorTracker falhou ao executar o handler " . get_class($handler) . ": {$e->getMessage()}");
      }
    }

    // 5. Aciona o escudo final
    $this->triggerCriticalFailsafe($context, $severity);
  }

  /**
   * Aciona o callback de emergência quando a severidade é CRÍTICA.
   *
   * O callback recebe o ErrorContext e tem total controle sobre a resposta:
   * pode redirecionar, retornar JSON de erro ou chamar exit() explicitamente.
   * A decisão de encerrar o processo fica a cargo do consumidor.
   */
  private function triggerCriticalFailsafe(ErrorContext $context, Severity $severity): void
  {
    if ($severity === Severity::CRITICAL && $this->onCriticalCallback !== null) {
      call_user_func($this->onCriticalCallback, $context);
    }
  }

  /**
   * Filtra chaves de $_SERVER mantendo apenas cabeçalhos HTTP e variáveis essenciais de requisição,
   * descartando variáveis de ambiente do sistema operacional e potenciais segredos de infraestrutura.
   *
   * @param array<string, mixed> $server
   * @return array<string, mixed>
   */
  private function filterServerData(array $server): array
  {
    $filtered = [];
    foreach ($server as $key => $value) {
      $keyStr = (string)$key;
      if (str_starts_with($keyStr, 'HTTP_') || in_array($keyStr, self::ALLOWED_SERVER_KEYS, true)) {
        $filtered[$key] = $value;
      }
    }
    return $filtered;
  }
}
