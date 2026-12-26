<?php

declare(strict_types=1);

namespace HeliomarPM\ErrorTracker\Tests\Unit;

use HeliomarPM\ErrorTracker\Cache\FileCache;
use HeliomarPM\ErrorTracker\Contracts\HandlerInterface;
use HeliomarPM\ErrorTracker\ErrorContext;
use HeliomarPM\ErrorTracker\ErrorTracker;
use HeliomarPM\ErrorTracker\Handlers\InMemoryHandler;
use HeliomarPM\ErrorTracker\Processors\RequestIdProcessor;
use HeliomarPM\ErrorTracker\Severity;
use PDOException;
use PHPUnit\Framework\TestCase;
use Psr\Log\LogLevel;
use RuntimeException;
use stdClass;

final class ErrorTrackerTest extends TestCase
{
    private string $cacheDir;
    private FileCache $cache;

    protected function setUp(): void
    {
        $this->cacheDir = sys_get_temp_dir() . '/error_tracker_et_test_' . uniqid();
        $this->cache = new FileCache($this->cacheDir);
    }

    protected function tearDown(): void
    {
        $this->cache->clear();
        if (is_dir($this->cacheDir)) {
            @rmdir($this->cacheDir);
        }
    }

    public function testDispatchesErrorToRegisteredHandlers(): void
    {
        $tracker = new ErrorTracker($this->cache);

        $reportedContext = null;
        $handlerMock = new class (function (ErrorContext $c) use (&$reportedContext) {
            $reportedContext = $c;
        }) implements HandlerInterface {
            public function __construct(private $callback) {}
            public function report(ErrorContext $context): void
            {
                ($this->callback)($context);
            }
        };

        $tracker->addHandler($handlerMock);
        $tracker->log(LogLevel::ERROR, 'Falha de teste manual');

        $this->assertNotNull($reportedContext);
        $this->assertSame('Falha de teste manual', $reportedContext->message);
        $this->assertSame(Severity::CRITICAL, $reportedContext->severity);
    }

    public function testSuppressesDuplicateErrorsWithinCacheTtl(): void
    {
        $tracker = new ErrorTracker($this->cache, 3600);

        $callCount = 0;
        $handler = new class (function () use (&$callCount) {
            $callCount++;
        }) implements HandlerInterface {
            public function __construct(private $callback) {}
            public function report(ErrorContext $context): void
            {
                ($this->callback)($context);
            }
        };

        $tracker->addHandler($handler);

        $exception = new RuntimeException('Erro duplicado teste');

        // Primeira chamada
        $tracker->handleException($exception);
        $this->assertSame(1, $callCount);

        // Segunda chamada (idêntica)
        $tracker->handleException($exception);
        $this->assertSame(1, $callCount, 'O segundo alerta deveria ser suprimido pelo cache anti-flood.');
    }

    public function testLogsWithDifferentSeverityLevels(): void
    {
        $tracker = new ErrorTracker($this->cache);

        $severities = [];
        $handler = new class (function (ErrorContext $c) use (&$severities) {
            $severities[] = $c->severity;
        }) implements HandlerInterface {
            public function __construct(private $callback) {}
            public function report(ErrorContext $context): void
            {
                ($this->callback)($context);
            }
        };

        $tracker->addHandler($handler);

        $tracker->info('Info log');
        $tracker->warning('Warning log');
        $tracker->notice('Notice log');

        $this->assertContains(Severity::INFO, $severities);
        $this->assertContains(Severity::WARNING, $severities);
        $this->assertContains(Severity::NOTICE, $severities);
    }

