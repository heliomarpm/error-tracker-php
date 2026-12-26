<p>🇺🇸 <a href="HANDLERS.md">English</a> | 🇧🇷 Português</p>

# Guia de Handlers (Canais de Alerta e Persistência)

O **HeliomarPM ErrorTracker** utiliza a arquitetura baseada no padrão *Strategy / Observer*. Cada canal de notificação implementa a interface `HeliomarPM\ErrorTracker\Contracts\HandlerInterface`.

---

## 1. DatabaseHandler (MySQL / MariaDB / SQLite)

Persiste os incidentes em banco de dados relacional e gerencia contadores de reincidência automaticamente (`incidents = incidents + 1` e `updated_at`).

### Inicialização com MySQL:
```php
use HeliomarPM\ErrorTracker\Handlers\DatabaseHandler;

$pdo = new PDO("mysql:host=localhost;dbname=meu_banco;charset=utf8mb4", "root", "senha");
$handler = new DatabaseHandler($pdo, tableName: 'error_tracker', autoCreate: true);

$tracker->addHandler($handler);
```

### Inicialização com SQLite:
```php
$pdo = new PDO("sqlite:" . __DIR__ . "/storage/errors.sqlite");
$handler = new DatabaseHandler($pdo, tableName: 'error_tracker', autoCreate: true);

$tracker->addHandler($handler);
```

* `autoCreate = true`: Cria a tabela e índices automaticamente na primeira execução se ainda não existirem.
* `notifySeverities`: Array com os níveis de severidade aceitos (ex: `[Severity::CRITICAL, Severity::WARNING]`). Se omitido ou `null`, persiste todos os incidentes.

> **Nota:** O usuário autenticado é configurado de forma centralizada e elegante no `ErrorTracker` (via `userResolver` ou `userName`) e propagado automaticamente no `ErrorContext` para o banco de dados.

```php
// Exemplo: persistir apenas avisos e falhas críticas
$handler = new DatabaseHandler(
    pdo: $pdo,
    notifySeverities: [Severity::CRITICAL, Severity::WARNING]
);
```

### Estrutura da Tabela e Índices

O handler armazena dados estruturados para permitir agregações analíticas velozes sem depender de parsing de JSON:

| Coluna | Tipo (MySQL) | Tipo (SQLite) | Descrição |
| :--- | :--- | :--- | :--- |
| `id` | `BIGINT AUTO_INCREMENT` | `INTEGER PRIMARY KEY` | Identificador único sequencial |
| `app_name` | `VARCHAR(100) NULL` | `VARCHAR(100) NULL` | Nome da aplicação ou microsserviço |
| `hash` | `VARCHAR(32) UNIQUE` | `VARCHAR(32) UNIQUE` | Hash MD5 do erro (arquivo + linha + mensagem) |
| `severity` | `VARCHAR(20)` | `VARCHAR(20)` | Nível de severidade (`CRITICAL`, `ERROR`, `WARNING`, `INFO`, `DEBUG`) |
| `error_class` | `VARCHAR(150)` | `VARCHAR(150)` | Nome da classe da exceção (ex: `PDOException`, `RuntimeException`) |
| `previous_class`| `VARCHAR(150) NULL` | `VARCHAR(150) NULL` | Classe da causa raiz encadeada (`$e->getPrevious()`) |
| `message` | `TEXT` | `TEXT` | Mensagem do erro |
| `file` | `VARCHAR(255)` | `VARCHAR(255)` | Caminho relativo limpo do arquivo gerador |
| `line` | `INT` | `INT` | Linha do erro |
| `method` | `VARCHAR(10) NULL` | `VARCHAR(10) NULL` | Método HTTP da requisição (`GET`, `POST`, `CLI`, etc.) |
| `uri` | `VARCHAR(255) NULL` | `VARCHAR(255) NULL` | Rota/URI onde ocorreu o incidente |
| `user_name` | `VARCHAR(100) NULL` | `VARCHAR(100) NULL` | Nome ou identificador do usuário autenticado no contexto |
| `trace` | `LONGTEXT` | `TEXT` | Rastreamento de pilha (Stack Trace) legível |
| `payload` | `JSON` | `TEXT` | Payload sanitizado completo em JSON (GET, POST, SERVER, etc.) |
| `created_at` | `DATETIME` | `DATETIME` | Data e hora do primeiro disparo |
| `updated_at` | `DATETIME` | `DATETIME` | Data e hora da última reincidência |
| `incidents` | `INT DEFAULT 1` | `INT DEFAULT 1` | Contador automático de ocorrências |

