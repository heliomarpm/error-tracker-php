# Tarefas do Projeto: HeliomarPM ErrorTracker

> **Meta:** Estabilização de código, modernização para PHP 8.2+, suíte de testes, Handlers desacoplados com templates externos, identidade visual, demo para Vercel e evolução inspirada no ecossistema PHP (PSR-3, retenção, breadcrumbs, README global)\
> **Status:** concluído | **Progresso:** 40/40 (100%) | **WIP:** 0/2 | **Atualizado em:** 2026-12-26

## Em progresso

(nenhuma)

## Bloqueadas

(nenhuma)

## Backlog

(nenhuma)

## Concluídas recentemente

- [x] **T-039 · P2 · `InMemoryHandler` (testes), `reset()` para workers longos e ponte PSR-3/Monolog** (2026-12-26)
  - Origem: `feature`
  - Arquivos: [InMemoryHandler.php](../src/Handlers/InMemoryHandler.php), [PsrLoggerHandler.php](../src/Handlers/PsrLoggerHandler.php), [ErrorTracker.php](../src/ErrorTracker.php), [RequestIdProcessor.php](../src/Processors/RequestIdProcessor.php), [InMemoryHandlerTest.php](../tests/Unit/InMemoryHandlerTest.php), [PsrLoggerHandlerTest.php](../tests/Unit/PsrLoggerHandlerTest.php), [ErrorTrackerTest.php](../tests/Unit/ErrorTrackerTest.php), [HANDLERS.md](../docs/HANDLERS.md), [HANDLERS.pt-BR.md](../docs/HANDLERS.pt-BR.md), [README.md](../README.md), [README.pt-BR.md](../README.pt-BR.md), [api.php](../demo/api.php)
  - Evidência: 140 testes e 668 asserções aprovados no PHPUnit (100%), PHPStan nível 8 com 0 erros (`21/21`), Pint aprovado, `php -l` sem erros nos 8 arquivos
  - DoD:
    - [x] Criar `InMemoryHandler` para facilitar testes de consumidores da biblioteca e previews (substituiu o handler anônimo em `demo/api.php`)
    - [x] Adicionar `ErrorTracker::reset(): void` e `RequestIdProcessor::reset(): void` para limpar estado/buffers entre jobs em Swoole, RoadRunner, FrankenPHP e workers CLI
    - [x] Criar `PsrLoggerHandler` para encaminhar incidentes a qualquer `Psr\Log\LoggerInterface` (ex: Monolog no Laravel/Symfony)
    - [x] Cobrir com 5 novos testes unitários (`InMemoryHandlerTest`, `PsrLoggerHandlerTest`, `ErrorTrackerTest`)
    - [x] Documentar em `HANDLERS.md`, `HANDLERS.pt-BR.md`, `README.md` e `README.pt-BR.md`

- [x] **T-038 · P2 · `JsonFormatter`, `StreamHandler` e `extension` no `FilelogHandler`** (2026-12-26)
  - Origem: `feature`
  - Arquivos: [JsonFormatter.php](../src/Formatters/JsonFormatter.php), [StreamHandler.php](../src/Handlers/StreamHandler.php), [FilelogHandler.php](../src/Handlers/FilelogHandler.php), [JsonFormatterTest.php](../tests/Unit/JsonFormatterTest.php), [StreamHandlerTest.php](../tests/Unit/StreamHandlerTest.php), [FilelogHandlerTest.php](../tests/Unit/FilelogHandlerTest.php), [HANDLERS.md](../docs/HANDLERS.md), [HANDLERS.pt-BR.md](../docs/HANDLERS.pt-BR.md), [README.md](../README.md), [README.pt-BR.md](../README.pt-BR.md), [index.php](../demo/index.php)
  - Evidência: 135 testes e 620 asserções aprovados no PHPUnit (100%), PHPStan nível 8 com 0 erros (`19/19`), Pint aprovado, `php -l` sem erros nos 7 arquivos
  - DoD:
    - [x] Criar `JsonFormatter` (NDJSON de linha única com flags `includeTrace`, `includePayload`, `includeBreadcrumbs`, `prettyPrint`)
    - [x] Criar `StreamHandler` para `php://stderr`, `php://stdout`, resources e arquivos locais (ex.: `.jsonl`) com `LOCK_EX` opcional
    - [x] Adicionar parâmetro opcional `extension` em `FilelogHandler` (usado em `getLogFilename()` e `pruneOldFiles()`)
    - [x] Cobrir com 7 novos testes unitários (`JsonFormatterTest`, `StreamHandlerTest` e `FilelogHandlerTest`)
    - [x] Documentar em `HANDLERS.md`, `HANDLERS.pt-BR.md`, `README.md`, `README.pt-BR.md` e `demo/index.php`

- [x] **T-037 · P2 · Breadcrumbs / Buffer condicional (`FingersCrossed`)** (2026-12-25)
  - Origem: `feature`
  - Arquivos: [ErrorContext.php](../src/ErrorContext.php), [ErrorTracker.php](../src/ErrorTracker.php), [TemplateRenderer.php](../src/Formatters/TemplateRenderer.php), [filelog.tpl](../src/Templates/filelog.tpl), [github_issue_body.tpl](../src/Templates/github_issue_body.tpl), [email_html.tpl](../src/Templates/email_html.tpl), [ErrorTrackerTest.php](../tests/Unit/ErrorTrackerTest.php), [TemplateRendererTest.php](../tests/Unit/TemplateRendererTest.php), [README.md](../README.md), [README.pt-BR.md](../README.pt-BR.md), [TEMPLATES.md](../docs/TEMPLATES.md), [api.php](../demo/api.php), [index.php](../demo/index.php)
  - Evidência: 128 testes e 580 asserções aprovados no PHPUnit (100%), PHPStan nível 8 com 0 erros (`17/17`), Pint aprovado, `php -l` sem erros nos 7 arquivos
  - DoD:
    - [x] Implementar `addBreadcrumb()`, `getBreadcrumbs()`, `clearBreadcrumbs()`, `maxBreadcrumbs` e `bufferLowSeverity` (`FingersCrossed`) com sanitização automática e anexo apenas em `WARNING`/`CRITICAL`
    - [x] Renderizar `{{breadcrumbs}}` / `<!-- IF_BREADCRUMBS -->` em `email_html.tpl`, `github_issue_body.tpl` e `filelog.tpl`
    - [x] Cobrir com 3 novos testes unitários (`ErrorTrackerTest` + `TemplateRendererTest`)
    - [x] Documentar em `README.md`, `README.pt-BR.md` e `docs/TEMPLATES.md` e atualizar `demo/api.php` e `demo/index.php`