    public function testInfoLogResolvesCallerOriginAndIsNotMarkedAsException(): void
    {
        $tracker = new ErrorTracker($this->cache);

        /** @var ErrorContext|null $reportedContext */
        $reportedContext = null;
        $handler = new class (function (ErrorContext $c) use (&$reportedContext) {
            $reportedContext = $c;
        }) implements HandlerInterface {
            public function __construct(private $callback) {}
            public function report(ErrorContext $context): void
            {
                ($this->callback)($context);
            }
        };

        $tracker->addHandler($handler);

        // Chamada direta do método info com contexto de usuário
        $line = __LINE__ + 1;
        $tracker->info('Tentativa de login com credencial inválida', ['username' => 'ana_tech']);

        $this->assertNotNull($reportedContext);
        $this->assertSame('Tentativa de login com credencial inválida', $reportedContext->message);
        $this->assertSame(Severity::INFO, $reportedContext->severity);
        $this->assertFalse($reportedContext->isException);
        $this->assertSame('INFO', $reportedContext->exceptionClass);
        $this->assertSame('ana_tech', $reportedContext->userName);
        $this->assertSame(__FILE__, $reportedContext->file);
        $this->assertSame($line, $reportedContext->line);
        $this->assertSame('', $reportedContext->trace);
    }

    public function testTracksUserConfiguredViaSetUserName(): void
    {
        $tracker = new ErrorTracker($this->cache);
        $tracker->parameters(userName: 'admin_global');

        $reportedContext = null;
        $handler = new class (function (ErrorContext $c) use (&$reportedContext) {
            $reportedContext = $c;
        }) implements HandlerInterface {
            public function __construct(private $callback) {}
            public function report(ErrorContext $context): void
            {
                ($this->callback)($context);
            }
        };

        $tracker->addHandler($handler);
        $tracker->handleException(new RuntimeException('Erro com user estático'));

        $this->assertNotNull($reportedContext);
        $this->assertSame('admin_global', $reportedContext->userName);
    }

    public function testTracksUserConfiguredViaSetUserResolver(): void
    {
        $tracker = new ErrorTracker($this->cache);
        $currentUser = 'joao_silva';
        $tracker->parameters(userResolver: function () use (&$currentUser) {
            return $currentUser;
        });

        $reportedContext = null;
        $handler = new class (function (ErrorContext $c) use (&$reportedContext) {
            $reportedContext = $c;
        }) implements HandlerInterface {
            public function __construct(private $callback) {}
            public function report(ErrorContext $context): void
            {
                ($this->callback)($context);
            }
        };

        $tracker->addHandler($handler);
        $tracker->handleException(new RuntimeException('Erro com user dinâmico'));

        $this->assertNotNull($reportedContext);
        $this->assertSame('joao_silva', $reportedContext->userName);

        // Altera o usuário da aplicação e testa nova resolução
        $currentUser = 'maria_dev';
        $tracker->log(LogLevel::ERROR, 'Outro erro com novo usuário');
        $this->assertSame('maria_dev', $reportedContext->userName);
    }

    public function testTracksUserConfiguredViaConstructor(): void
    {
        $tracker = new ErrorTracker($this->cache, 3600, userName: 'user_from_constructor');

        $reportedContext = null;
        $handler = new class (function (ErrorContext $c) use (&$reportedContext) {
            $reportedContext = $c;
        }) implements HandlerInterface {
            public function __construct(private $callback) {}
            public function report(ErrorContext $context): void
            {
                ($this->callback)($context);
            }
        };

        $tracker->addHandler($handler);
        $tracker->handleException(new RuntimeException('Erro construtor'));

        $this->assertNotNull($reportedContext);
        $this->assertSame('user_from_constructor', $reportedContext->userName);
    }

    public function testUserResolverExceptionDoesNotBreakTracking(): void
    {
        $tracker = new ErrorTracker($this->cache);
        $tracker->parameters(userResolver: function () {
            throw new RuntimeException('Falha no serviço de autenticação');
        });

        $reportedContext = null;
        $handler = new class (function (ErrorContext $c) use (&$reportedContext) {
            $reportedContext = $c;
        }) implements HandlerInterface {
            public function __construct(private $callback) {}
            public function report(ErrorContext $context): void
            {
                ($this->callback)($context);
            }
        };

        $tracker->addHandler($handler);
        $tracker->handleException(new RuntimeException('Erro com resolver defeituoso'));

        $this->assertNotNull($reportedContext);
        $this->assertNull($reportedContext->userName);
    }