**Índices de Alta Performance Criados Automaticamente:**
* `idx_app_name`: Filtro por aplicação ou microsserviço.
* `idx_severity`: Filtro por criticidade em painéis e relatórios.
* `idx_error_class`: Agrupamento e contagem por tipo de exceção.
* `idx_updated_at`: Ordenação de incidentes recentes.
* `idx_incidents`: Identificação rápida dos gargalos mais reincidentes.

### Consultas Analíticas Úteis

```sql
-- Top 10 erros mais reincidentes
SELECT error_class, message, file, line, incidents, updated_at
FROM error_tracker
ORDER BY incidents DESC
LIMIT 10;

-- Incidentes críticos nas últimas 24 horas
SELECT id, error_class, message, uri, incidents, updated_at
FROM error_tracker
WHERE severity = 'CRITICAL' AND updated_at >= NOW() - INTERVAL 1 DAY
ORDER BY updated_at DESC;

-- Erros agrupados por rota/endpoint da aplicação
SELECT method, uri, COUNT(*) as unique_errors, SUM(incidents) as total_occurrences
FROM error_tracker
WHERE uri IS NOT NULL
GROUP BY method, uri
ORDER BY total_occurrences DESC;
```

---

## 2. WebhookHandler (Slack / Discord / Teams / Genérico)

Envia notificações estruturadas com cards/embeds diretamente para canais de ChatOps.

### Exemplo para Slack:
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

### Exemplo para Discord:
```php
$handler = new WebhookHandler(
    webhookUrl: 'https://discord.com/api/webhooks/...',
    format: 'discord'
);

$tracker->addHandler($handler);
```

---

## 3. GitHubIssueHandler

Abre issues automaticamente no repositório GitHub da equipe com títulos formatados, tags de severidade (`bug`, `automated-report`, `severity:critical` / `severity:warning`), payload sanitizado e stack trace recolhível em Markdown.

### Como Obter o Token de Acesso (PAT)