- [x] **T-036 · P2 · Sistema de Processors plugáveis (`addProcessor`) no `ErrorTracker`** (2026-12-25)
  - Origem: `feature`
  - Arquivos: [ErrorTracker.php](../src/ErrorTracker.php), [RequestIdProcessor.php](../src/Processors/RequestIdProcessor.php), [GitReleaseProcessor.php](../src/Processors/GitReleaseProcessor.php), [ErrorTrackerTest.php](../tests/Unit/ErrorTrackerTest.php), [ProcessorsTest.php](../tests/Unit/ProcessorsTest.php), [README.md](../README.md), [README.pt-BR.md](../README.pt-BR.md), [api.php](../demo/api.php), [index.php](../demo/index.php)
  - Evidência: 125 testes e 539 asserções aprovados no PHPUnit (100%), PHPStan nível 8 com 0 erros (`17/17`), Pint aprovado, `php -l` sem erros nos 7 arquivos
  - DoD:
    - [x] Implementar `addProcessor()` e `getProcessors()` no `ErrorTracker`, executados em `try/catch` antes da sanitização e despacho
    - [x] Criar `RequestIdProcessor` e `GitReleaseProcessor` opcionais em `src/Processors/`
    - [x] Cobrir com 7 novos testes unitários (`ErrorTrackerTest` + `ProcessorsTest`)
    - [x] Documentar em `README.md` e `README.pt-BR.md` e atualizar `demo/api.php` e `demo/index.php`

- [x] **T-035 · P1 · Suporte a `#[SensitiveParameter]` (PHP 8.2+) e melhorias no `DataSanitizer`** (2026-12-25)
  - Origem: `security`
  - Arquivos: [DataSanitizer.php](../src/DataSanitizer.php), [DataSanitizerTest.php](../tests/Unit/DataSanitizerTest.php), [README.md](../README.md), [README.pt-BR.md](../README.pt-BR.md), [index.php](../demo/index.php)
  - Evidência: 118 testes e 509 asserções aprovados no PHPUnit (100%), PHPStan nível 8 com 0 erros (`15/15`), Pint aprovado (`src/DataSanitizer.php` e `tests/Unit/DataSanitizerTest.php`), `php -l` sem erros; documentação atualizada nos READMEs e no `Playground LGPD` da demo
  - DoD:
    - [x] Detectar propriedades/parâmetros marcados com `#[SensitiveParameter]` e instâncias `SensitiveParameterValue` mantendo compatibilidade com PHP 8.1 (`class_exists('SensitiveParameter')`)
    - [x] Sanitizar objetos (`stdClass`, DTOs, `JsonSerializable`, `Stringable` com `#[SensitiveParameter]`) com proteção contra ciclos (`[CIRCULAR_REFERENCE]`) e cache estático de reflexão
    - [x] Cobrir com 4 novos testes unitários em `tests/Unit/DataSanitizerTest.php`
    - [x] Documentar em `README.md`, `README.pt-BR.md` e `demo/index.php`

- [x] **T-034 · P1 · Adicionar política de retenção (`$maxFiles`) no `FilelogHandler`** (2026-12-25)
  - Origem: `feature`
  - Arquivos: [FilelogHandler.php](../src/Handlers/FilelogHandler.php), [FilelogHandlerTest.php](../tests/Unit/FilelogHandlerTest.php), [HANDLERS.md](../docs/HANDLERS.md), [HANDLERS.pt-BR.md](../docs/HANDLERS.pt-BR.md)
  - Evidência: 114 testes e 498 asserções aprovados no PHPUnit (100%), PHPStan nível 8 com 0 erros (`15/15`), Pint aprovado (`src/Handlers/FilelogHandler.php` e `tests/Unit/FilelogHandlerTest.php`), `php -l` sem erros
  - DoD:
    - [x] Adicionar parâmetro opcional `int $maxFiles = 0` (`0` = ilimitado, retrocompatível) em `FilelogHandler::__construct()`
    - [x] Remover arquivos `{$severity}_YYYYMMDD.log` excedentes mantendo apenas os `$maxFiles` mais recentes (sem tocar em outras severidades ou nomes customizados, com cache por `severidade_YYYYMMDD`)
    - [x] Cobrir com 3 novos testes unitários em `tests/Unit/FilelogHandlerTest.php`
    - [x] Documentar `maxFiles` em `docs/HANDLERS.md` e `docs/HANDLERS.pt-BR.md`

- [x] **T-033 · P1 · Completar conformidade PSR-3 (`provide` + interpolação `{placeholder}`)** (2026-12-25)
  - Origem: `psr-3`
  - Arquivos: [composer.json](../composer.json), [ErrorTracker.php](../src/ErrorTracker.php), [ErrorTrackerTest.php](../tests/Unit/ErrorTrackerTest.php)
  - Evidência: 111 testes e 481 asserções aprovados no PHPUnit (100%), PHPStan nível 8 com 0 erros (`15/15`), Pint aprovado (`src/ErrorTracker.php` e `tests/Unit/ErrorTrackerTest.php`), `composer.json` e `php -l` válidos
  - DoD:
    - [x] Adicionar `"provide": { "psr/log-implementation": "3.0.0" }` em `composer.json`
    - [x] Implementar interpolação PSR-3 de `{chave}` com `$context` em `ErrorTracker::log()` respeitando sanitização e ignorando objetos não-`Stringable` (passagem única com `strtr`)
    - [x] Cobrir com 3 novos testes unitários em `tests/Unit/ErrorTrackerTest.php`