    public function testExtraContextUserOverridesGlobalTrackerUser(): void
    {
        $tracker = new ErrorTracker($this->cache);
        $tracker->parameters(userName: 'user_padrao');

        $reportedContext = null;
        $handler = new class (function (ErrorContext $c) use (&$reportedContext) {
            $reportedContext = $c;
        }) implements HandlerInterface {
            public function __construct(private $callback) {}
            public function report(ErrorContext $context): void
            {
                ($this->callback)($context);
            }
        };

        $tracker->addHandler($handler);
        $tracker->info('Log com sobrescrita', ['username' => 'usuario_especifico']);

        $this->assertNotNull($reportedContext);
        $this->assertSame('usuario_especifico', $reportedContext->userName);
    }

    public function testConfiguresParametersWithNamedArguments(): void
    {
        $tracker = new ErrorTracker($this->cache);
        $tracker->parameters(
            appName: 'Salvar ERP',
            environment: 'staging',
            serverName: 'cluster-node-02',
            userName: 'tech_lead',
            extraContext: ['tenant_id' => 'empresa_123']
        );

        $params = $tracker->getParameters();
        $this->assertSame('Salvar ERP', $params['appName']);
        $this->assertSame('staging', $params['environment']);
        $this->assertSame('cluster-node-02', $params['serverName']);
        $this->assertSame('tech_lead', $params['userName']);
        $this->assertSame(['tenant_id' => 'empresa_123'], $params['extraContext']);
    }

    public function testCreatesInstanceViaFactoryMethod(): void
    {
        $tracker = ErrorTracker::create(
            cache: $this->cache,
            appName: 'API Gateway',
            environment: 'production',
            serverName: 'aws-ec2-01',
            userName: 'devops_user',
            extraContext: ['version' => '2.1.0']
        );

        $params = $tracker->getParameters();
        $this->assertSame('API Gateway', $params['appName']);
        $this->assertSame('production', $params['environment']);
        $this->assertSame('aws-ec2-01', $params['serverName']);
        $this->assertSame('devops_user', $params['userName']);
        $this->assertSame(['version' => '2.1.0'], $params['extraContext']);
    }

    public function testParametersPropagateToErrorContext(): void
    {
        $tracker = new ErrorTracker($this->cache);
        $tracker->parameters(
            appName: 'Meu Sistema',
            environment: 'development',
            serverName: 'dev-box',
            userName: 'marcos',
            extraContext: ['commit' => 'abcdef']
        );

        $reportedContext = null;
        $handler = new class (function (ErrorContext $c) use (&$reportedContext) {
            $reportedContext = $c;
        }) implements HandlerInterface {
            public function __construct(private $callback) {}
            public function report(ErrorContext $context): void
            {
                ($this->callback)($context);
            }
        };

        $tracker->addHandler($handler);
        $tracker->handleException(new RuntimeException('Teste de parâmetros'));

        $this->assertNotNull($reportedContext);
        $this->assertSame('Meu Sistema', $reportedContext->appName);
        $this->assertSame('development', $reportedContext->environment);
        $this->assertSame('dev-box', $reportedContext->serverName);
        $this->assertSame('marcos', $reportedContext->userName);
        $this->assertSame('abcdef', $reportedContext->requestData['context']['commit'] ?? null);
    }

    public function testRegisterSetsUpHandlers(): void
    {
        $tracker = new ErrorTracker($this->cache, appName: 'App No Register', environment: 'testing');
        $tracker->register();

        $params = $tracker->getParameters();
        $this->assertSame('App No Register', $params['appName']);
        $this->assertSame('testing', $params['environment']);

        ErrorTracker::unregister();
    }

    public function testUnregisterRestoresHandlers(): void
    {
        $tracker = new ErrorTracker($this->cache);
        $tracker->register();

        $tracker->unregister();
        $this->assertTrue(true);
    }

    public function testHandleErrorRespectsErrorReportingSuppression(): void
    {
        $tracker = new ErrorTracker($this->cache);
        $reported = false;
        $handler = new class (function () use (&$reported) {
            $reported = true;
        }) implements HandlerInterface {
            public function __construct(private $callback) {}
            public function report(ErrorContext $context): void
            {
                ($this->callback)($context);
            }
        };

        $tracker->addHandler($handler);

        $prevReporting = error_reporting(0);
        try {
            $result = $tracker->handleError(E_WARNING, 'Aviso suprimido', 'teste.php', 10);
            $this->assertTrue($result);
            $this->assertFalse($reported, 'Erros suprimidos com error_reporting 0 não devem ser despachados.');
        } finally {
            error_reporting($prevReporting);
        }
    }

