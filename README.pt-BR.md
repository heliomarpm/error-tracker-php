<div id="top" align="center">

  <p>🇺🇸 <a href="README.md">English</a> | 🇧🇷 Português</p>

  <img src="./logo.png" alt="ErrorTracker" width="240" />

  <p>
    <strong>Biblioteca PHP leve e sem infraestrutura externa para rastreamento de erros e alerta de incidentes</strong> — com sanitização LGPD/PII nativa, anti-flood PSR-16, GitHub Issues automáticas, webhooks ChatOps e compatibilidade PSR-3.
  </p>

  <a href="https://navto.me/heliomarpm" target="_blank"><img src="https://navto.me/assets/navigatetome-brand.png" width="32"/></a>

  ![Stack][stack-badge]
  [![CodeFactor][url-codefactor-badge]][url-codefactor]
  [![CI Status][url-ci-badge]][url-gh-actions]
  [![SonarQube][url-sonarqube-bagde]][url-sonarqube]
  [![Packagist Version][url-packagist-badge]][url-packagist]
  [![Packagist Downloads][url-packagist-downloads-badge]][url-packagist]
  [![License][url-license-badge]][url-license]

  <p>
    <a href="https://error-tracker-php.vercel.app"><img src="https://img.shields.io/badge/Demo-Testar%20no%20Navegador-00c2ca?style=for-the-badge&logo=vercel&labelColor=1C1E26" alt="Live Demo" /></a>
  </p>

</div>

---

## 📸 Prévia Visual