- [x] **T-040 · P2 · Manter `docs/HANDLERS.md` bilíngue (EN + PT-BR)** (2026-12-25)
  - Origem: `docs`
  - Arquivos: [HANDLERS.md](../docs/HANDLERS.md), [HANDLERS.pt-BR.md](../docs/HANDLERS.pt-BR.md), [README.md](../README.md), [README.pt-BR.md](../README.pt-BR.md)
  - Evidência: `DocumentationCoverageTest` aprovado no PHPUnit (`111/111`), âncoras e links atualizados em ambos os READMEs (incluindo bloco recolhível `Public API reference` / `Referência da API pública`)
  - DoD:
    - [x] Traduzir `docs/HANDLERS.md` para inglês como padrão, com seletor de idioma no topo (`🇺🇸 English | 🇧🇷 Português`)
    - [x] Criar `docs/HANDLERS.pt-BR.md` espelhado em português com seletor de idioma no topo (`🇺🇸 English | 🇧🇷 Português`)
    - [x] Atualizar links e âncoras correspondentes em `README.md` e `README.pt-BR.md`

- [x] **T-032 · P1 · Reestruturar README (EN + PT-BR), capturar screenshots da demo e consolidar docs** (2026-12-25)
  - Origem: `docs`
  - Arquivos: [README.md](../README.md), [README.pt-BR.md](../README.pt-BR.md), [HANDLERS.md](../docs/HANDLERS.md), [composer.json](../composer.json), `docs/assets/demo-overview.png`, `docs/assets/demo-sanitizer.png`, `docs/assets/demo-github-issue.png`
  - Evidência: `composer.json` validado via `json_decode(..., JSON_THROW_ON_ERROR)`, 3 screenshots capturados da Live Demo (`https://error-tracker-php.vercel.app`) e não vazios (>218 KB cada); nenhum arquivo `.php` alterado. Observação: PHPUnit 13.4.3 falhou no sandbox com `Cannot open bootstrap script "vendor/autoload.php"` mesmo com `require 'vendor/autoload.php'` funcionando normalmente.
  - DoD:
    - [x] Capturar screenshots reais da Live Demo em `docs/assets/`
    - [x] Mover guia detalhado do `GitHubIssueHandler` (PAT, parâmetros e exemplos A/B/C/D) para `docs/HANDLERS.md`
    - [x] Reescrever `README.md` em inglês enxuto (~210 linhas) com tabela comparativa e Quick Start curto
    - [x] Criar `README.pt-BR.md` espelhado em português
    - [x] Traduzir `"description"` em `composer.json` para inglês