    public function testFiltersServerDataToEssentialKeysAndHeaders(): void
    {
        $tracker = new ErrorTracker($this->cache);

        $reportedContext = null;
        $handler = new class (function (ErrorContext $c) use (&$reportedContext) {
            $reportedContext = $c;
        }) implements HandlerInterface {
            public function __construct(private $callback) {}
            public function report(ErrorContext $context): void
            {
                ($this->callback)($context);
            }
        };

        $tracker->addHandler($handler);

        $_SERVER['REQUEST_METHOD'] = 'POST';
        $_SERVER['REQUEST_URI'] = '/api/checkout';
        $_SERVER['HTTP_CUSTOM_AUTH'] = 'Bearer 123456';
        $_SERVER['DATABASE_PASSWORD'] = 'root_super_secret';
        $_SERVER['AWS_SECRET_ACCESS_KEY'] = 'AKIAIOSFODNN7EXAMPLE';

        try {
            $tracker->handleException(new RuntimeException('Erro de servidor'));

            $this->assertNotNull($reportedContext);
            $serverData = $reportedContext->requestData['server'] ?? [];

            // Chaves essenciais e headers HTTP devem estar presentes
            $this->assertSame('POST', $serverData['REQUEST_METHOD']);
            $this->assertSame('/api/checkout', $serverData['REQUEST_URI']);
            $this->assertArrayHasKey('HTTP_CUSTOM_AUTH', $serverData);

            // Segredos de variáveis de ambiente do sistema operacional devem ser eliminados
            $this->assertArrayNotHasKey('DATABASE_PASSWORD', $serverData);
            $this->assertArrayNotHasKey('AWS_SECRET_ACCESS_KEY', $serverData);
        } finally {
            unset($_SERVER['HTTP_CUSTOM_AUTH'], $_SERVER['DATABASE_PASSWORD'], $_SERVER['AWS_SECRET_ACCESS_KEY']);
        }
    }

    public function testCustomMaskedKeysConfiguredViaParameters(): void
    {
        $tracker = new ErrorTracker($this->cache);
        $tracker->parameters(
            maskedKeys: ['chave_pix', 'cvv_cartao']
        );

        $reportedContext = null;
        $handler = new class (function (ErrorContext $c) use (&$reportedContext) {
            $reportedContext = $c;
        }) implements HandlerInterface {
            public function __construct(private $callback) {}
            public function report(ErrorContext $context): void
            {
                ($this->callback)($context);
            }
        };

        $tracker->addHandler($handler);

        $_POST['chave_pix'] = 'meu-pix-secreto';
        $_POST['nome'] = 'Carlos';

        try {
            $tracker->handleException(new RuntimeException('Erro PIX'));

            $this->assertNotNull($reportedContext);
            $this->assertSame('********', $reportedContext->requestData['post']['chave_pix']);
            $this->assertSame('Carlos', $reportedContext->requestData['post']['nome']);
            $this->assertContains('chave_pix', $tracker->getParameters()['maskedKeys']);
        } finally {
            unset($_POST['chave_pix'], $_POST['nome']);
        }
    }

    public function testSkipsIgnoredCallersWhenDeterminingOrigin(): void
    {
        $tracker = new ErrorTracker($this->cache);
        $tracker->addIgnoredCaller('CustomWrapperHelper');

        $reportedContext = null;
        $handler = new class (function (ErrorContext $c) use (&$reportedContext) {
            $reportedContext = $c;
        }) implements HandlerInterface {
            public function __construct(private $callback) {}
            public function report(ErrorContext $context): void
            {
                ($this->callback)($context);
            }
        };
        $tracker->addHandler($handler);

        // Simula uma chamada através de uma classe wrapper que encapsula a chamada de log
        $wrapper = new class ($tracker) {
            public function __construct(private ErrorTracker $tracker) {}
            public function logThroughWrapper(string $msg): void
            {
                // Este método simula um helper/wrapper cuja classe ou arquivo deve ser ignorado
                $this->tracker->warning($msg);
            }
        };

        // Adiciona a classe anônima do wrapper aos ignorados
        $tracker->addIgnoredCaller(get_class($wrapper));

        $wrapper->logThroughWrapper('Mensagem via wrapper');

        $this->assertNotNull($reportedContext);
        $this->assertSame('Mensagem via wrapper', $reportedContext->message);
        // A origem deve ser este arquivo de teste (ErrorTrackerTest.php), e não a classe anônima wrapper!
        $this->assertSame(__FILE__, $reportedContext->file);
    }

