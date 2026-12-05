<?php

declare(strict_types=1);

namespace HeliomarPM\ErrorTracker\Tests\Unit;

use Exception;
use HeliomarPM\ErrorTracker\DataSanitizer;
use HeliomarPM\ErrorTracker\ErrorContext;
use HeliomarPM\ErrorTracker\Severity;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use Stringable;

final class ErrorContextTest extends TestCase
{
    private const SERVER_KEYS = [
        'REMOTE_ADDR',
        'HTTP_REFERER',
        'REQUEST_METHOD',
        'REQUEST_URI',
        'SERVER_NAME',
    ];
    /** @var array<string, mixed> */
    private array $originalServer = [];

    protected function setUp(): void
    {
        foreach (self::SERVER_KEYS as $key) {
            if (array_key_exists($key, $_SERVER)) {
                $this->originalServer[$key] = $_SERVER[$key];
            }
        }
    }

    protected function tearDown(): void
    {
        foreach (self::SERVER_KEYS as $key) {
            if (array_key_exists($key, $this->originalServer)) {
                $_SERVER[$key] = $this->originalServer[$key];
            } else {
                unset($_SERVER[$key]);
            }
        }
    }

    public function testResolvesUserFromStringable(): void
    {
        $stringableUser = new class () implements Stringable {
            public function __toString(): string
            {
                return 'usuario_stringable';
            }
        };

        $context = new ErrorContext(
            new Exception('Erro teste'),
            [],
            Severity::CRITICAL,
            userName: (string)$stringableUser
        );

        $this->assertSame('usuario_stringable', $context->userName);
    }

    public function testResolvesUserFromDirectParameter(): void
    {
        $context = new ErrorContext(
            new Exception('Erro teste'),
            [],
            Severity::CRITICAL,
            userName: 'usuario_direto'
        );

        $this->assertSame('usuario_direto', $context->userName);
    }

    public function testResolvesUserFromContextArray(): void
    {
        $context = new ErrorContext(
            new Exception('Erro teste context'),
            [
                'context' => [
                    'user' => 'Heliomar Dev',
                ],
            ]
        );

        $this->assertSame('Heliomar Dev', $context->userName);
    }

    public function testResolvesUserFromContextUsernameKey(): void
    {
        $context = new ErrorContext(
            new Exception('Erro teste context'),
            [
                'context' => [
                    'username' => 'heliomar_dev',
                ],
            ]
        );

        $this->assertSame('heliomar_dev', $context->userName);
    }

    public function testDirectParameterOverridesContextUser(): void
    {
        $context = new ErrorContext(
            new Exception('Erro teste'),
            [
                'context' => [
                    'user' => 'user_context',
                ],
            ],
            userName: 'user_direto'
        );

        $this->assertSame('user_direto', $context->userName);
    }

    public function testUserNameIsNullWhenNotProvided(): void
    {
        $context = new ErrorContext(new Exception('Erro sem user'), []);
        $this->assertNull($context->userName);
    }

    public function testCapturesClientIpAndReferer(): void
    {
        $_SERVER['REMOTE_ADDR'] = '203.0.113.195';
        $_SERVER['HTTP_REFERER'] = 'https://app.example.com/checkout';

        $context = new ErrorContext(new Exception('Erro com IP e Referer'), []);

        $this->assertSame('203.0.113.195', $context->clientIp);
        $this->assertSame('https://app.example.com/checkout', $context->referer);
    }

    public function testExtractsSqlAndParamsFromRequestContext(): void
    {
        $requestData = [
            'context' => [
                'sql' => 'INSERT INTO tb_itens_venda (id_venda, id_prod) VALUES (:venda, :prod)',
                'sql_params' => [
                    'venda' => 104117,
                    'prod' => 3162,
                ],
            ],
        ];

        $context = new ErrorContext(new Exception('Erro SQL'), $requestData);

        $this->assertSame('INSERT INTO tb_itens_venda (id_venda, id_prod) VALUES (:venda, :prod)', $context->sqlQuery);
        $this->assertNotNull($context->sqlParams);
        $this->assertStringContainsString('104117', $context->sqlParams);
    }

    public function testUsesSanitizedServerDataAndSanitizesUriAndReferer(): void
    {
        $_SERVER['REQUEST_METHOD'] = 'GET';
        $_SERVER['REQUEST_URI'] = '/raw-global';
        $_SERVER['SERVER_NAME'] = 'global-host';
        $_SERVER['REMOTE_ADDR'] = '127.0.0.1';
        $_SERVER['HTTP_REFERER'] = 'https://global.local/raw';

        $context = new ErrorContext(
            new Exception('Erro HTTP'),
            [
                'server' => [
                    'REQUEST_METHOD' => 'POST',
                    'REQUEST_URI' => '/reset?password=segredo',
                    'SERVER_NAME' => 'sanitized-host',
                    'REMOTE_ADDR' => '198.51.100.10',
                    'HTTP_REFERER' => 'https://app.local/login?api_key=sk_live_123',
                ],
            ],
            sanitizer: new DataSanitizer()
        );

        $this->assertSame('POST', $context->requestMethod);
        $this->assertSame('/reset?password=********', $context->requestUri);
        $this->assertSame('sanitized-host', $context->serverName);
        $this->assertSame('198.51.100.10', $context->clientIp);
        $this->assertSame('https://app.local/login?api_key=********', $context->referer);
    }

    public function testSanitizesMessagePreviousMessageAndRawTraceWithSanitizer(): void
    {
        $prev = new RuntimeException("Access denied for user 'root'@'10.0.0.20'");
        $exception = new Exception('Falha em mysql://admin:Segredo123@10.0.0.20:3306/app_db', 500, $prev);

        $context = new ErrorContext(
            $exception,
            [],
            sanitizer: new DataSanitizer()
        );

        $this->assertSame('Falha em mysql://***:********@********', $context->message);
        $this->assertSame('RuntimeException', $context->previousClass);
        $this->assertSame("Access denied for user '***'@'********'", $context->previousMessage);
        $this->assertNotSame('', $context->rawTrace);
        $this->assertSame(md5($context->file . $context->line . $context->message), $context->hash);
    }

    public function testHandlesNonExceptionManualMessage(): void
    {
        $context = new ErrorContext(
            new Exception('Aviso manual'),
            [],
            Severity::WARNING,
            isException: false
        );

        $this->assertFalse($context->isException);
        $this->assertSame('WARNING', $context->exceptionClass);
        $this->assertSame('', $context->trace);
        $this->assertSame('', $context->rawTrace);
        $this->assertSame('', $context->compactTrace);
        $this->assertSame('', $context->detailedTrace);
        $this->assertNull($context->previousClass);
        $this->assertNull($context->previousMessage);
    }

    public function testExtractsSqlParamsStringAndIgnoresBlankSql(): void
    {
        $context = new ErrorContext(
            new Exception('Erro SQL string'),
            [
                'context' => [
                    'sql' => '   ',
                    'sql_params' => '{"id":42}',
                ],
            ]
        );

        $this->assertNull($context->sqlQuery);
        $this->assertSame('{"id":42}', $context->sqlParams);
    }
}