- [x] **T-031 · P2 · Refatorar SmtpTransport::send() (Complex Method)** (2026-12-05)
  - Origem: `refactor`
  - Arquivos: [SmtpTransport.php](../src/Transports/SmtpTransport.php#L41-L67), [SmtpTransportTest.php](../tests/Unit/SmtpTransportTest.php)
  - Evidência: 108 testes e 475 asserções aprovados no PHPUnit (100%), PHPStan 0 erros (`15/15`), Pint aprovado nos arquivos alterados (`src/Transports/SmtpTransport.php` e `tests/Unit/SmtpTransportTest.php`)
  - DoD:
    - [x] Decompor `SmtpTransport::send()` em helpers privados coesos (`parseRecipients`, `openSocket`, `performHandshake`, `upgradeToTls`, `authenticate`, `transmitMessage`, `buildMessagePayload`, `resolveClientHost`) mantendo assinatura pública intacta
    - [x] Adicionar testes unitários de caracterização para strings com delimitadores vazios e arrays com espaços em branco em `SmtpTransportTest`

- [x] **T-030 · P1 · Refatorar ErrorContext::__construct() (Complex Method) e priorizar server sanitizado** (2026-12-05)
  - Origem: `code-review` (`R-01`, `R-02`, `R-03`, `R-04`)
  - Arquivos: [ErrorContext.php](../src/ErrorContext.php#L47-L136), [ErrorContextTest.php](../tests/Unit/ErrorContextTest.php)
  - Evidência: 106 testes e 471 asserções aprovados no PHPUnit (100%), PHPStan 0 erros (`15/15`), Pint aprovado nos arquivos alterados (`src/ErrorContext.php` e `tests/Unit/ErrorContextTest.php`)
  - DoD:
    - [x] Decompor `ErrorContext::__construct()` em helpers `private static` coesos mantendo assinatura pública e propriedades `public readonly` retrocompatíveis
    - [x] Priorizar `$sanitizedRequest['server']` sobre `$_SERVER` e sanitizar `requestUri` e `referer` via `DataSanitizer`
    - [x] Unificar checagem de `$isException` nos helpers `buildTraces()` e `extractPrevious()`
    - [x] Isolar mutações de `$_SERVER` em `ErrorContextTest` e adicionar cobertura para `$sanitizer`, `isException: false` e `sql_params` string

- [x] **T-029 · P1 · Refatorar resolução de usuário, eliminar ResolvesUserTrait e simplificar contratos de API** (2026-11-20)
  - Arquivos: [ResolvesUserTrait.php](../src/Handlers/Traits/ResolvesUserTrait.php) (removido), [AbstractHandler.php](../src/Handlers/AbstractHandler.php), [DatabaseHandler.php](../src/Handlers/DatabaseHandler.php), [EmailHandler.php](../src/Handlers/EmailHandler.php), [FilelogHandler.php](../src/Handlers/FilelogHandler.php), [GitHubIssueHandler.php](../src/Handlers/GitHubIssueHandler.php), [WebhookHandler.php](../src/Handlers/WebhookHandler.php), [ErrorContext.php](../src/ErrorContext.php), [ErrorTracker.php](../src/ErrorTracker.php), [TemplateRenderer.php](../src/Formatters/TemplateRenderer.php), [HandlerInterface.php](../src/Contracts/HandlerInterface.php), [README.md](../README.md), [HANDLERS.md](../docs/HANDLERS.md), [TEMPLATES.md](../docs/TEMPLATES.md), [index.php](../demo/index.php), [2026-11-19-analise-completa.md](./archive/2026-11-19-analise-completa.md)
  - Evidência: 93 testes e 299 asserções aprovados no PHPUnit (100%), PHPStan 0 erros, Pint aprovado; eliminação de 3 camadas redundantes de resolução de user, criação de `AbstractHandler` compartilhando `shouldReport()` e `renderer()`, injeção de `SmtpTransport` no `EmailHandler`, remoção de getters/setters individuais redundantes e aliases multi-idioma em `parameters()`, adição de `ErrorTracker::create()`, `register(): void` e remoção do `exit(1)` no failsafe crítico
  - DoD:
    - [x] Remover `ResolvesUserTrait` e parâmetros `$userName`/`$userResolver` de todos os 5 handlers
    - [x] Extrair `AbstractHandler` com `shouldReport()` e `renderer()` compartilhado entre os 5 handlers
    - [x] Desacoplar `SmtpTransport` via injeção no construtor do `EmailHandler`
    - [x] Remover getters/setters individuais redundantes do `ErrorTracker` em favor de `parameters()` / `getParameters()`
    - [x] Unificar resolução de usuário no `ErrorTracker` e propagar diretamente no `ErrorContext`
    - [x] Remover adivinhação mágica de `$_SESSION` e o método `resolveUserString` com reflexão de objetos
    - [x] Simplificar `parameters()` para aceitar apenas named arguments em inglês
    - [x] Simplificar `register()` para `register(): void` sem repetição de parâmetros
    - [x] Adicionar factory method estático `ErrorTracker::create(...)` com PHPDoc completo
    - [x] Remover `exit(1)` hardcoded do failsafe crítico delegando controle ao callback
    - [x] Adicionar `declare(strict_types=1)` em `HandlerInterface.php` e tornar senha privada no `SmtpTransport`
    - [x] Atualizar documentação, playground da demo e suíte de testes unitários

- [x] **T-028 · P2 · Enriquecer ErrorContext e Templates com IP do cliente, Referer e suporte a contexto SQL** (2026-11-19)
  - Arquivos: [ErrorContext.php](../src/ErrorContext.php), [TemplateRenderer.php](../src/Formatters/TemplateRenderer.php), [email_html.tpl](../src/Templates/email_html.tpl), [email_text.tpl](../src/Templates/email_text.tpl), [filelog.tpl](../src/Templates/filelog.tpl), [ErrorContextTest.php](../tests/Unit/ErrorContextTest.php), [TemplateRendererTest.php](../tests/Unit/TemplateRendererTest.php)
  - Evidência: 93 testes e 304 asserções aprovados no PHPUnit (100%), PHPStan 0 erros, Pint formatado
  - DoD:
    - [x] Adicionar propriedades `clientIp`, `referer`, `sqlQuery` e `sqlParams` no `ErrorContext`
    - [x] Extrair parâmetros SQL a partir de `$sanitizedRequest['context']['sql']` ou métodos/propriedades da exceção
    - [x] Mapear tags `{{client_ip}}`, `{{referer}}`, `{{sql}}` e `{{sql_params}}` no `TemplateRenderer` com suporte a condicionais `<!-- IF_SQL -->` e `<!-- IF_REFERER -->`
    - [x] Atualizar templates `email_html.tpl`, `email_text.tpl` e `filelog.tpl` com cards operacionais para IP, Referer e bloco SQL
    - [x] Adicionar testes unitários correspondentes em `ErrorContextTest` e `TemplateRendererTest`

- [x] **T-027 · P1 · Implementar transporte SMTP autenticado, envelope sender, mitigação de CRLF no assunto e multipart no EmailHandler** (2026-11-19)
  - Arquivos: [SmtpTransport.php](../src/Transports/SmtpTransport.php), [EmailHandler.php](../src/Handlers/EmailHandler.php), [SmtpTransportTest.php](../tests/Unit/SmtpTransportTest.php), [EmailHandlerTest.php](../tests/Unit/EmailHandlerTest.php)
  - Evidência: cliente SMTP nativo zero-dependencies implementado com SSL (465) e TLS (587), envelope sender `-f` configurado, assunto higienizado contra header injection com `mb_encode_mimeheader`, formato multipart/alternative com fallback de texto puro, 93 testes e 304 asserções aprovados no PHPUnit, PHPStan 0 erros, Pint formatado
  - DoD:
    - [x] Criar `src/Transports/SmtpTransport.php` nativo e leve via sockets (`stream_socket_client`) com suporte a SSL/TLS e AUTH LOGIN
    - [x] Adicionar parâmetros opcionais de conexão SMTP no construtor do `EmailHandler`
    - [x] Implementar sanitização de quebras de linha no assunto e codificação MIME
    - [x] Adicionar envelope sender `"-f" . $this->from` na chamada `@mail()`
    - [x] Implementar envio multipart (`multipart/alternative`) combinando versão texto e HTML
    - [x] Criar testes unitários para `SmtpTransport` e `EmailHandler` no PHPUnit

- [x] **T-026 · P1 · Blindar playground contra Path Traversal, payload DoS e aplicar sandbox em previews** (2026-10-27)
  - Arquivos: [router.php](../demo/router.php), [api.php](../demo/api.php), [index.php](../demo/index.php)
  - Evidência: Path Traversal bloqueado com HTTP 403 Forbidden, payload limitado a 64 KB com HTTP 413, iframe com `sandbox="allow-same-origin"`, suíte com 79 testes e 265 asserções 100% aprovados, PHPStan 0 erros, Pint formatado
  - DoD:
    - [x] No `demo/router.php`, validar se `realpath($filePath)` pertence estritamente ao diretório `__DIR__`, bloqueando requisições com `../` para arquivos fora da pasta demo com 403 Forbidden
    - [x] No `demo/api.php`, limitar o tamanho máximo do corpo da requisição a 64 KB (rejeitando requisições maiores com HTTP 413)
    - [x] No `demo/index.php`, adicionar atributo `sandbox="allow-same-origin"` no `iframe#emailHtmlFrame` para blindar contra execução de scripts injetados
    - [x] Validar testes unitários, PHPStan, Pint e comportamento do roteador contra path traversal

- [x] **T-025 · P3 · Adicionar favicon na aplicação demo** (2026-10-27)
  - Arquivos: [favicon.svg](../demo/favicon.svg), [index.php](../demo/index.php), [500.php](../demo/500.php), [router.php](../demo/router.php)
  - Evidência: favicon SVG renderizado, integrado em `index.php` e `500.php`, fallback implementado em `router.php`, testes passaram (79 testes, 265 asserções), PHPStan 0 erros, Pint formatado
  - DoD:
    - [x] Criar ícone favicon SVG moderno e alinhado à identidade visual do ErrorTracker em `demo/favicon.svg`
    - [x] Adicionar tag `<link rel="icon" type="image/svg+xml" href="./favicon.svg">` no `<head>` de `demo/index.php` e `demo/500.php`
    - [x] Validar carregamento do favicon e fallback de `/favicon.ico` sem erros 404 no servidor embutido

- [x] **T-024 · P2 · Reforçar robustez e customização do DataSanitizer e payload de requisição** (2026-10-27)
  - Arquivos: [DataSanitizer.php](../src/DataSanitizer.php), [ErrorTracker.php](../src/ErrorTracker.php), [DataSanitizerTest.php](../tests/Unit/DataSanitizerTest.php), [ErrorTrackerTest.php](../tests/Unit/ErrorTrackerTest.php)
  - Evidência: testes passaram (79 testes, 265 asserções no PHPUnit), PHPStan 0 erros, Pint formatado
  - DoD:
    - [x] Adicionar limite de recursão `$maxDepth = 5` no `DataSanitizer::sanitize()` para evitar estouro de memória em arrays circulares/profundos
    - [x] Otimizar verificação de regex pulando checagem em strings com comprimento excessivo (> 500 caracteres)
    - [x] Permitir configuração de chaves mascaradas adicionais customizáveis pelo usuário
    - [x] Filtrar chaves essenciais de `$_SERVER` em `processError()` para evitar inchar o payload e não vazar variáveis de ambiente de infraestrutura

- [x] **T-023 · P2 · Eliminar duplicidade de resolução de usuário nos Handlers via trait** (2026-10-27)
  - Arquivos: [ResolvesUserTrait.php](../src/Handlers/Traits/ResolvesUserTrait.php), [DatabaseHandler.php](../src/Handlers/DatabaseHandler.php), [FilelogHandler.php](../src/Handlers/FilelogHandler.php), [EmailHandler.php](../src/Handlers/EmailHandler.php), [WebhookHandler.php](../src/Handlers/WebhookHandler.php), [GitHubIssueHandler.php](../src/Handlers/GitHubIssueHandler.php), [WebhookHandlerTest.php](../tests/Unit/WebhookHandlerTest.php)
  - Evidência: testes passaram (73 testes, 242 asserções no PHPUnit), PHPStan 0 erros, Pint formatado
  - DoD:
    - [x] Criar trait `ResolvesUserTrait` com método unificado `resolveUser(ErrorContext $context): ?string`
    - [x] Substituir o bloco duplicado de resolução de usuário nos 5 handlers (`DatabaseHandler`, `FilelogHandler`, `EmailHandler`, `WebhookHandler`, `GitHubIssueHandler`)
    - [x] Garantir 100% de compatibilidade e aprovação de todos os testes unitários

- [x] **T-022 · P2 · Otimizar performance de I/O em TemplateRenderer e StackTraceFormatter** (2026-10-27)
  - Arquivos: [TemplateRenderer.php](../src/Formatters/TemplateRenderer.php), [StackTraceFormatter.php](../src/Formatters/StackTraceFormatter.php), [WebhookHandler.php](../src/Handlers/WebhookHandler.php), [GitHubIssueHandler.php](../src/Handlers/GitHubIssueHandler.php), [TemplateRendererTest.php](../tests/Unit/TemplateRendererTest.php), [StackTraceFormatterTest.php](../tests/Unit/StackTraceFormatterTest.php)
  - Evidência: testes passaram (72 testes, 240 asserções no PHPUnit), PHPStan 0 erros, Pint formatado
  - DoD:
    - [x] Implementar cache estático em memória para conteúdo de arquivos `.tpl` em `TemplateRenderer`
    - [x] Pré-computar e armazenar raízes de diretório (`cachedRoots`) em `StackTraceFormatter::normalizePath()`
    - [x] Configurar `CURLOPT_CONNECTTIMEOUT => 2` em `WebhookHandler` e `GitHubIssueHandler`
    - [x] Validar testes existentes e adicionar teste de cache em `TemplateRendererTest`

- [x] **T-021 · P1 · Adicionar coluna app_name no DatabaseHandler** (2026-10-27)
  - Arquivos: [DatabaseHandler.php](../src/Handlers/DatabaseHandler.php), [DatabaseHandlerTest.php](../tests/Unit/DatabaseHandlerTest.php)
  - Evidência: testes passaram (70 testes, 232 asserções no PHPUnit), PHPStan 0 erros, Pint formatado
  - DoD:
    - [x] Adicionar campo `app_name VARCHAR(100)` no DDL SQLite e MySQL em `createTableIfNotExists()`
    - [x] Adicionar índice `idx_app_name` e atualizar inserções/registros para vincular `$context->appName`
    - [x] Atualizar `buildRecord()` e queries de inserção/reincidência
    - [x] Atualizar testes unitários em `tests/Unit/DatabaseHandlerTest.php`

- [x] **T-020 · P1 · Blindar unserialize no FileCache e sanear logs e lifecycle do ErrorTracker** (2026-10-27)
  - Arquivos: [FileCache.php](../src/Cache/FileCache.php), [ErrorTracker.php](../src/ErrorTracker.php), [FileCacheTest.php](../tests/Unit/FileCacheTest.php), [ErrorTrackerTest.php](../tests/Unit/ErrorTrackerTest.php)
  - Evidência: testes passaram (68 testes, 226 asserções no PHPUnit), PHPStan 0 erros, Pint formatado
  - DoD:
    - [x] Adicionar `['allowed_classes' => false]` no `unserialize()` em `FileCache::get()` para mitigar risco de deserialização de objetos
    - [x] Mover `error_log` em `ErrorTracker::handleError` para dentro de `if (error_reporting() & $level)` respeitando o operador de supressão `@`
    - [x] Remover chamada de depuração residual `error_log("HeliomarPM ReportAdpter iniciando para erro: ...")` em `ErrorTracker::processError`
    - [x] Adicionar método estático `unregister(): void` em `ErrorTracker` permitindo restaurar os tratadores nativos de erro e exceção do PHP
    - [x] Atualizar testes unitários em `tests/Unit/FileCacheTest.php` e `tests/Unit/ErrorTrackerTest.php`

- [x] **T-019 · P2 · Externalizar templates do GitHubIssueHandler em arquivos .tpl** (2026-10-26)
  - Arquivos: [github_issue_body.tpl](../src/Templates/github_issue_body.tpl), [github_issue_comment.tpl](../src/Templates/github_issue_comment.tpl), [GitHubIssueHandler.php](../src/Handlers/GitHubIssueHandler.php), [TemplateRenderer.php](../src/Formatters/TemplateRenderer.php), [GitHubIssueHandlerTest.php](../tests/Unit/GitHubIssueHandlerTest.php), [TEMPLATES.md](../docs/TEMPLATES.md), [HANDLERS.md](../docs/HANDLERS.md)
  - Evidência: testes passaram (64 testes, 220 asserções no PHPUnit), PHPStan 0 erros, Pint formatado
  - DoD:
    - [x] Criar templates padrão em `src/Templates/github_issue_body.tpl` e `src/Templates/github_issue_comment.tpl`
    - [x] Integrar `TemplateRenderer` no `GitHubIssueHandler` para renderização do corpo e comentário de reincidência
    - [x] Permitir customização via caminho de arquivo ou string no construtor (`$bodyTemplateOrPath`, `$commentTemplateOrPath`)
    - [x] Preservar retrocompatibilidade com `$bodyFormatter` (closure com prioridade sobre o template)
    - [x] Adicionar/atualizar testes unitários cobrindo renderização padrão e templates customizados
    - [x] Atualizar documentação em `docs/TEMPLATES.md` e `docs/HANDLERS.md` com as novas tags e exemplos

- [x] **T-018 · P1 · Redesenhar interface da demo em layout workbench com navegação por abas**
  - Origem: manual | Dep.: nenhuma
  - Ref: [demo/index.php](../demo/index.php), [demo/api.php](../demo/api.php)
  - DoD:
    - [x] Reestruturar layout da demo para 2 colunas: Controles (esquerda) e Workspace por Abas (direita)
    - [x] Ajustar tom de voz para público técnico/desenvolvedor (direto, sem termos publicitários)
    - [x] Adicionar terminal de 1-clique no Hero com comando `composer require heliomarpm/error-tracker`
    - [x] Implementar abas principais: Notificações (Handlers), Playground LGPD, Histórico (com badge) e Como Implementar
    - [x] Criar aba "Como Implementar" com snippets de código copiáveis para todos os casos de uso
    - [x] Manter e integrar todas as rotas e funções de API existentes (simulação, anti-flood, sanitização, prévias)
    - [x] Validar visualmente via subagente de browser no localhost:8000

- [x] **T-017 · P2 · Documentar exemplos e configurações do GitHubIssueHandler no README.md**
  - Origem: manual | Dep.: nenhuma
  - Ref: [README.md](../README.md), [GitHubIssueHandler.php](../src/Handlers/GitHubIssueHandler.php), [HANDLERS.md](../docs/HANDLERS.md)
  - DoD:
    - [x] Adicionar seção dedicada de configuração e boas práticas do GitHubIssueHandler no README.md
    - [x] Detalhar geração e permissões de token do GitHub (PAT Fine-grained vs Classic `repo`)
    - [x] Apresentar exemplos práticos: setup básico, filtragem de severidades, deduplicação com reincidência e formatador customizado de corpo via closure
    - [x] Exemplificar logs manuais PSR-3 com contexto enriquecido (username, IP, metadata)
    - [x] Validar links e formatação Markdown no README.md

- [x] **T-016 · P1 · Adaptar templates e rastreamento para logs informativos PSR-3**
  - Origem: manual | Dep.: T-007, T-008
  - Ref: [ErrorTracker.php](../src/ErrorTracker.php), [ErrorContext.php](../src/ErrorContext.php), [TemplateRenderer.php](../src/Formatters/TemplateRenderer.php), [Templates/](../src/Templates/)
  - DoD:
    - [x] Localizar linha e arquivo real de chamada em `captureMessage()` pulando frames internos de `ErrorTracker.php` e `LoggerTrait.php`
    - [x] Adicionar propriedade `isException` em `ErrorContext`, identificando logs manuais e omitindo classes genéricas de exceção (`ErrorException`)
    - [x] Adicionar suporte a `username` na resolução de usuário do contexto
    - [x] Suportar tags e blocos condicionais `<!-- IF_EXCEPTION -->`, `<!-- IF_MESSAGE_ONLY -->` e `<!-- IF_TRACE -->` em `TemplateRenderer`
    - [x] Adaptar templates padrões (`filelog.tpl`, `email_text.tpl`, `email_html.tpl`) para não exibirem stack trace e cabeçalhos de incidente em logs informativos
    - [x] Ajustar formatação de mensagens em `WebhookHandler` (Slack / Discord) para diferenciar eventos e incidentes
    - [x] Criar testes unitários validando log informativo vs exceção (39 testes, 163 asserções aprovados)
    - [x] Documentar novas tags e blocos condicionais em `docs/TEMPLATES.md`

- [x] **T-015 · P1 · Padronizar filtro de severidade em todos os Handlers**
  - Origem: manual | Dep.: nenhuma
  - Ref: [DatabaseHandler.php](../src/Handlers/DatabaseHandler.php), [FilelogHandler.php](../src/Handlers/FilelogHandler.php), [GitHubIssueHandler.php](../src/Handlers/GitHubIssueHandler.php), [EmailHandler.php](../src/Handlers/EmailHandler.php), [WebhookHandler.php](../src/Handlers/WebhookHandler.php), [HANDLERS.md](../docs/HANDLERS.md)
  - DoD:
    - [x] Adicionar parâmetro `$notifySeverities` tipado (`?array<Severity>`) nos construtores de `FilelogHandler`, `DatabaseHandler` e `GitHubIssueHandler`
    - [x] Em `FilelogHandler` e `DatabaseHandler`, assumir `null` como padrão (processa todas as severidades), aplicando filtro caso uma lista seja informada
    - [x] Em `GitHubIssueHandler`, definir filtro padrão (`[Severity::CRITICAL, Severity::WARNING]`) com suporte a customização pelo usuário
    - [x] Harmonizar `EmailHandler` e `WebhookHandler` para suportarem `null` (notificar todas as severidades quando desejado)
    - [x] Interromper a execução do método `report()` no início caso a severidade do evento não esteja na lista permitida
    - [x] Criar/atualizar testes unitários em `tests/Unit/` validando o descarte e o registro conforme os níveis configurados (37 testes, 144 asserções aprovados)
    - [x] Atualizar a documentação em `docs/HANDLERS.md` e `README.md` com exemplos práticos de filtragem

- [x] **T-001 · P0 · Corrigir variáveis indefinidas e DDL no DatabaseHandler**
  - Origem: discovery | Dep.: nenhuma
  - Ref: [DatabaseHandler.php](../src/Handlers/DatabaseHandler.php#L33-L90)
  - DoD:
    - [x] Remover ou corrigir referências a variáveis indefinidas (`$userId`, `$this->db`, `$sqlUser`, `$hash`) no método `report()`
    - [x] Atualizar DDL em `createTableIfNotExists()` adicionando `updated_at DATETIME`, `incidents INT DEFAULT 1` e `UNIQUE KEY uq_hash (hash)`
    - [x] Validar inserção inicial e reincidência com `ON DUPLICATE KEY UPDATE` (MySQL) e `ON CONFLICT(hash) DO UPDATE` (SQLite) sem erros de PDO

- [x] **T-002 · P1 · Corrigir namespaces dos handlers no README.md**
  - Origem: discovery | Dep.: nenhuma
  - Ref: [README.md](../README.md#L31-L34)
  - DoD:
    - [x] Corrigir referências de `HeliomarPM\ErrorTracker\Adapters` para `HeliomarPM\ErrorTracker\Handlers` no README.md
    - [x] Validar exemplos de código de inicialização e custom handlers

- [x] **T-003 · P2 · Unificar implementações de cache em FileCache**
  - Origem: discovery | Dep.: nenhuma
  - Ref: [FileCache.php](../src/Cache/FileCache.php)
  - DoD:
    - [x] Consolidar a implementação definitiva do PSR-16 em `HeliomarPM\ErrorTracker\Cache\FileCache`
    - [x] Remover `ThrottleGuard.php` para eliminar duplicação de lógica
    - [x] Validar sintaxe e instanciação de `FileCache` com fallback para diretório temporário do sistema

- [x] **T-004 · P2 · Adicionar scripts operacionais de QA no composer.json**
  - Origem: discovery | Dep.: nenhuma
  - Ref: [composer.json](../composer.json)
  - DoD:
    - [x] Configurar seção `scripts` com `test` (phpunit), `format:test` (pint --test), `format:fix` (pint), `lint` (phpstan), `check` e `start`
    - [x] Validar sintaxe com `composer validate`

- [x] **T-005 · P1 · Criar estrutura e testes unitários fundamentais**
  - Origem: discovery | Dep.: T-001, T-003, T-004
  - Ref: [phpunit.xml](../phpunit.xml), [tests/Unit/](../tests/Unit/)
  - DoD:
    - [x] Criar diretório `tests/Unit/`
    - [x] Implementar `DataSanitizerTest.php` cobrindo blackout de chaves críticas e regex (CPF, e-mail, cartão, telefone)
    - [x] Implementar `FileCacheTest.php` cobrindo operações PSR-16 e TTL
    - [x] Implementar `ErrorTrackerTest.php` testando captura, anti-flood e handlers mockados
    - [x] Implementar `DatabaseHandlerTest.php` com SQLite em memória
    - [x] Implementar `TemplateRendererTest.php`
    - [x] Executar suíte PHPUnit com sucesso (22 testes, 77 asserções)

- [x] **T-006 · P2 · Implementar operações em lote (Multiple) da PSR-16 no FileCache**
  - Origem: manual | Dep.: nenhuma
  - Ref: [FileCache.php](../src/Cache/FileCache.php)
  - DoD:
    - [x] Implementar `getMultiple()` iterando sobre as chaves e retornando mapa `key => value` com fallback padrão
    - [x] Implementar `setMultiple()` iterando sobre pares com persistência e retorno booleano
    - [x] Implementar `deleteMultiple()` iterando e removendo as chaves informadas
    - [x] Garantir compatibilidade com arrays e instâncias de `Traversable`

- [x] **T-007 · P2 · Implementar contrato PSR-3 (LoggerInterface) no ErrorTracker**
  - Origem: manual | Dep.: nenhuma
  - Ref: [ErrorTracker.php](../src/ErrorTracker.php), [composer.json](../composer.json)
  - DoD:
    - [x] Adicionar dependência `psr/log: ^3.0` em `composer.json`
    - [x] Implementar `Psr\Log\LoggerInterface` (via `Psr\Log\LoggerTrait`) no `ErrorTracker`
    - [x] Mapear o método `log($level, string|\Stringable $message, array $context = []): void` convertendo o nível para `Severity`
    - [x] Manter compatibilidade com os métodos convenientes já existentes (`info`, `notice`, `warning`, `error`, `critical`, etc.)

- [x] **T-008 · P2 · Criar sistema de templates externos com tags substituíveis para Email e Filelog**
  - Origem: manual | Dep.: nenhuma
  - Ref: [TemplateRenderer.php](../src/Formatters/TemplateRenderer.php), [Templates/](../src/Templates/)
  - DoD:
    - [x] Criar pasta `src/Templates/` com arquivos padrão externos (`email_html.tpl`, `email_text.tpl`, `filelog.tpl`)
    - [x] Implementar mecanismo de substituição de tags (`{{severity}}`, `{{message}}`, `{{file}}`, `{{line}}`, `{{trace}}`, `{{payload}}`, `{{hash}}`, `{{timestamp}}`)
    - [x] Migrar concatenações de strings hardcoded de `EmailHandler` e `FilelogHandler` para os templates externos

- [x] **T-009 · P2 · Adicionar suporte a HTML e Texto Puro configurável no EmailHandler**
  - Origem: manual | Dep.: T-008
  - Ref: [EmailHandler.php](../src/Handlers/EmailHandler.php)
  - DoD:
    - [x] Permitir escolher formato de saída no construtor (`html` ou `text`)
    - [x] Ajustar cabeçalhos MIME (`Content-Type: text/plain` vs `text/html; charset=UTF-8`) conforme formato escolhido
    - [x] Permitir customizar o template do assunto do e-mail, removendo texto fixo ("PDV Hall Hub")
    - [x] Carregar o respectivo template externo padrão de acordo com o formato e expor método `renderBody()`

- [x] **T-010 · P2 · Permitir customização de mensagem por Handler via template ou closure formatadora**
  - Origem: manual | Dep.: T-008
  - Ref: [Handlers/](../src/Handlers/), [docs/TEMPLATES.md](../docs/TEMPLATES.md)
  - DoD:
    - [x] Permitir que `FilelogHandler` e `EmailHandler` recebam caminho de arquivo de template customizado pelo usuário
    - [x] Disponibilizar suporte a closure formatadora `callable(ErrorContext $context): string` para gerar corpo customizado em Handlers
    - [x] Permitir customizar título e corpo de issues no `GitHubIssueHandler` via template/closure
    - [x] Manter fallback seguro para os templates padrões quando nenhuma customização for fornecida

- [x] **T-011 · P1 · Corrigir versão de action e análise estática no pipeline CI**
  - Origem: assessment | Dep.: nenhuma
  - Ref: [.github/workflows/ci.yml](../.github/workflows/ci.yml), [ErrorTracker.php](../src/ErrorTracker.php)
  - DoD:
    - [x] Manter `actions/checkout@v7` conforme instrução do usuário
    - [x] Corrigir verificações de coalescência em superglobais (`$_POST`, `$_GET`, `$_SERVER`) em `ErrorTracker.php`
    - [x] Garantir que o comando `composer lint` passe com zero erros

- [x] **T-012 · P2 · Configurar timeouts e resiliência em Handlers externos síncronos**
  - Origem: assessment | Dep.: nenhuma
  - Ref: [GitHubIssueHandler.php](../src/Handlers/GitHubIssueHandler.php), [EmailHandler.php](../src/Handlers/EmailHandler.php)
  - DoD:
    - [x] Parametrizar timeouts de rede (cURL) no construtor de `GitHubIssueHandler` (`$timeoutSeconds`)
    - [x] Tratar adequadamente falhas e timeouts sem bloquear a resposta principal da aplicação

- [x] **T-013 · P3 · Implementar Handler de Webhook para ChatOps (Slack / Discord)**
  - Origem: assessment | Dep.: nenhuma
  - Ref: [WebhookHandler.php](../src/Handlers/WebhookHandler.php), [WebhookHandlerTest.php](../tests/Unit/WebhookHandlerTest.php)
  - DoD:
    - [x] Criar classe `WebhookHandler` implementando `HandlerInterface`
    - [x] Suportar envio para endpoints de webhook compatíveis com Slack e Discord
    - [x] Formatar payload com embeds ou blocos estruturados (severidade, hash, mensagem, arquivo)

- [x] **T-014 · P3 · Implementar deduplicação de Issues abertas no GitHubIssueHandler**
  - Origem: assessment | Dep.: nenhuma
  - Ref: [GitHubIssueHandler.php](../src/Handlers/GitHubIssueHandler.php)
  - DoD:
    - [x] Consultar a API do GitHub por issues abertas contendo o hash do erro antes de criar nova
    - [x] Se existir issue aberta correspondente, adicionar comentário de reincidência com timestamp
    - [x] Se não existir, criar nova issue normalmente com labels apropriadas

## Canceladas

(nenhuma)