    public function testUsesExplicitFileAndLineFromContext(): void
    {
        $tracker = new ErrorTracker($this->cache);

        $reportedContext = null;
        $handler = new class (function (ErrorContext $c) use (&$reportedContext) {
            $reportedContext = $c;
        }) implements HandlerInterface {
            public function __construct(private $callback) {}
            public function report(ErrorContext $context): void
            {
                ($this->callback)($context);
            }
        };
        $tracker->addHandler($handler);

        $tracker->warning('Mensagem com origem customizada', [
            'file' => '/app/CustomService.php',
            'line' => 123,
        ]);

        $this->assertNotNull($reportedContext);
        $this->assertSame('/app/CustomService.php', $reportedContext->file);
        $this->assertSame(123, $reportedContext->line);
    }

    public function testSanitizesConnectionErrorsAndTraceByDefault(): void
    {
        $tracker = ErrorTracker::create(cache: $this->cache);

        /** @var ErrorContext|null $reportedContext */
        $reportedContext = null;
        $handler = new class (function (ErrorContext $c) use (&$reportedContext) {
            $reportedContext = $c;
        }) implements HandlerInterface {
            public function __construct(private $callback) {}
            public function report(ErrorContext $context): void
            {
                ($this->callback)($context);
            }
        };
        $tracker->addHandler($handler);

        $rootCause = new PDOException("SQLSTATE[HY000] [1045] Access denied for user 'root'@'10.0.0.20' (using password: YES)");
        $exception = new PDOException(
            "Falha ao conectar em mysql://admin:SegredoDB@10.0.0.20:3306/salvar_prod; PDO->__construct('mysql:host=10.0.0.20;dbname=salvar_prod', 'admin', 'SegredoDB')",
            2002,
            $rootCause
        );

        $_POST['db_pass'] = 'SegredoPost123';

        try {
            $tracker->handleException($exception);

            $this->assertNotNull($reportedContext);
            $this->assertTrue($tracker->getParameters()['sanitize']);
            $this->assertSame('********', $reportedContext->requestData['post']['db_pass']);
            $this->assertStringNotContainsString('SegredoDB', $reportedContext->message);
            $this->assertStringNotContainsString('10.0.0.20', $reportedContext->message);
            $this->assertStringContainsString('mysql://***:********@********', $reportedContext->message);
            $this->assertStringContainsString('PDO->__construct([CONNECTION_ARGS_MASKED])', $reportedContext->message);
            $this->assertNotNull($reportedContext->previousMessage);
            $this->assertStringNotContainsString('10.0.0.20', $reportedContext->previousMessage);
            $this->assertStringContainsString("Access denied for user '***'@'********'", $reportedContext->previousMessage);
            $this->assertStringNotContainsString('SegredoDB', $reportedContext->rawTrace);
        } finally {
            unset($_POST['db_pass']);
        }
    }