Capturas reais da [Live Demo](https://error-tracker-php.vercel.app):

<table>
  <tr>
    <td align="center" width="33%">
      <img src="./docs/assets/demo-overview.png" alt="Visão geral da Live Demo e prévia de e-mail HTML" />
      <br /><sub><b>Simulador &amp; E-mail HTML</b></sub>
    </td>
    <td align="center" width="33%">
      <img src="./docs/assets/demo-sanitizer.png" alt="Sanitização LGPD e PII lado a lado" />
      <br /><sub><b>Sanitização LGPD / PII</b> (Bruto vs. Mascarado)</sub>
    </td>
    <td align="center" width="33%">
      <img src="./docs/assets/demo-github-issue.png" alt="Prévia automática de Issue no GitHub" />
      <br /><sub><b>GitHub Issue Automática</b> com trace recolhível</sub>
    </td>
  </tr>
</table>

---

## Por que ErrorTracker?

Já usa **Monolog** ou cogita **Sentry**? O ErrorTracker preenche a lacuna para times que querem **resposta a incidentes self-hosted sem infraestrutura extra**:

| Recurso | ErrorTracker | Monolog | Sentry (SaaS) |
| :--- | :---: | :---: | :---: |
| Self-hosted / Custo mensal zero | ✅ | ✅ | ⚠️ Pago / Docker pesado |
| Captura global de erros, exceções e fatals | ✅ Nativo | ⚠️ Utilitário extra | ✅ |
| Sanitização PII, LGPD e DSNs | ✅ Ligada por padrão | ⚠️ Configuração manual | ✅ |
| Deduplicação anti-flood (PSR-16) | ✅ Nativo | ⚠️ Wrapper handler | ✅ |
| GitHub Issues + comentários de reincidência | ✅ Nativo | ❌ | ⚠️ Integração paga |
| Contador de incidentes SQLite / MySQL | ✅ Auto-DDL | ❌ | ❌ |
| Rota de fuga (`onCritical`) | ✅ Nativo | ❌ | ❌ |
| Compatível com PSR-3 (`LoggerInterface`) | ✅ | ✅ | ❌ |

---

## ✨ Principais Recursos

- **Captura Global no Runtime:** Intercepta `Exceptions`, `Fatal Errors`, `Warnings`, `Notices` e `Deprecations` automaticamente.
- **Sanitização Inteligente (Padrão):** Mascara senhas, tokens, DSNs, URIs de conexão, e-mails, CPFs e cartões de crédito em `$_POST`, `$_SERVER`, `context`, objetos (`stdClass`, DTOs, `JsonSerializable`, referências circulares), `#[SensitiveParameter]` (PHP 8.2+), mensagens e stack traces. Pode ser desativada com `sanitize: false`.
- **Anti-Flood (PSR-16):** Usa [`FileCache`](src/Cache/FileCache.php) nativo (ou Redis/Memcached) para silenciar alertas duplicados dentro da janela de TTL.
- **Breadcrumbs e Buffer Condicional (`FingersCrossed`):** Registre eventos intermediários sanitizados com `addBreadcrumb()` ou ative `bufferLowSeverity: true` para acumular logs `INFO`/`NOTICE` em memória e anexá-los apenas quando ocorrer `WARNING` ou `CRITICAL`.
- **Rota de Fuga (`onCritical`):** Permite registrar um *callback* para falhas críticas (ex.: redirecionar para página 500 amigável ou retornar Problem Details JSON).
- **Templates Externos:** Templates desacoplados em [`src/Templates/`](src/Templates/) para e-mails HTML/texto, logs em arquivo e issues do GitHub. Consulte o [Guia de Templates](docs/TEMPLATES.md).
- **Compatibilidade PSR-3:** Implementa `Psr\Log\LoggerInterface` para injeção de dependência em qualquer framework moderno.

---

## 📦 Instalação

```bash
composer require heliomarpm/error-tracker
```

> **Requisitos:** PHP `8.1+`, `psr/log ^3.0`, `psr/simple-cache ^3.0`.

---

## 🚀 Início Rápido

```php
use HeliomarPM\ErrorTracker\ErrorTracker;
use HeliomarPM\ErrorTracker\Handlers\FilelogHandler;

$tracker = ErrorTracker::create(appName: 'Meu App', environment: 'production')
    ->addHandler(new FilelogHandler(__DIR__ . '/storage/logs'))
    ->onCritical(function ($context) {
        header("Location: /500.php?ref={$context->hash}");
        exit;
    });

$tracker->register();
```

<details>
<summary><b>Configuração completa para produção (Banco, Slack, GitHub Issues, SMTP e Anti-flood)</b></summary>

```php
use HeliomarPM\ErrorTracker\Cache\FileCache;
use HeliomarPM\ErrorTracker\ErrorTracker;
use HeliomarPM\ErrorTracker\Handlers\DatabaseHandler;
use HeliomarPM\ErrorTracker\Handlers\EmailHandler;
use HeliomarPM\ErrorTracker\Handlers\FilelogHandler;
use HeliomarPM\ErrorTracker\Handlers\GitHubIssueHandler;
use HeliomarPM\ErrorTracker\Handlers\WebhookHandler;
use HeliomarPM\ErrorTracker\Severity;
use HeliomarPM\ErrorTracker\Transports\SmtpTransport;

$tracker = ErrorTracker::create(
    cache: new FileCache(__DIR__ . '/storage/logs/errors_cache'),
    cacheTtlSeconds: 3600,
    appName: 'Meu App',
    environment: 'production',
    userResolver: fn() => Auth::user()?->name ?? $_SESSION['usuario']['nome'] ?? null
);

$pdo = new PDO('sqlite:' . __DIR__ . '/storage/errors.sqlite');
// Ou MySQL: new PDO('mysql:host=localhost;dbname=meu_banco;charset=utf8mb4', $user, $pass);

$tracker
    ->addHandler(new DatabaseHandler($pdo, 'system_errors', autoCreate: true))
    ->addHandler(new FilelogHandler(__DIR__ . '/storage/logs'))
    ->addHandler(new WebhookHandler($_ENV['SLACK_WEBHOOK_URL'], format: 'slack'))
    ->addHandler(new GitHubIssueHandler($_ENV['GITHUB_TOKEN'], 'usuario/repositorio', application: 'Meu App'))
    ->addHandler(new EmailHandler(
        to: 'suporte@empresa.com',
        from: 'alertas@empresa.com',
        notifySeverities: [Severity::CRITICAL],
        smtpTransport: new SmtpTransport('smtp.empresa.com', 465, 'alertas@empresa.com', $_ENV['SMTP_PASS'], 'ssl')
    ));

$tracker->onCritical(function ($context) {
    header("Location: /500.php?ref={$context->hash}");
    exit;
});

$tracker->register();
```

</details>

---

## 📡 Handlers Nativos

| Handler | Destino | Destaques | Docs |
| :--- | :--- | :--- | :--- |
| **`DatabaseHandler`** | MySQL, MariaDB, SQLite | Auto-DDL, índices e contador de reincidências (`incidents`) | [Detalhes](docs/HANDLERS.pt-BR.md#1-databasehandler-mysql--mariadb--sqlite) |
| **`WebhookHandler`** | Slack, Discord, Teams, HTTP | Cards/embeds estruturados para ChatOps | [Detalhes](docs/HANDLERS.pt-BR.md#2-webhookhandler-slack--discord--teams--genérico) |
| **`GitHubIssueHandler`** | GitHub Issues API | Labels automáticas, trace recolhível e comentários de reincidência | [Detalhes](docs/HANDLERS.pt-BR.md#3-githubissuehandler) |
| **`EmailHandler`** | SMTP (SSL/TLS) / `mail()` | HTML responsivo, texto puro e `multipart/alternative` | [Detalhes](docs/HANDLERS.pt-BR.md#4-emailhandler) |
| **`FilelogHandler`** | Disco local | Rotação diária por severidade com `LOCK_EX`, `maxFiles` e `extension` | [Detalhes](docs/HANDLERS.pt-BR.md#5-fileloghandler) |
| **`StreamHandler`** | `stderr` / `stdout` / arquivo | NDJSON em linha única via `JsonFormatter` para Docker, K8s e Loki | [Detalhes](docs/HANDLERS.pt-BR.md#6-streamhandler--jsonformatter-docker--kubernetes--ndjson) |
| **`PsrLoggerHandler`** | Qualquer Logger PSR-3 | Ponte para Monolog, Laravel e Symfony | [Detalhes](docs/HANDLERS.pt-BR.md#7-psrloggerhandler-ponte-monolog--laravel--symfony) |
| **`InMemoryHandler`** | Memória | Captura sem I/O para testes automatizados e previews | [Detalhes](docs/HANDLERS.pt-BR.md#8-inmemoryhandler-testes-automatizados) |

---

## ⚙️ Parâmetros Globais e Uso PSR-3

Centralize metadados compartilhados com `parameters()` (named arguments PHP 8.1+) e registre logs manuais via PSR-3:

```php
$tracker->parameters(
    appName: 'API Checkout',
    environment: 'production',
    serverName: 'web-01',
    userResolver: fn() => Auth::user()?->name ?? null,
    extraContext: ['tenant_id' => 'empresa_abc']
);

$tracker->warning('Estoque abaixo do mínimo para {sku}', ['sku' => 'ABC-123']);
$tracker->info('Falha de login para {email}', ['email' => 'ana@example.com']); // mascarado automaticamente: a**@example.com
$tracker->error('Timeout no gateway de pagamento', ['pedido_id' => 1042, 'exception' => $e]);
$tracker->critical('Banco de dados principal inacessível');
```

Ordem de resolução do usuário: `$context['user']` / `['username']` → callback `userResolver` → `userName` estático.

### Processors Dinâmicos de Contexto

Registre callbacks executados **apenas quando ocorre um erro**, logo antes da sanitização e do despacho aos handlers:

```php
use HeliomarPM\ErrorTracker\Processors\GitReleaseProcessor;
use HeliomarPM\ErrorTracker\Processors\RequestIdProcessor;

$tracker
    ->addProcessor(new RequestIdProcessor())
    ->addProcessor(new GitReleaseProcessor())
    ->addProcessor(fn(array $context): array => [
        ...$context,
        'tenant_id' => TenantContext::currentId(),
    ]);

// Breadcrumbs opcionais e buffer FingersCrossed para logs INFO/NOTICE
$tracker->parameters(maxBreadcrumbs: 50, bufferLowSeverity: true);
$tracker->addBreadcrumb('Checkout iniciado', 'checkout', Severity::INFO, ['order_id' => 1042]);
```

<details>
<summary><b>Referência da API pública</b></summary>

```php
$tracker = ErrorTracker::create(appName: 'Meu App');
$tracker = new ErrorTracker(appName: 'Meu App', environment: 'production');
ErrorTracker::unregister();
$tracker->parameters(appName: 'Meu App');
$parameters = $tracker->getParameters();
$tracker->addMaskedKeys(['cpf']);
$sanitizer = $tracker->getSanitizer();
$tracker->addIgnoredCaller('Vendor\\Package\\Internal');
$ignoredCallers = $tracker->getIgnoredCallers();
$tracker->addProcessor(fn(array $context): array => [...$context, 'request_id' => 'req-123']);
$processors = $tracker->getProcessors();
$tracker->addBreadcrumb('Etapa concluída', 'flow');
$breadcrumbs = $tracker->getBreadcrumbs();
$tracker->clearBreadcrumbs();
$tracker->reset(); // Limpa breadcrumbs e reseta processors/handlers (Swoole, RoadRunner, FrankenPHP)
$tracker->addHandler($handler);
$tracker->onCritical(fn() => header('Location: /500.php'));
$tracker->register();
$tracker->handleException($exception);
$handled = $tracker->handleError(E_WARNING, 'Mensagem', __FILE__, __LINE__);
$tracker->handleFatalError();
$tracker->log(LogLevel::ERROR, 'Falha ao processar pedido');
```

</details>

---

## 🛡️ Criando Handlers Personalizados

Implemente [`HandlerInterface`](src/Contracts/HandlerInterface.php) (ou estenda [`AbstractHandler`](src/Handlers/AbstractHandler.php) para herdar `shouldReport()` e `renderer()`):

```php
use HeliomarPM\ErrorTracker\Contracts\HandlerInterface;
use HeliomarPM\ErrorTracker\ErrorContext;

class TelegramHandler implements HandlerInterface
{
    public function report(ErrorContext $context): void
    {
        $mensagem = "🚨 [{$context->severity->name}] {$context->message} ({$context->relativeFile}:{$context->line})";
        // Envio para a API do Telegram...
    }
}

$tracker->addHandler(new TelegramHandler());
```

---

## 📚 Documentação

- 📡 **[Guia Completo de Handlers](docs/HANDLERS.pt-BR.md)** — Configuração detalhada de Banco, Webhooks, GitHub Issues (incluindo guia de PAT e deduplicação), E-mail/SMTP e Filelog.
- 🎨 **[Guia de Templates](docs/TEMPLATES.md)** — Customize alertas HTML e texto com tags e closures.
- 🤝 **[Guia de Contribuição](docs/CONTRIBUTING.md)** — Padrões PSR-12, Conventional Commits e testes.
- 💬 **[Suporte e Comunidade](docs/SUPPORT.md)** — Bugs, dúvidas e sugestões de recursos.
- 📜 **[Código de Conduta](docs/CODE_OF_CONDUCT.md)** — Diretrizes da comunidade.

---

## 🤝 Contribuições e Suporte

Contribuições são bem-vindas, e de diversas formas: 

- ⭐ Marcar o repositório com uma estrela
- 🐞 Relatar bugs
- 💡 Sugerir funcionalidades ou novos handlers
- 🧾 Melhorar a documentação
- 📢 Compartilhar o projeto

_Obrigado a todos que já contribuíram:_

[![Contribuidores](https://contrib.rocks/image?repo=heliomarpm/error-tracker-php)](https://github.com/heliomarpm/error-tracker-php/graphs/contributors)

### Apoie o Projeto

Se o `ErrorTracker` ajudar seu projeto, considere apoiar o desenvolvimento:

[![GitHub Sponsors][url-github-sponsors-badge]][url-github-sponsors]
[![PayPal][url-paypal-badge]][url-paypal]
[![Ko-fi][url-kofi-badge]][url-kofi]
[![Liberapay][url-liberapay-badge]][url-liberapay]

## 📝 Licença

Distribuído sob a [Licença MIT](https://github.com/heliomarpm/error-tracker-php/blob/main/LICENSE) © [Heliomar P. Marques](https://github.com/heliomarpm). [🔝](#top)

---
<!-- Sponsor badges -->
[url-github-sponsors]: https://github.com/sponsors/heliomarpm
[url-github-sponsors-badge]: https://img.shields.io/badge/GitHub%20-Sponsor-1C1E26?style=for-the-badge&labelColor=1C1E26&color=db61a2
[url-kofi]: https://ko-fi.com/heliomarpm
[url-kofi-badge]: https://img.shields.io/badge/kofi-1C1E26?style=for-the-badge&labelColor=1C1E26&color=ff5f5f
[url-liberapay]: https://liberapay.com/heliomarpm
[url-liberapay-badge]: https://img.shields.io/badge/liberapay-1C1E26?style=for-the-badge&labelColor=1C1E26&color=f6c915
[url-paypal]: https://bit.ly/paypal-sponsor-heliomarpm
[url-paypal-badge]: https://img.shields.io/badge/donate%20on-paypal-1C1E26?style=for-the-badge&labelColor=1C1E26&color=0475fe

<!-- GitHub Actions -->
[url-gh-actions]: https://github.com/heliomarpm/error-tracker-php/actions
[url-ci-badge]: https://github.com/heliomarpm/error-tracker-php/actions/workflows/ci.yml/badge.svg?branch=main

<!-- Packagist badges -->
[url-packagist]: https://packagist.org/packages/heliomarpm/error-tracker
[url-packagist-badge]: https://img.shields.io/packagist/v/heliomarpm/error-tracker
[url-packagist-downloads-badge]: https://img.shields.io/packagist/dt/heliomarpm/error-tracker

<!-- other badges -->
[url-codefactor]: https://www.codefactor.io/repository/github/heliomarpm/error-tracker-php
[url-codefactor-badge]: https://www.codefactor.io/repository/github/heliomarpm/error-tracker-php/badge
[url-sonarqube-bagde]:https://sonarcloud.io/api/project_badges/measure?project=heliomarpm_error-tracker-php&metric=alert_status
[url-sonarqube]:https://sonarcloud.io/summary/new_code?id=heliomarpm_error-tracker-php

[stack-badge]: https://img.shields.io/badge/PHP-8.1%2B-777BB4?logo=php&logoColor=white
[url-license]: https://github.com/heliomarpm/error-tracker-php/blob/main/LICENSE
[url-license-badge]: https://img.shields.io/badge/License-MIT-green.svg
