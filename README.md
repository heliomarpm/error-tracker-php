<div id="top" align="center">

  <p>🇺🇸 English | 🇧🇷 <a href="README.pt-BR.md">Português</a></p>

  <img src="./logo.png" alt="ErrorTracker" width="240" />

  <p>
    <strong>Lightweight, zero-infrastructure PHP error tracking and incident alerting</strong> — with built-in PII/LGPD sanitization, PSR-16 anti-flood deduplication, automatic GitHub Issues, ChatOps webhooks, and PSR-3 compatibility. 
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
    <a href="https://error-tracker-php.vercel.app"><img src="https://img.shields.io/badge/Live%20Demo-Try%20in%20Browser-00c2ca?style=for-the-badge&logo=vercel&labelColor=1C1E26" alt="Live Demo" /></a>
  </p>

</div>

---

## 📸 Visual Preview

Interactive snapshots from the [Live Demo](https://error-tracker-php.vercel.app):

<table>
  <tr>
    <td align="center" width="33%">
      <img src="./docs/assets/demo-overview.png" alt="Live Demo overview and HTML email preview" />
      <br /><sub><b>Incident Simulator &amp; HTML Email</b></sub>
    </td>
    <td align="center" width="33%">
      <img src="./docs/assets/demo-sanitizer.png" alt="LGPD and PII data sanitization side by side" />
      <br /><sub><b>LGPD / PII Sanitization</b> (Raw vs. Masked)</sub>
    </td>
    <td align="center" width="33%">
      <img src="./docs/assets/demo-github-issue.png" alt="Automatic GitHub Issue preview" />
      <br /><sub><b>Auto GitHub Issue</b> with collapsible trace</sub>
    </td>
  </tr>
</table>

---

## Why ErrorTracker?

Already have **Monolog** or considering **Sentry**? ErrorTracker fills the gap for teams that want **self-hosted incident response without extra infrastructure**:

| Feature | ErrorTracker | Monolog | Sentry (SaaS) |
| :--- | :---: | :---: | :---: |
| Self-hosted / Zero monthly cost | ✅ | ✅ | ⚠️ Paid / Heavy Docker |
| Global error, exception & fatal capture | ✅ Built-in | ⚠️ Extra utility | ✅ |
| Built-in PII, LGPD & DSN sanitization | ✅ On by default | ⚠️ Manual config | ✅ |
| Anti-flood deduplication (PSR-16) | ✅ Built-in | ⚠️ Wrapper handler | ✅ |
| Auto GitHub Issues + recurrence comments | ✅ Built-in | ❌ | ⚠️ Paid integration |
| SQLite / MySQL incident counter | ✅ Auto-DDL | ❌ | ❌ |
| Failsafe callback (`onCritical`) | ✅ Built-in | ❌ | ❌ |
| PSR-3 `LoggerInterface` compatible | ✅ | ✅ | ❌ |

---

## ✨ Key Features

- **Global Runtime Capture:** Intercepts `Exceptions`, `Fatal Errors`, `Warnings`, `Notices`, and `Deprecations` automatically.
- **Smart Sanitization (On by Default):** Masks passwords, tokens, DSNs, connection URIs, emails, CPFs, and credit cards across `$_POST`, `$_SERVER`, `context`, objects (`stdClass`, DTOs, `JsonSerializable`, circular references), `#[SensitiveParameter]` (PHP 8.2+), messages, and stack traces. Disable with `sanitize: false` when needed.
- **Anti-Flood Deduplication (PSR-16):** Uses native [`FileCache`](src/Cache/FileCache.php) (or Redis/Memcached) to silence duplicate alerts during the TTL window.
- **Breadcrumbs & Conditional Buffering (`FingersCrossed`):** Record sanitized runtime breadcrumbs with `addBreadcrumb()` or enable `bufferLowSeverity: true` to buffer `INFO`/`NOTICE` logs in memory and attach them only when a `WARNING` or `CRITICAL` incident happens.
- **Failsafe Route (`onCritical`):** Run a custom callback on critical failures (e.g., redirect to a friendly 500 page or return Problem Details JSON).
- **External Templates:** Decoupled templates in [`src/Templates/`](src/Templates/) for HTML/text emails, file logs, and GitHub issues. See the [Templates Guide](docs/TEMPLATES.md).
- **PSR-3 Compatible:** Implements `Psr\Log\LoggerInterface` for seamless dependency injection.

---

## 📦 Installation

```bash
composer require heliomarpm/error-tracker
```

> **Requirements:** PHP `8.1+`, `psr/log ^3.0`, `psr/simple-cache ^3.0`.

---

## 🚀 Quick Start

```php
use HeliomarPM\ErrorTracker\ErrorTracker;
use HeliomarPM\ErrorTracker\Handlers\FilelogHandler;

$tracker = ErrorTracker::create(appName: 'My App', environment: 'production')
    ->addHandler(new FilelogHandler(__DIR__ . '/storage/logs'))
    ->onCritical(function ($context) {
        header("Location: /500.php?ref={$context->hash}");
        exit;
    });

$tracker->register();
```

<details>
<summary><b>Full production setup (Database, Slack, GitHub Issues, SMTP &amp; Anti-flood)</b></summary>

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
    appName: 'My App',
    environment: 'production',
    userResolver: fn() => Auth::user()?->name ?? $_SESSION['user']['name'] ?? null
);