    public function testAllowsDisablingSanitizationViaCreateAndParameters(): void
    {
        $tracker = ErrorTracker::create(cache: $this->cache, sanitize: false);

        /** @var ErrorContext|null $reportedContext */
        $reportedContext = null;
        $handler = new class (function (ErrorContext $c) use (&$reportedContext) {
            $reportedContext = $c;
        }) implements HandlerInterface {
            public function __construct(private $callback) {}
            public function report(ErrorContext $context): void
            {
                ($this->callback)($context);
            }
        };
        $tracker->addHandler($handler);

        $_POST['password'] = 'SenhaEmClaro123';
        $rawMsg = "Falha mysql://admin:SegredoDB@10.0.0.20:3306/salvar_prod";

        try {
            $tracker->handleException(new RuntimeException($rawMsg));

            $this->assertNotNull($reportedContext);
            $this->assertFalse($tracker->getParameters()['sanitize']);
            $this->assertSame('SenhaEmClaro123', $reportedContext->requestData['post']['password']);
            $this->assertSame($rawMsg, $reportedContext->message);

            // Reabilita e depois desabilita novamente via parameters()
            $tracker->parameters(sanitize: true);
            $this->assertTrue($tracker->getParameters()['sanitize']);
            $tracker->parameters(sanitize: false);
            $this->assertFalse($tracker->getParameters()['sanitize']);

            $tracker->handleException(new RuntimeException('Outro erro ' . $rawMsg));
            $this->assertSame('SenhaEmClaro123', $reportedContext->requestData['post']['password']);
            $this->assertSame('Outro erro ' . $rawMsg, $reportedContext->message);
        } finally {
            unset($_POST['password']);
        }
    }

    public function testInterpolatesPsr3PlaceholdersInLogMessage(): void
    {
        $tracker = new ErrorTracker($this->cache);

        /** @var ErrorContext|null $reportedContext */
        $reportedContext = null;
        $handler = new class (function (ErrorContext $c) use (&$reportedContext) {
            $reportedContext = $c;
        }) implements HandlerInterface {
            public function __construct(private $callback) {}
            public function report(ErrorContext $context): void
            {
                ($this->callback)($context);
            }
        };
        $tracker->addHandler($handler);

        $stringable = new class () {
            public function __toString(): string
            {
                return 'Order#99';
            }
        };

        $tracker->info(
            'User {username} placed {order_id} total {amount} active={active} disabled={disabled} ref={obj} missing={missing} arr={arr} std={std} nil={nil}',
            [
                'username' => 'ana',
                'order_id' => 1042,
                'amount' => 49.9,
                'active' => true,
                'disabled' => false,
                'obj' => $stringable,
                'arr' => ['a', 'b'],
                'std' => new stdClass(),
                'nil' => null,
            ]
        );

        $this->assertNotNull($reportedContext);
        $this->assertSame(
            'User ana placed 1042 total 49.9 active=true disabled=false ref=Order#99 missing={missing} arr={arr} std={std} nil={nil}',
            $reportedContext->message
        );
    }

    public function testInterpolatesPsr3PlaceholdersWithoutDoubleReplacement(): void
    {
        $tracker = new ErrorTracker($this->cache);

        /** @var ErrorContext|null $reportedContext */
        $reportedContext = null;
        $handler = new class (function (ErrorContext $c) use (&$reportedContext) {
            $reportedContext = $c;
        }) implements HandlerInterface {
            public function __construct(private $callback) {}
            public function report(ErrorContext $context): void
            {
                ($this->callback)($context);
            }
        };
        $tracker->addHandler($handler);

        $tracker->info('{a} {b}', [
            'a' => '{b}',
            'b' => 'X',
        ]);

        $this->assertNotNull($reportedContext);
        $this->assertSame('{b} X', $reportedContext->message);
    }

    public function testSanitizesSensitiveContextValuesDuringPsr3Interpolation(): void
    {
        $tracker = ErrorTracker::create(cache: $this->cache, sanitize: true);

        /** @var ErrorContext|null $reportedContext */
        $reportedContext = null;
        $handler = new class (function (ErrorContext $c) use (&$reportedContext) {
            $reportedContext = $c;
        }) implements HandlerInterface {
            public function __construct(private $callback) {}
            public function report(ErrorContext $context): void
            {
                ($this->callback)($context);
            }
        };
        $tracker->addHandler($handler);

        $tracker->warning('Login {password} email={email} cpf={cpf}', [
            'password' => 'MinhaSenha123',
            'email' => 'ana.silva@example.com',
            'cpf' => '123.456.789-10',
        ]);

        $this->assertNotNull($reportedContext);
        $this->assertSame('Login ******** email=ana******@example.com cpf=***.***.789-10', $reportedContext->message);

        // Quando sanitize: false, mantém os valores originais na interpolação
        $tracker->parameters(sanitize: false);
        $tracker->warning('Raw {password} email={email} cpf={cpf}', [
            'password' => 'MinhaSenha123',
            'email' => 'ana.silva@example.com',
            'cpf' => '123.456.789-10',
        ]);

        $this->assertSame('Raw MinhaSenha123 email=ana.silva@example.com cpf=123.456.789-10', $reportedContext->message);
    }

