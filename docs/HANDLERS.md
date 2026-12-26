<p>🇺🇸 English | 🇧🇷 <a href="HANDLERS.pt-BR.md">Português</a></p>

# Handlers Guide (Alerting and Persistence Channels)

**HeliomarPM ErrorTracker** uses a *Strategy / Observer* architecture. Every notification channel implements `HeliomarPM\ErrorTracker\Contracts\HandlerInterface`.

---

## 1. DatabaseHandler (MySQL / MariaDB / SQLite)

Persists incidents in a relational database and automatically maintains recurrence counters (`incidents = incidents + 1` and `updated_at`).

### MySQL Setup:
```php
use HeliomarPM\ErrorTracker\Handlers\DatabaseHandler;

$pdo = new PDO("mysql:host=localhost;dbname=my_db;charset=utf8mb4", "root", "password");
$handler = new DatabaseHandler($pdo, tableName: 'error_tracker', autoCreate: true);

$tracker->addHandler($handler);
```

### SQLite Setup:
```php
$pdo = new PDO("sqlite:" . __DIR__ . "/storage/errors.sqlite");
$handler = new DatabaseHandler($pdo, tableName: 'error_tracker', autoCreate: true);

$tracker->addHandler($handler);
```

* `autoCreate = true`: Automatically creates the table and indexes on first run if they do not exist yet.
* `notifySeverities`: Array of accepted severity levels (e.g., `[Severity::CRITICAL, Severity::WARNING]`). If omitted or `null`, all incidents are persisted.

> **Note:** The authenticated user is configured centrally on `ErrorTracker` (via `userResolver` or `userName`) and propagated automatically inside `ErrorContext` to the database.

```php
// Example: persist only warnings and critical failures
$handler = new DatabaseHandler(
    pdo: $pdo,
    notifySeverities: [Severity::CRITICAL, Severity::WARNING]
);
```

### Table Schema and Indexes

The handler stores structured columns so analytical queries remain fast without parsing JSON payloads:

| Column | Type (MySQL) | Type (SQLite) | Description |
| :--- | :--- | :--- | :--- |
| `id` | `BIGINT AUTO_INCREMENT` | `INTEGER PRIMARY KEY` | Sequential unique identifier |
| `app_name` | `VARCHAR(100) NULL` | `VARCHAR(100) NULL` | Application or microservice name |
| `hash` | `VARCHAR(32) UNIQUE` | `VARCHAR(32) UNIQUE` | MD5 error hash (file + line + message) |
| `severity` | `VARCHAR(20)` | `VARCHAR(20)` | Severity level (`CRITICAL`, `ERROR`, `WARNING`, `INFO`, `DEBUG`) |
| `error_class` | `VARCHAR(150)` | `VARCHAR(150)` | Exception class name (e.g., `PDOException`, `RuntimeException`) |
| `previous_class`| `VARCHAR(150) NULL` | `VARCHAR(150) NULL` | Chained root-cause class (`$e->getPrevious()`) |
| `message` | `TEXT` | `TEXT` | Error message |
| `file` | `VARCHAR(255)` | `VARCHAR(255)` | Normalized relative source file path |
| `line` | `INT` | `INT` | Error line number |
| `method` | `VARCHAR(10) NULL` | `VARCHAR(10) NULL` | HTTP request method (`GET`, `POST`, `CLI`, etc.) |
| `uri` | `VARCHAR(255) NULL` | `VARCHAR(255) NULL` | Route/URI where the incident occurred |
| `user_name` | `VARCHAR(100) NULL` | `VARCHAR(100) NULL` | Authenticated user name or identifier |
| `trace` | `LONGTEXT` | `TEXT` | Human-readable stack trace |
| `payload` | `JSON` | `TEXT` | Full sanitized JSON payload (GET, POST, SERVER, etc.) |
| `created_at` | `DATETIME` | `DATETIME` | First occurrence timestamp |
| `updated_at` | `DATETIME` | `DATETIME` | Latest recurrence timestamp |
| `incidents` | `INT DEFAULT 1` | `INT DEFAULT 1` | Automatic occurrence counter |

**Automatically Created Indexes:**
* `idx_app_name`: Filter by application or microservice.
* `idx_severity`: Filter by severity in dashboards and reports.
* `idx_error_class`: Group and count by exception type.
* `idx_updated_at`: Sort recent incidents.
* `idx_incidents`: Quickly identify the most frequent failures.