$pdo = new PDO('sqlite:' . __DIR__ . '/storage/errors.sqlite');
// Or MySQL: new PDO('mysql:host=localhost;dbname=app;charset=utf8mb4', $user, $pass);

$tracker
    ->addHandler(new DatabaseHandler($pdo, 'system_errors', autoCreate: true))
    ->addHandler(new FilelogHandler(__DIR__ . '/storage/logs'))
    ->addHandler(new WebhookHandler($_ENV['SLACK_WEBHOOK_URL'], format: 'slack'))
    ->addHandler(new GitHubIssueHandler($_ENV['GITHUB_TOKEN'], 'org/repo', application: 'My App'))
    ->addHandler(new EmailHandler(
        to: 'ops@example.com',
        from: 'alerts@example.com',
        notifySeverities: [Severity::CRITICAL],
        smtpTransport: new SmtpTransport('smtp.example.com', 465, 'alerts@example.com', $_ENV['SMTP_PASS'], 'ssl')
    ));

$tracker->onCritical(function ($context) {
    header("Location: /500.php?ref={$context->hash}");
    exit;
});

$tracker->register();
```

</details>

---

## 📡 Built-in Handlers

| Handler | Target | Highlights | Docs |
| :--- | :--- | :--- | :--- |
| **`DatabaseHandler`** | MySQL, MariaDB, SQLite | Auto-DDL, indexes & recurrence counter (`incidents`) | [Details](docs/HANDLERS.md#1-databasehandler-mysql--mariadb--sqlite) |
| **`WebhookHandler`** | Slack, Discord, Teams, HTTP | Structured embeds/cards for ChatOps | [Details](docs/HANDLERS.md#2-webhookhandler-slack--discord--teams--generic) |
| **`GitHubIssueHandler`** | GitHub Issues API | Auto-labels, collapsible trace & recurrence comments | [Details](docs/HANDLERS.md#3-githubissuehandler) |
| **`EmailHandler`** | SMTP (SSL/TLS) / `mail()` | Responsive HTML, plain text & `multipart/alternative` | [Details](docs/HANDLERS.md#4-emailhandler) |
| **`FilelogHandler`** | Local disk | Daily rotation per severity with `LOCK_EX`, `maxFiles` & custom `extension` | [Details](docs/HANDLERS.md#5-fileloghandler) |
| **`StreamHandler`** | `stderr` / `stdout` / file | Single-line NDJSON via `JsonFormatter` for Docker, K8s & Loki | [Details](docs/HANDLERS.md#6-streamhandler--jsonformatter-docker--kubernetes--ndjson) |
| **`PsrLoggerHandler`** | Any PSR-3 Logger | Bridge to Monolog, Laravel & Symfony | [Details](docs/HANDLERS.md#7-psrloggerhandler-monolog--laravel--symfony-bridge) |
| **`InMemoryHandler`** | Memory | Zero-I/O capture for automated tests & previews | [Details](docs/HANDLERS.md#8-inmemoryhandler-automated-testing) |

---

## ⚙️ Global Parameters & PSR-3 Usage

Centralize shared metadata with `parameters()` (using PHP 8.1+ named arguments) and log manually via PSR-3 methods:

```php
$tracker->parameters(
    appName: 'Checkout API',
    environment: 'production',
    serverName: 'web-01',
    userResolver: fn() => Auth::user()?->name ?? null,
    extraContext: ['tenant_id' => 'acme']
);