    public function testExecutesRegisteredProcessorsAndSanitizesTheirOutput(): void
    {
        $tracker = new ErrorTracker($this->cache);

        /** @var ErrorContext|null $reportedContext */
        $reportedContext = null;
        $handler = new class (function (ErrorContext $c) use (&$reportedContext) {
            $reportedContext = $c;
        }) implements HandlerInterface {
            public function __construct(private $callback) {}
            public function report(ErrorContext $context): void
            {
                ($this->callback)($context);
            }
        };
        $tracker->addHandler($handler);

        $tracker->addProcessor(static fn(array $context): array => [...$context, 'request_id' => 'req-abc']);
        $tracker->addProcessor(static fn(array $context): array => [
            ...$context,
            'tenant_id' => 'acme',
            'api_key' => 'sk_live_secret_123',
        ]);

        $this->assertCount(2, $tracker->getProcessors());

        $tracker->warning('Processor enrichment test');

        $this->assertNotNull($reportedContext);
        $ctx = $reportedContext->requestData['context'] ?? [];
        $this->assertSame('req-abc', $ctx['request_id'] ?? null);
        $this->assertSame('acme', $ctx['tenant_id'] ?? null);
        $this->assertSame('********', $ctx['api_key'] ?? null);
    }

    public function testProcessorExceptionDoesNotBreakErrorTracking(): void
    {
        $tracker = new ErrorTracker($this->cache);

        /** @var ErrorContext|null $reportedContext */
        $reportedContext = null;
        $handler = new class (function (ErrorContext $c) use (&$reportedContext) {
            $reportedContext = $c;
        }) implements HandlerInterface {
            public function __construct(private $callback) {}
            public function report(ErrorContext $context): void
            {
                ($this->callback)($context);
            }
        };
        $tracker->addHandler($handler);

        $tracker->addProcessor(static function (): array {
            throw new RuntimeException('Processor failure');
        });
        $tracker->addProcessor(static fn(array $context): array => [...$context, 'recovered' => true]);

        $tracker->warning('Still dispatched');

        $this->assertNotNull($reportedContext);
        $this->assertSame('Still dispatched', $reportedContext->message);
        $this->assertTrue($reportedContext->requestData['context']['recovered'] ?? false);
    }

    public function testProcessorCanEnrichUserContext(): void
    {
        $tracker = new ErrorTracker($this->cache);

        /** @var ErrorContext|null $reportedContext */
        $reportedContext = null;
        $handler = new class (function (ErrorContext $c) use (&$reportedContext) {
            $reportedContext = $c;
        }) implements HandlerInterface {
            public function __construct(private $callback) {}
            public function report(ErrorContext $context): void
            {
                ($this->callback)($context);
            }
        };
        $tracker->addHandler($handler);

        $tracker->addProcessor(static fn(array $context): array => [...$context, 'user' => 'processor_user']);

        $tracker->warning('User from processor');

        $this->assertNotNull($reportedContext);
        $this->assertSame('processor_user', $reportedContext->userName);
    }

