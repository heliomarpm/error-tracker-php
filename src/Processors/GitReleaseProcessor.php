<?php

declare(strict_types=1);

namespace HeliomarPM\ErrorTracker\Processors;

/**
 * Enriquecedor de contexto que anexa a versão/release atual via `APP_RELEASE` ou leitura direta de `.git/HEAD`.
 */
final class GitReleaseProcessor
{
    private ?string $cachedRelease = null;
    private bool $resolved = false;

    public function __construct(
        private readonly ?string $basePath = null,
        private readonly string $contextKey = 'release',
    ) {}

    /**
     * @param array<string, mixed> $context
     * @return array<string, mixed>
     */
    public function __invoke(array $context): array
    {
        if (!$this->resolved) {
            $this->cachedRelease = $this->resolveRelease();
            $this->resolved = true;
        }

        if ($this->cachedRelease !== null) {
            return array_merge($context, [$this->contextKey => $this->cachedRelease]);
        }

        return $context;
    }

    private function resolveRelease(): ?string
    {
        $envRelease = $_ENV['APP_RELEASE'] ?? getenv('APP_RELEASE');
        if (is_string($envRelease) && trim($envRelease) !== '') {
            return trim($envRelease);
        }

        $root = rtrim($this->basePath ?? (getcwd() ?: '.'), '/\\');
        $headFile = "{$root}/.git/HEAD";
        if (!is_file($headFile)) {
            return null;
        }

        $head = @file_get_contents($headFile);
        if (!is_string($head)) {
            return null;
        }

        $head = trim($head);
        if ($head === '') {
            return null;
        }

        if (str_starts_with($head, 'ref: ')) {
            $refPath = trim(substr($head, 5));
            $branch = str_starts_with($refPath, 'refs/heads/') ? substr($refPath, 11) : $refPath;
            $refFile = "{$root}/.git/{$refPath}";
            if (is_file($refFile)) {
                $commit = @file_get_contents($refFile);
                if (is_string($commit) && trim($commit) !== '') {
                    return $branch . '@' . substr(trim($commit), 0, 7);
                }
            }

            return $branch;
        }

        return substr($head, 0, 7);
    }
}