$tracker->warning('Inventory below threshold for {sku}', ['sku' => 'ABC-123']);
$tracker->info('Login failed for {email}', ['email' => 'ana@example.com']); // auto-masked: a**@example.com
$tracker->error('Payment gateway timeout', ['order_id' => 1042, 'exception' => $e]);
$tracker->critical('Primary database unreachable');
```

User resolution priority: call `$context['user']` / `['username']` → `userResolver` callback → static `userName`.

### Dynamic Context Processors

Attach callables executed **only when an error happens**, right before sanitization and handler dispatch:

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

// Optional breadcrumbs & FingersCrossed buffer for INFO/NOTICE logs
$tracker->parameters(maxBreadcrumbs: 50, bufferLowSeverity: true);
$tracker->addBreadcrumb('Checkout started', 'checkout', Severity::INFO, ['order_id' => 1042]);
```

<details>
<summary><b>Public API reference</b></summary>

```php
$tracker = ErrorTracker::create(appName: 'My App');
$tracker = new ErrorTracker(appName: 'My App', environment: 'production');
ErrorTracker::unregister();
$tracker->parameters(appName: 'My App');
$parameters = $tracker->getParameters();
$tracker->addMaskedKeys(['cpf']);
$sanitizer = $tracker->getSanitizer();
$tracker->addIgnoredCaller('Vendor\\Package\\Internal');
$ignoredCallers = $tracker->getIgnoredCallers();
$tracker->addProcessor(fn(array $context): array => [...$context, 'request_id' => 'req-123']);
$processors = $tracker->getProcessors();
$tracker->addBreadcrumb('Step completed', 'flow');
$breadcrumbs = $tracker->getBreadcrumbs();
$tracker->clearBreadcrumbs();
$tracker->reset(); // Clears breadcrumbs and resets processors/handlers (Swoole, RoadRunner, FrankenPHP)
$tracker->addHandler($handler);
$tracker->onCritical(fn() => header('Location: /500.php'));
$tracker->register();
$tracker->handleException($exception);
$handled = $tracker->handleError(E_WARNING, 'Message', __FILE__, __LINE__);
$tracker->handleFatalError();
$tracker->log(LogLevel::ERROR, 'Failed to process order');
```

</details>

---

## 🛡️ Custom Handlers

Implement [`HandlerInterface`](src/Contracts/HandlerInterface.php) (or extend [`AbstractHandler`](src/Handlers/AbstractHandler.php) to reuse `shouldReport()` and `renderer()`):

```php
use HeliomarPM\ErrorTracker\Contracts\HandlerInterface;
use HeliomarPM\ErrorTracker\ErrorContext;

class TelegramHandler implements HandlerInterface
{
    public function report(ErrorContext $context): void
    {
        $text = "🚨 [{$context->severity->name}] {$context->message} ({$context->relativeFile}:{$context->line})";
        // Send to Telegram Bot API...
    }
}

$tracker->addHandler(new TelegramHandler());
```

---

## 📚 Documentation

- 📡 **[Handlers Guide](docs/HANDLERS.md)** — Full setup for Database, Webhooks, GitHub Issues (including PAT guide & deduplication), Email/SMTP, and Filelog.
- 🎨 **[Templates Guide](docs/TEMPLATES.md)** — Customize HTML/text alerts with tags and closures.
- 🤝 **[Contributing](docs/CONTRIBUTING.md)** — PSR-12 standards, Conventional Commits, and test suite.
- 💬 **[Support](docs/SUPPORT.md)** — Bug reports, questions, and feature requests.
- 📜 **[Code of Conduct](docs/CODE_OF_CONDUCT.md)** — Community guidelines.

---

## 🤝 Contributing & Support

Contributions are welcome, in various ways:

- ⭐ Star the repository
- 🐞 Report bugs
- 💡 Suggest features or new handlers
- 🧾 Improve the documentation
- 📢 Share the project

_Thanks to everyone who has already contributed:_

[![Contributors](https://contrib.rocks/image?repo=heliomarpm/error-tracker-php)](https://github.com/heliomarpm/error-tracker-php/graphs/contributors)

### Support the Project

If `ErrorTracker` helps you, consider supporting its development:

[![GitHub Sponsors][url-github-sponsors-badge]][url-github-sponsors]
[![PayPal][url-paypal-badge]][url-paypal]
[![Ko-fi][url-kofi-badge]][url-kofi]
[![Liberapay][url-liberapay-badge]][url-liberapay]

## 📝 License

Distributed under the [MIT License](https://github.com/heliomarpm/error-tracker-php/blob/main/LICENSE) © [Heliomar P. Marques](https://github.com/heliomarpm). [🔝](#top)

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