    public function testAddBreadcrumbRespectsMaxLimitSanitizesAndAttachesToWarningAndCritical(): void
    {
        $tracker = ErrorTracker::create(cache: $this->cache, maxBreadcrumbs: 3);

        /** @var ErrorContext|null $reportedContext */
        $reportedContext = null;
        $handler = new class (function (ErrorContext $c) use (&$reportedContext) {
            $reportedContext = $c;
        }) implements HandlerInterface {
            public function __construct(private $callback) {}
            public function report(ErrorContext $context): void
            {
                ($this->callback)($context);
            }
        };
        $tracker->addHandler($handler);

        $tracker->addBreadcrumb('Step 1', 'flow');
        $tracker->addBreadcrumb('Step 2', 'flow');
        $tracker->addBreadcrumb('Step 3', 'auth', Severity::INFO, ['password' => 'secret123']);
        $tracker->addBreadcrumb('Step 4', 'checkout', Severity::NOTICE, ['email' => 'heliomarpm@gmail.com']);

        $breadcrumbs = $tracker->getBreadcrumbs();
        $this->assertCount(3, $breadcrumbs);
        $this->assertSame('Step 2', $breadcrumbs[0]['message']);
        $this->assertSame('********', $breadcrumbs[1]['data']['password']);
        $this->assertSame('hel*******@gmail.com', $breadcrumbs[2]['data']['email']);

        // INFO não anexa breadcrumbs
        $tracker->info('Info event');
        $this->assertNotNull($reportedContext);
        $this->assertSame([], $reportedContext->breadcrumbs);

        // WARNING anexa breadcrumbs
        $tracker->warning('Warning event');
        $this->assertCount(3, $reportedContext->breadcrumbs);

        // CRITICAL anexa breadcrumbs
        $tracker->handleException(new RuntimeException('Critical failure'));
        $this->assertCount(3, $reportedContext->breadcrumbs);

        // clearBreadcrumbs remove todos
        $tracker->clearBreadcrumbs();
        $this->assertSame([], $tracker->getBreadcrumbs());
    }

    public function testBufferLowSeverityActsAsFingersCrossedBuffer(): void
    {
        $tracker = ErrorTracker::create(cache: $this->cache, bufferLowSeverity: true);

        $events = [];
        $handler = new class (function (ErrorContext $c) use (&$events) {
            $events[] = $c;
        }) implements HandlerInterface {
            public function __construct(private $callback) {}
            public function report(ErrorContext $context): void
            {
                ($this->callback)($context);
            }
        };
        $tracker->addHandler($handler);

        $tracker->info('Loaded cart', ['items' => 2]);
        $tracker->notice('Coupon applied', ['code' => 'SAVE10']);
        $this->assertCount(0, $events);
        $this->assertCount(2, $tracker->getBreadcrumbs());

        $tracker->handleException(new RuntimeException('Payment declined'));
        $this->assertCount(1, $events);
        $this->assertSame('Payment declined', $events[0]->message);
        $this->assertCount(2, $events[0]->breadcrumbs);
        $this->assertSame('Loaded cart', $events[0]->breadcrumbs[0]['message']);
        $this->assertSame('Coupon applied', $events[0]->breadcrumbs[1]['message']);
    }

    public function testResetClearsBreadcrumbsAndResetsProcessorsAndHandlers(): void
    {
        $prevHeader = $_SERVER['HTTP_X_REQUEST_ID'] ?? null;
        unset($_SERVER['HTTP_X_REQUEST_ID']);

        try {
            $tracker = ErrorTracker::create(cache: $this->cache);
            $memoryHandler = new InMemoryHandler();
            $tracker->addHandler($memoryHandler);
            $tracker->addProcessor(new RequestIdProcessor());

            $tracker->addBreadcrumb('Job 1 started', 'queue');
            $tracker->warning('Job 1 warning');

            $firstRecord = $memoryHandler->getLastRecord();
            $this->assertNotNull($firstRecord);
            $firstRequestId = $firstRecord->requestData['context']['request_id'] ?? null;
            $this->assertIsString($firstRequestId);
            $this->assertCount(1, $tracker->getBreadcrumbs());
            $this->assertSame(1, $memoryHandler->count());

            $tracker->reset();

            $this->assertSame([], $tracker->getBreadcrumbs());
            $this->assertSame(0, $memoryHandler->count());

            $tracker->warning('Job 2 warning');
            $secondRecord = $memoryHandler->getLastRecord();
            $this->assertNotNull($secondRecord);
            $secondRequestId = $secondRecord->requestData['context']['request_id'] ?? null;
            $this->assertIsString($secondRequestId);
            $this->assertNotSame($firstRequestId, $secondRequestId);
        } finally {
            if ($prevHeader !== null) {
                $_SERVER['HTTP_X_REQUEST_ID'] = $prevHeader;
            }
        }
    }
}