### Useful Analytical Queries

```sql
-- Top 10 most frequent errors
SELECT error_class, message, file, line, incidents, updated_at
FROM error_tracker
ORDER BY incidents DESC
LIMIT 10;

-- Critical incidents in the last 24 hours
SELECT id, error_class, message, uri, incidents, updated_at
FROM error_tracker
WHERE severity = 'CRITICAL' AND updated_at >= NOW() - INTERVAL 1 DAY
ORDER BY updated_at DESC;

-- Errors grouped by route/endpoint
SELECT method, uri, COUNT(*) as unique_errors, SUM(incidents) as total_occurrences
FROM error_tracker
WHERE uri IS NOT NULL
GROUP BY method, uri
ORDER BY total_occurrences DESC;
```

---

## 2. WebhookHandler (Slack / Discord / Teams / Generic)

Sends structured card/embed notifications directly to ChatOps channels.

### Slack Example:
```php
use HeliomarPM\ErrorTracker\Handlers\WebhookHandler;
use HeliomarPM\ErrorTracker\Severity;

$handler = new WebhookHandler(
    webhookUrl: 'https://hooks.slack.com/services/...',
    notifySeverities: [Severity::CRITICAL, Severity::WARNING],
    format: 'slack',
    timeoutSeconds: 3
);

$tracker->addHandler($handler);
```

### Discord Example:
```php
$handler = new WebhookHandler(
    webhookUrl: 'https://discord.com/api/webhooks/...',
    format: 'discord'
);

$tracker->addHandler($handler);
```

---

## 3. GitHubIssueHandler

Automatically opens GitHub Issues in your team's repository with standardized titles, severity labels (`bug`, `automated-report`, `severity:critical` / `severity:warning`), sanitized payload, and collapsible Markdown stack trace.

### How to Obtain an Access Token (PAT)

