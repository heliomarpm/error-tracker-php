# Guia de Templates e Customização de Mensagens

O **HeliomarPM ErrorTracker** permite que você desacople o conteúdo das mensagens das classes PHP, utilizando arquivos de templates externos ou closures formatadoras.

---

## 1. Tags Disponíveis para Interpolação

Qualquer template ou formato que utilize `TemplateRenderer` suporta as seguintes tags:

| Tag | Descrição | Exemplo |
| :--- | :--- | :--- |
| `{{timestamp}}` | Data e hora atual da ocorrência | `2026-10-25 14:30:00` |
| `{{severity}}` | Nome da severidade em maiúsculas | `CRITICAL`, `WARNING`, `NOTICE` |
| `{{severity_value}}` | Valor da severidade em minúsculas | `critical`, `warning`, `notice` |
| `{{error_title}}` | Nome da classe da exceção lançada | `RuntimeException`, `PDOException` |
| `{{message}}` / `{{error_message}}` | Mensagem do erro ou exceção | `Call to undefined method...` |
| `{{file}}` / `{{error_file}}` | Caminho do arquivo onde o erro ocorreu | `/var/www/src/Service.php` |
| `{{line}}` / `{{error_line}}` | Número da linha da ocorrência | `42` |
| `{{code}}` | Código numérico ou string da exceção | `500` |
| `{{previous_class}}` | Classe da exceção anterior / causa raiz | `PDOException` |
| `{{previous_message}}` | Mensagem da exceção anterior | `SQLSTATE[HY000] [2002] Connection refused` |
| `{{request_method}}` | Método HTTP da requisição ou `CLI` | `POST`, `GET`, `CLI` |
| `{{request_uri}}` | Rota/URI acessada ou comando executado | `/api/v1/checkout` |
| `{{app_name}}` | Nome da aplicação configurado no `ErrorTracker` | `Checkout API` |
| `{{environment}}` | Ambiente de execução (`production`, `staging`, `development`, etc.) | `production` |
| `{{server_name}}` | Hostname do servidor ou nome do host | `production-web-01` |
| `{{php_version}}` | Versão do runtime PHP | `8.4.11` |
| `{{memory_usage}}` | Pico de memória alocada no script | `18.45 MB` |
| `{{user}}` / `{{usuario_nome}}` | Nome do usuário autenticado no contexto | `Carlos Dev` ou `Anônimo / Não autenticado` |
| `{{client_ip}}` | Endereço IP do cliente (`REMOTE_ADDR`) | `203.0.113.195` |
| `{{referer}}` | URL de origem (`HTTP_REFERER`), quando presente | `https://app.example.com/checkout` |
| `{{sql}}` | Consulta SQL associada ao incidente (via `context['sql']`) | `SELECT * FROM pedidos WHERE id = :id` |
| `{{sql_params}}` | Parâmetros da consulta SQL (via `context['sql_params']`) | `{"id": 10}` |
| `{{breadcrumbs}}` | Rastro de eventos intermediários anexados em `WARNING`/`CRITICAL` | `[2026-12-25 22:00:00] [INFO] (checkout) Cart validated` |
| `{{trace}}` / `{{stack_trace}}` | Stack trace formatado legível com paths relativos e chamadas | `src/Order.php(42)\n    at src/Controller.php(15): Checkout->process()` |
| `{{compact_trace}}` | Stack trace compacto apenas com arquivo e linha | `src/Order.php(42)\n    at src/Controller.php(15)` |
| `{{detailed_trace}}` | Stack trace detalhado com chamada de método/função | `src/Order.php(42)\n    at src/Controller.php(15): Checkout->process()` |
| `{{raw_trace}}` | Stack trace nativo do PHP (`getTraceAsString`) | `#0 /var/www/...` |
| `{{relative_file}}` / `{{error_file}}` | Caminho do arquivo relativo à raiz do projeto | `src/Services/OrderService.php` |
| `{{payload}}` | Dados de request sanitizados em JSON | `{"post":{"user":"admin"...}}` |
| `{{hash}}` | Assinatura única (MD5) do erro | `eba8872610b3e3188d4da1c5c714cdcf` |
| `{{is_exception}}` | Retorna `1` se o evento foi originado por uma exceção lançada, ou vazio | `1` |
| `{{is_message}}` | Retorna `1` se foi disparado por chamada de log manual (`info()`, `notice()`, etc.) | `1` |
| `{{has_trace}}` | Retorna `1` se houver rastreamento de pilha (stack trace) real disponível | `1` |

---

## 2. Blocos Condicionais (`<!-- IF_COND -->...<!-- /IF_COND -->`)

Você pode ocultar linhas e seções inteiras de forma inteligente quando um dado não estiver disponível ou de acordo com a natureza do evento (exceção vs log simples), evitando ruídos e linhas vazias:

```text
<!-- IF_EXCEPTION -->
[{{timestamp}}] [{{severity}}] {{error_title}}: {{message}}
<!-- /IF_EXCEPTION -->
<!-- IF_MESSAGE_ONLY -->
[{{timestamp}}] [{{severity}}] {{message}}
<!-- /IF_MESSAGE_ONLY -->
<!-- IF_ORIGIN -->
Origem:       {{error_file}}:{{error_line}}
<!-- /IF_ORIGIN -->
<!-- IF_PREVIOUS -->
Causa Raiz:   {{previous_class}}: {{previous_message}}
<!-- /IF_PREVIOUS -->
<!-- IF_USER -->
Usuário:      {{usuario_nome}}
<!-- /IF_USER -->
<!-- IF_TRACE -->
Stack Trace:
{{trace}}
<!-- /IF_TRACE -->
```

* **`<!-- IF_EXCEPTION -->`**: Exibido apenas se o evento decorre de uma exceção real capturada (`throw new Exception()`, erro fatal, unhandled).
* **`<!-- IF_MESSAGE_ONLY -->`**: Exibido quando a chamada decorre de registro manual no logger (ex: `$tracker->info(...)`), omitindo títulos genéricos como `ErrorException`.
* **`<!-- IF_TRACE -->`**: Exibido apenas se for uma exceção com stack trace disponível, evitando dezenas de linhas de rastreamento desnecessárias em logs do dia a dia.
* **`<!-- IF_ORIGIN -->`**: Exibido apenas se o arquivo e linha de origem estiverem disponíveis (ignora frames internos do logger e aponta diretamente para o código da sua aplicação).
* **`<!-- IF_PREVIOUS -->`**: Exibido apenas se houver uma exceção encadeada (`$e->getPrevious()`). Se o erro não tiver causa anterior, todo o bloco é removido sem deixar linhas em branco.
* **`<!-- IF_USER -->`**: Exibido apenas quando houver usuário autenticado no contexto (`$context->userName`).
* **`<!-- IF_SQL -->` / `<!-- IF_SQL_PARAMS -->`**: Exibidos quando houver consulta SQL (`context['sql']`) ou parâmetros SQL (`context['sql_params']`).
* **`<!-- IF_BREADCRUMBS -->`**: Exibido apenas quando houver breadcrumbs anexados ao `ErrorContext` (`WARNING` ou `CRITICAL`).
* **`<!-- IF_REFERER -->`**: Exibido quando houver URL de origem (`HTTP_REFERER`).
* **`<!-- IF_PRODUCTION -->` / `<!-- IF_STAGING -->` / `<!-- IF_DEVELOPMENT -->`**: Exibidos de acordo com o ambiente configurado (`environment`; `DEVELOPMENT` aceita também `DEV` e `LOCAL`).
* Qualquer outra tag extra passada em `$extraTags` também pode ser avaliada (ex.: `<!-- IF_MINHA_TAG -->`).

---

## 3. Usando um Template de Arquivo Customizado

### No FilelogHandler:
```php
use HeliomarPM\ErrorTracker\Handlers\FilelogHandler;

$handler = new FilelogHandler(
    logDirectory: __DIR__ . '/storage/logs',
    templateOrPath: __DIR__ . '/config/custom_filelog.tpl'
);
```

### No EmailHandler:
```php
use HeliomarPM\ErrorTracker\Handlers\EmailHandler;

$handler = new EmailHandler(
    to: 'dev@empresa.com',
    format: 'html',
    templateOrPath: __DIR__ . '/templates/alerta_customizado.html'
);
```

### No GitHubIssueHandler:
```php
use HeliomarPM\ErrorTracker\Handlers\GitHubIssueHandler;

$handler = new GitHubIssueHandler(
    token: 'ghp_meuTokenSecreto',
    repository: 'minha-empresa/meu-projeto',
    bodyTemplateOrPath: __DIR__ . '/templates/custom_issue_body.tpl',       // Template do corpo da issue
    commentTemplateOrPath: __DIR__ . '/templates/custom_issue_comment.tpl'  // Template do comentário de reincidência
);
```

> **Templates Padrão Disponíveis:**
> * `src/Templates/filelog.tpl` — logs em arquivo de texto.
> * `src/Templates/email_html.tpl` e `email_text.tpl` — alertas de e-mail.
> * `src/Templates/github_issue_body.tpl` — corpo da issue em Markdown.
> * `src/Templates/github_issue_comment.tpl` — comentário de reincidência em Markdown.

---

## 4. Usando uma Closure Formatadora Customizada

Se você deseja controle total via código PHP para formatar a mensagem:

```php
use HeliomarPM\ErrorTracker\ErrorContext;
use HeliomarPM\ErrorTracker\Handlers\FilelogHandler;

$handler = new FilelogHandler(
    logDirectory: __DIR__ . '/storage/logs',
    formatter: function (ErrorContext $context): string {
        return json_encode([
            '@timestamp' => date('c'),
            'level' => $context->severity->name,
            'err' => $context->message,
            'location' => "{$context->file}:{$context->line}",
            'fingerprint' => $context->hash,
        ]);
    }
);
```

---

## 🔗 Veja Também

* [Guia de Handlers e Canais](./HANDLERS.md)
* [README Principal](../README.md)
* [Guia de Contribuição](./CONTRIBUTING.md)