1. **Recomendado (Fine-grained Personal Access Token):**
   * Acesse **GitHub > Settings > Developer Settings > Personal Access Tokens > [Fine-grained tokens](https://github.com/settings/tokens?type=beta)**.
   * Defina um nome amigável (ex: `ErrorTracker - MeuApp Produção`) e selecione o repositório de destino.
   * Em **Repository permissions**, configure **Issues:** `Read and write`.
   * Clique em **Generate token** e guarde o valor gerado (iniciado em `github_pat_...`).

2. **Alternativo (Tokens Classic):**
   * Acesse **Personal access tokens > [Tokens (classic)](https://github.com/settings/tokens)** e selecione o escopo **`repo`** (privados) ou **`public_repo`** (públicos).

> [!CAUTION]
> **Segurança:** Nunca comite tokens no código-fonte! Carregue-os sempre de variáveis de ambiente (`$_ENV['GITHUB_TOKEN']` ou `getenv('GITHUB_TOKEN')`) ou do gerenciador de segredos da sua hospedagem.

### Parâmetros de Configuração

| Parâmetro | Tipo | Padrão | Descrição |
| :--- | :--- | :--- | :--- |
| `token` | `string` | *(obrigatório)* | Personal Access Token (PAT) do GitHub com permissão de escrita em issues. |
| `repository` | `string` | *(obrigatório)* | Repositório no formato `usuario/repo` ou `organizacao/repo`. |
| `application` | `string` | `'ErrorTracker'` | Nome amigável do serviço ou ambiente para o prefixo do título da issue. |
| `notifySeverities` | `?array<Severity>` | `[CRITICAL, WARNING]` | Níveis que disparam abertura de issue. Se `null`, notifica todas. |
| `timeoutSeconds` | `int` | `3` | Timeout em segundos da requisição HTTP cURL (não bloqueia a resposta do usuário). |
| `deduplicateOpenIssues` | `bool` | `true` | Se `true`, busca issue aberta com o mesmo hash e insere comentário de reincidência. |
| `bodyFormatter` | `?callable` | `null` | Closure customizada `callable(ErrorContext $context): string` para formatar o corpo em Markdown. |
| `bodyTemplateOrPath` | `?string` | `null` | Caminho de arquivo ou string de template customizado para o corpo da issue. |
| `commentTemplateOrPath` | `?string` | `null` | Caminho de arquivo ou string de template customizado para o comentário de reincidência. |

### Exemplo A: Configuração Essencial para Produção
```php
use HeliomarPM\ErrorTracker\Handlers\GitHubIssueHandler;
use HeliomarPM\ErrorTracker\Severity;

$github = new GitHubIssueHandler(
    token: $_ENV['GITHUB_TOKEN'],
    repository: 'minha-empresa/meu-sistema',
    application: 'Checkout API (Prod)',
    notifySeverities: [Severity::CRITICAL, Severity::WARNING],
    timeoutSeconds: 3,
    deduplicateOpenIssues: true
);

$tracker->addHandler($github);
```

### Exemplo B: Apenas Falhas Críticas (Zero Ruído no Backlog)
```php
$github = new GitHubIssueHandler(
    token: $_ENV['GITHUB_TOKEN'],
    repository: 'minha-empresa/meu-sistema',
    notifySeverities: [Severity::CRITICAL] // Ignora Warnings, Notices e Deprecations
);
```

### Exemplo C: Deduplicação Inteligente com Reincidência Automática
Com `deduplicateOpenIssues: true` (ativado por padrão):
1. **Primeira Ocorrência:** O handler cria uma nova issue com o hash exclusivo do erro no rodapé (`*ID do Erro: eba887...*`).
2. **Ocorrências Seguintes:** Enquanto a issue permanecer **aberta**, novas falhas idênticas não geram spam de issues. O ErrorTracker insere um comentário de reincidência com timestamp:
   ```markdown
   🔄 **Reincidência Detectada** em 2026-10-25 17:30:00

   O incidente voltou a ser interceptado pela aplicação.
   - **Severidade:** `CRITICAL`
   - **Mensagem:** `SQLSTATE[HY000] [2002] Connection refused`
   - **Arquivo:** `src/Database/Connection.php:28`
   - **Hash ID:** `eba8872610b3e3188d4da1c5c714cdcf`
   ```
3. **Resolução:** Quando o time fecha a issue no GitHub, caso o bug volte a acontecer no futuro, uma nova issue é aberta normalmente.

### Exemplo D: Markdown Customizado via `bodyFormatter`
```php
use HeliomarPM\ErrorTracker\ErrorContext;
use HeliomarPM\ErrorTracker\Handlers\GitHubIssueHandler;

$github = new GitHubIssueHandler(
    token: $_ENV['GITHUB_TOKEN'],
    repository: 'minha-empresa/meu-sistema',
    application: 'API Vendas',
    bodyFormatter: function (ErrorContext $context): string {
        return <<<MARKDOWN
        ### 🚨 Incidente Detectado em {$context->serverName}

        - **Mensagem:** `{$context->message}`
        - **Origem:** `{$context->relativeFile}:{$context->line}`
        - **Rota:** `{$context->requestMethod} {$context->requestUri}`
        - **Usuário:** {$context->userName}
        - **Hash:** `{$context->hash}`

        #### 📋 Checklist de Investigação
        - [ ] Validar logs no Grafana/Loki
        - [ ] Reproduzir o payload em ambiente local
        - [ ] Criar Pull Request com teste de regressão

        #### 🔍 Rastreamento Técnico
        <details>
        <summary>Expandir Stack Trace</summary>

        ```php
        {$context->trace}
        ```
        </details>

        /cc @time-sustentacao @tech-lead
        MARKDOWN;
    }
);
```

---

## 4. EmailHandler

Dispara e-mails de alerta formatados em **HTML responsivo** ou **Texto Puro** com suporte a **SMTP autenticado (`SmtpTransport` via SSL 465 ou TLS/STARTTLS 587)**, fallback automático para a função nativa `mail()` (com envelope sender `-f`) e envio `multipart/alternative` (versão texto + HTML).

```php
use HeliomarPM\ErrorTracker\Handlers\EmailHandler;
use HeliomarPM\ErrorTracker\Severity;
use HeliomarPM\ErrorTracker\Transports\SmtpTransport;

$handler = new EmailHandler(
    to: 'devops@empresa.com',
    from: 'alertas@empresa.com',
    notifySeverities: [Severity::CRITICAL],
    format: 'html', // ou 'text'
    subjectTemplate: '🚨 [{{severity}}] Falha no Sistema: {{message}}',
    smtpTransport: new SmtpTransport(
        host: 'smtp.seuprovedor.com',
        port: 465,
        username: 'alertas@empresa.com',
        password: $_ENV['SMTP_PASS'],
        secure: 'ssl' // 'ssl', 'tls' ou 'none'
    ),
    multipart: true
);

$tracker->addHandler($handler);
```

---

## 5. FilelogHandler

Grava logs estruturados em disco com rotação diária automática por severidade e bloqueio exclusivo concorrente (`LOCK_EX`).
Por padrão, utiliza o template `filelog.tpl`, gerando cabeçalhos de diagnóstico limpos (tipo de erro, causa raiz encadeada, usuário, memória, hash e stack trace simplificado).

* `notifySeverities`: Níveis gravados em disco (ex: `[Severity::CRITICAL, Severity::WARNING]`). Se omitido ou `null`, grava todas as severidades.
* `maxFiles`: Quantidade máxima de arquivos diários mantidos por severidade (`0` = ilimitado, padrão). Arquivos `{$severity}_YYYYMMDD.{$extension}` mais antigos são removidos automaticamente.
* `extension`: Extensão dos arquivos rotacionados (padrão: `'log'`; use `'jsonl'` com `JsonFormatter` para NDJSON).

```php
use HeliomarPM\ErrorTracker\Handlers\FilelogHandler;
use HeliomarPM\ErrorTracker\Severity;

// Gravar apenas falhas críticas e avisos, mantendo os últimos 14 arquivos diários por severidade
$handler = new FilelogHandler(
    logDirectory: __DIR__ . '/storage/logs',
    notifySeverities: [Severity::CRITICAL, Severity::WARNING],
    maxFiles: 14
);
$tracker->addHandler($handler);
```

Você também pode fornecer um template customizado:
```php
$handler = new FilelogHandler(
    logDirectory: __DIR__ . '/storage/logs',
    templateOrPath: __DIR__ . '/templates/custom_log.tpl'
);
```

---

## 6. StreamHandler & JsonFormatter (Docker / Kubernetes / NDJSON)

Envia JSON estruturado em linha única (NDJSON / JSON Lines) para qualquer stream PHP (`php://stderr`, `php://stdout`, resource aberto) ou arquivo único (ex.: `storage/logs/errors.jsonl`) — ideal para Docker, Kubernetes, CloudWatch, Grafana Loki e Datadog.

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

Você também pode combinar `JsonFormatter` com `FilelogHandler` usando `extension: 'jsonl'` para arquivos NDJSON rotacionados por dia:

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

## 7. PsrLoggerHandler (Ponte Monolog / Laravel / Symfony)

Encaminha incidentes capturados (com payload sanitizado, hash, breadcrumbs e stack trace) para qualquer `Psr\Log\LoggerInterface` existente — ideal para integrar o ErrorTracker em aplicações Laravel ou Symfony que já utilizam Monolog.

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

## 8. InMemoryHandler (Testes Automatizados)

Armazena instâncias de `ErrorContext` em memória para facilitar asserções em testes unitários ou de integração sem depender de disco ou rede.

```php
use HeliomarPM\ErrorTracker\Handlers\InMemoryHandler;
use HeliomarPM\ErrorTracker\Severity;

$memory = new InMemoryHandler();
$tracker->addHandler($memory);

// Execute o código da aplicação...

assert($memory->count() === 1);
assert($memory->hasRecordWithMessage('Pagamento recusado', Severity::CRITICAL));
$ultimo = $memory->getLastRecord();
$memory->clear();
```

---

## 9. Criando um Handler Customizado

Implemente `HandlerInterface` (ou estenda `HeliomarPM\ErrorTracker\Handlers\AbstractHandler` para reutilizar o filtro `shouldReport()` e o motor de templates `renderer()`):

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
            'text' => "🚨 [{$context->severity->name}] {$context->message}\nArquivo: {$context->file}:{$context->line}",
        ];
        // Envio HTTP...
    }
}
```

---

## 🔗 Veja Também

* [Guia de Templates e Customização](./TEMPLATES.md)
* [README Principal](../README.pt-BR.md)
* [Guia de Contribuição](./CONTRIBUTING.md)
