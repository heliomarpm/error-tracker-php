<?php

declare(strict_types=1);

namespace HeliomarPM\ErrorTracker\Tests\Unit;

use HeliomarPM\ErrorTracker\ErrorTracker;
use PHPUnit\Framework\TestCase;
use ReflectionClass;
use ReflectionMethod;

class DocumentationCoverageTest extends TestCase
{
    public function testAllPublicMethodsHaveCompletePhpDocAndExample(): void
    {
        $reflection = new ReflectionClass(ErrorTracker::class);
        $methods = $reflection->getMethods(ReflectionMethod::IS_PUBLIC);

        $methods = array_values(array_filter(
            $methods,
            static fn(ReflectionMethod $method): bool =>
                $method->getFileName() === (new ReflectionClass(ErrorTracker::class))->getFileName()
        ));

        $this->assertNotEmpty($methods);

        foreach ($methods as $method) {
            $name = $method->getName();
            $doc = $method->getDocComment();

            $this->assertNotFalse($doc, "O método público {$name}() deve possuir PHPDoc.");
            $this->assertStringContainsString('```php', $doc, "O PHPDoc de {$name}() deve conter um exemplo ```php.");

            if ($method->getNumberOfParameters() > 0) {
                $this->assertStringContainsString('@param', $doc, "O PHPDoc de {$name}() deve documentar @param.");
            }

            if ($name !== '__construct') {
                $this->assertStringContainsString('@return', $doc, "O PHPDoc de {$name}() deve documentar @return.");
            }
        }
    }

    public function testAllPublicMethodsAreDocumentedInReadme(): void
    {
        $readmePath = dirname(__DIR__, 2) . '/README.md';
        $this->assertFileExists($readmePath);

        $readme = (string)file_get_contents($readmePath);
        $reflection = new ReflectionClass(ErrorTracker::class);

        $methods = array_filter(
            $reflection->getMethods(ReflectionMethod::IS_PUBLIC),
            static fn(ReflectionMethod $method): bool =>
                $method->getFileName() === (new ReflectionClass(ErrorTracker::class))->getFileName()
        );

        foreach ($methods as $method) {
            $name = $method->getName();
            if ($name === '__construct') {
                $this->assertStringContainsString('new ErrorTracker(', $readme, 'O README.md deve conter exemplo de new ErrorTracker().');
                continue;
            }

            $this->assertMatchesRegularExpression(
                '/\b' . preg_quote($name, '/') . '\s*\(/',
                $readme,
                "O método público {$name}() deve estar documentado com exemplo no README.md."
            );
        }
    }
}