1. **Recommended (Fine-grained Personal Access Token):**
   * Go to **GitHub > Settings > Developer Settings > Personal Access Tokens > [Fine-grained tokens](https://github.com/settings/tokens?type=beta)**.
   * Choose a descriptive name (e.g., `ErrorTracker - MyApp Production`) and select the target repository.
   * Under **Repository permissions**, set **Issues:** `Read and write`.
   * Click **Generate token** and store the generated value (starts with `github_pat_...`).

2. **Alternative (Classic Tokens):**
   * Go to **Personal access tokens > [Tokens (classic)](https://github.com/settings/tokens)** and select the **`repo`** (private) or **`public_repo`** (public) scope.

> [!CAUTION]
> **Security:** Never commit tokens to source control! Always load them from environment variables (`$_ENV['GITHUB_TOKEN']` or `getenv('GITHUB_TOKEN')`) or your hosting provider's secret manager.

### Configuration Parameters

| Parameter | Type | Default | Description |
| :--- | :--- | :--- | :--- |
| `token` | `string` | *(required)* | GitHub Personal Access Token (PAT) with write access to issues. |
| `repository` | `string` | *(required)* | Repository in `owner/repo` or `org/repo` format. |
| `application` | `string` | `'ErrorTracker'` | Friendly service or app name used in the issue title prefix. |
| `notifySeverities` | `?array<Severity>` | `[CRITICAL, WARNING]` | Severity levels that open issues. `null` notifies all levels. |
| `timeoutSeconds` | `int` | `3` | cURL HTTP timeout in seconds (avoids blocking the user response). |
| `deduplicateOpenIssues` | `bool` | `true` | If `true`, looks up an open issue with the same hash and posts a recurrence comment. |
| `bodyFormatter` | `?callable` | `null` | Custom closure `callable(ErrorContext $context): string` to format the Markdown body. |
| `bodyTemplateOrPath` | `?string` | `null` | Custom template file path or string for the issue body. |
| `commentTemplateOrPath` | `?string` | `null` | Custom template file path or string for the recurrence comment. |

### Example A: Essential Production Setup
```php
use HeliomarPM\ErrorTracker\Handlers\GitHubIssueHandler;
use HeliomarPM\ErrorTracker\Severity;

$github = new GitHubIssueHandler(
    token: $_ENV['GITHUB_TOKEN'],
    repository: 'my-company/my-system',
    application: 'Checkout API (Prod)',
    notifySeverities: [Severity::CRITICAL, Severity::WARNING],
    timeoutSeconds: 3,
    deduplicateOpenIssues: true
);

$tracker->addHandler($github);
```

### Example B: Critical Failures Only (Zero Backlog Noise)
```php
$github = new GitHubIssueHandler(
    token: $_ENV['GITHUB_TOKEN'],
    repository: 'my-company/my-system',
    notifySeverities: [Severity::CRITICAL] // Ignores Warnings, Notices, and Deprecations
);
```

### Example C: Smart Deduplication with Automatic Recurrence Comments
With `deduplicateOpenIssues: true` (enabled by default):
1. **First Occurrence:** Creates a new issue with the unique error hash in the footer (`*Error ID: eba887...*`).
2. **Subsequent Occurrences:** While the issue remains **open**, identical failures do not spawn duplicate issues. ErrorTracker appends a timestamped recurrence comment:
   ```markdown
   🔄 **Recurrence Detected** at 2026-10-25 17:30:00

   The incident was intercepted again by the application.
   - **Severity:** `CRITICAL`
   - **Message:** `SQLSTATE[HY000] [2002] Connection refused`
   - **File:** `src/Database/Connection.php:28`
   - **Hash ID:** `eba8872610b3e3188d4da1c5c714cdcf`
   ```
3. **Resolution:** Once the team closes the issue on GitHub, a future regression opens a new issue normally.

### Example D: Custom Markdown via `bodyFormatter`
```php
use HeliomarPM\ErrorTracker\ErrorContext;
use HeliomarPM\ErrorTracker\Handlers\GitHubIssueHandler;

$github = new GitHubIssueHandler(
    token: $_ENV['GITHUB_TOKEN'],
    repository: 'my-company/my-system',
    application: 'Sales API',
    bodyFormatter: function (ErrorContext $context): string {
        return <<<MARKDOWN
        ### 🚨 Incident Detected on {$context->serverName}

        - **Message:** `{$context->message}`
        - **Origin:** `{$context->relativeFile}:{$context->line}`
        - **Route:** `{$context->requestMethod} {$context->requestUri}`
        - **User:** {$context->userName}
        - **Hash:** `{$context->hash}`

        #### 📋 Investigation Checklist
        - [ ] Check logs in Grafana/Loki
        - [ ] Reproduce the payload locally
        - [ ] Open a Pull Request with a regression test

        #### 🔍 Stack Trace
        <details>
        <summary>Expand Stack Trace</summary>

        ```php
        {$context->trace}
        ```
        </details>

        /cc @on-call-team @tech-lead
        MARKDOWN;
    }
);
```

---

## 4. EmailHandler

Sends alert emails formatted as **responsive HTML** or **plain text** with **authenticated SMTP support (`SmtpTransport` over SSL 465 or TLS/STARTTLS 587)**, automatic fallback to PHP's native `mail()` (with envelope sender `-f`), and `multipart/alternative` delivery (text + HTML).

```php
use HeliomarPM\ErrorTracker\Handlers\EmailHandler;
use HeliomarPM\ErrorTracker\Severity;
use HeliomarPM\ErrorTracker\Transports\SmtpTransport;

$handler = new EmailHandler(
    to: 'devops@example.com',
    from: 'alerts@example.com',
    notifySeverities: [Severity::CRITICAL],
    format: 'html', // or 'text'
    subjectTemplate: '🚨 [{{severity}}] System Failure: {{message}}',
    smtpTransport: new SmtpTransport(
        host: 'smtp.yourprovider.com',
        port: 465,
        username: 'alerts@example.com',
        password: $_ENV['SMTP_PASS'],
        secure: 'ssl' // 'ssl', 'tls', or 'none'
    ),
    multipart: true
);

$tracker->addHandler($handler);
```

---

## 5. FilelogHandler

Writes structured logs to disk with automatic daily rotation per severity and exclusive file locking (`LOCK_EX`).
By default, it uses the `filelog.tpl` template, producing clean diagnostic headers (error type, chained root cause, user, memory usage, hash, and simplified stack trace).

* `notifySeverities`: Severity levels persisted to disk (e.g., `[Severity::CRITICAL, Severity::WARNING]`). If omitted or `null`, all severities are logged.
* `maxFiles`: Maximum number of daily log files retained per severity (`0` = unlimited, default). Older `{$severity}_YYYYMMDD.{$extension}` files are pruned automatically.
* `extension`: File extension used for rotated files (default: `'log'`; use `'jsonl'` with `JsonFormatter` for NDJSON).

```php
use HeliomarPM\ErrorTracker\Handlers\FilelogHandler;
use HeliomarPM\ErrorTracker\Severity;

// Persist only critical failures and warnings, keeping the last 14 daily files per severity
$handler = new FilelogHandler(
    logDirectory: __DIR__ . '/storage/logs',
    notifySeverities: [Severity::CRITICAL, Severity::WARNING],
    maxFiles: 14
);
$tracker->addHandler($handler);
```

You can also provide a custom template:
```php
$handler = new FilelogHandler(
    logDirectory: __DIR__ . '/storage/logs',
    templateOrPath: __DIR__ . '/templates/custom_log.tpl'
);
```

---

## 6. StreamHandler & JsonFormatter (Docker / Kubernetes / NDJSON)

Writes structured single-line JSON (NDJSON / JSON Lines) to any PHP stream (`php://stderr`, `php://stdout`, open resource) or single file (e.g., `storage/logs/errors.jsonl`) — ideal for Docker, Kubernetes, CloudWatch, Grafana Loki, and Datadog.

```php
use HeliomarPM\ErrorTracker\Formatters\JsonFormatter;
use HeliomarPM\ErrorTracker\Handlers\StreamHandler;
use HeliomarPM\ErrorTracker\Severity;

$tracker->addHandler(new StreamHandler(
    stream: 'php://stderr',
    notifySeverities: [Severity::WARNING, Severity::CRITICAL],
    formatter: new JsonFormatter(
        includeTrace: true,
        includePayload: true,
        includeBreadcrumbs: true
    )
));
```

You can also pair `JsonFormatter` with `FilelogHandler` using `extension: 'jsonl'` for daily rotated NDJSON files:

```php
use HeliomarPM\ErrorTracker\Formatters\JsonFormatter;
use HeliomarPM\ErrorTracker\Handlers\FilelogHandler;

$tracker->addHandler(new FilelogHandler(
    logDirectory: __DIR__ . '/storage/logs',
    formatter: new JsonFormatter(),
    maxFiles: 14,
    extension: 'jsonl'
));
```

---

## 7. PsrLoggerHandler (Monolog / Laravel / Symfony Bridge)

Forwards captured incidents (with sanitized payload, hash, breadcrumbs, and stack trace) to any existing `Psr\Log\LoggerInterface` — ideal for plugging ErrorTracker into Laravel or Symfony apps that already use Monolog.

```php
use HeliomarPM\ErrorTracker\Handlers\PsrLoggerHandler;
use HeliomarPM\ErrorTracker\Severity;

$tracker->addHandler(new PsrLoggerHandler(
    logger: $monologLogger,
    notifySeverities: [Severity::WARNING, Severity::CRITICAL],
    includePayload: true,
    includeBreadcrumbs: true
));
```

---

## 8. InMemoryHandler (Automated Testing)

Stores captured `ErrorContext` instances in memory so you can assert against errors in unit or integration tests without touching disk or network.

```php
use HeliomarPM\ErrorTracker\Handlers\InMemoryHandler;
use HeliomarPM\ErrorTracker\Severity;

$memory = new InMemoryHandler();
$tracker->addHandler($memory);

// Run application code...

assert($memory->count() === 1);
assert($memory->hasRecordWithMessage('Payment declined', Severity::CRITICAL));
$last = $memory->getLastRecord();
$memory->clear();
```

---

## 9. Creating a Custom Handler

Implement `HandlerInterface` (or extend `HeliomarPM\ErrorTracker\Handlers\AbstractHandler` to reuse `shouldReport()` and `renderer()`):

```php
namespace App\ErrorHandlers;

use HeliomarPM\ErrorTracker\Contracts\HandlerInterface;
use HeliomarPM\ErrorTracker\ErrorContext;

class TelegramHandler implements HandlerInterface
{
    public function report(ErrorContext $context): void
    {
        $payload = [
            'chat_id' => '-100123456789',
            'text' => "🚨 [{$context->severity->name}] {$context->message}\nFile: {$context->file}:{$context->line}",
        ];
        // HTTP dispatch...
    }
}
```

---

## 🔗 See Also

* [Templates & Customization Guide](./TEMPLATES.md)
* [Main README](../README.md)
* [Contributing Guide](./CONTRIBUTING.md)
