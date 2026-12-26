<?php

declare(strict_types=1);

namespace HeliomarPM\ErrorTracker\Tests\Unit;

use HeliomarPM\ErrorTracker\Processors\GitReleaseProcessor;
use HeliomarPM\ErrorTracker\Processors\RequestIdProcessor;
use PHPUnit\Framework\TestCase;

final class ProcessorsTest extends TestCase
{
    public function testRequestIdProcessorReadsHeaderWhenPresent(): void
    {
        $prev = $_SERVER['HTTP_X_REQUEST_ID'] ?? null;
        $_SERVER['HTTP_X_REQUEST_ID'] = '  req-from-header-99  ';

        try {
            $processor = new RequestIdProcessor();
            $result = $processor(['existing' => 'ok']);

            $this->assertSame('ok', $result['existing']);
            $this->assertSame('req-from-header-99', $result['request_id']);
        } finally {
            if ($prev === null) {
                unset($_SERVER['HTTP_X_REQUEST_ID']);
            } else {
                $_SERVER['HTTP_X_REQUEST_ID'] = $prev;
            }
        }
    }

    public function testRequestIdProcessorGeneratesConsistentIdWhenMissingAndRespectsFlag(): void
    {
        $prev = $_SERVER['HTTP_X_REQUEST_ID'] ?? null;
        unset($_SERVER['HTTP_X_REQUEST_ID']);

        try {
            $generating = new RequestIdProcessor();
            $first = $generating([]);
            $second = $generating([]);

            $this->assertIsString($first['request_id']);
            $this->assertSame(16, strlen($first['request_id']));
            $this->assertSame($first['request_id'], $second['request_id']);

            $noGenerate = new RequestIdProcessor(generateIfMissing: false);
            $unchanged = $noGenerate(['foo' => 'bar']);
            $this->assertSame(['foo' => 'bar'], $unchanged);
        } finally {
            if ($prev !== null) {
                $_SERVER['HTTP_X_REQUEST_ID'] = $prev;
            }
        }
    }

    public function testGitReleaseProcessorReadsAppReleaseEnvVar(): void
    {
        $prevEnv = $_ENV['APP_RELEASE'] ?? null;
        $_ENV['APP_RELEASE'] = 'v2.4.0';

        try {
            $processor = new GitReleaseProcessor();
            $result = $processor(['env' => 'prod']);

            $this->assertSame('prod', $result['env']);
            $this->assertSame('v2.4.0', $result['release']);
        } finally {
            if ($prevEnv === null) {
                unset($_ENV['APP_RELEASE']);
            } else {
                $_ENV['APP_RELEASE'] = $prevEnv;
            }
        }
    }

    public function testGitReleaseProcessorReadsGitHeadBranchAndDetachedCommit(): void
    {
        $prevEnv = $_ENV['APP_RELEASE'] ?? null;
        $prevGetenv = getenv('APP_RELEASE');
        unset($_ENV['APP_RELEASE']);
        putenv('APP_RELEASE');

        $tmpDir = sys_get_temp_dir() . '/et_git_release_test_' . uniqid();
        mkdir("{$tmpDir}/.git/refs/heads", 0777, true);

        try {
            // 1. Sem arquivo HEAD
            $noGit = new GitReleaseProcessor($tmpDir);
            $this->assertSame([], $noGit([]));

            // 2. Branch com ref existente
            file_put_contents("{$tmpDir}/.git/HEAD", "ref: refs/heads/main\n");
            file_put_contents("{$tmpDir}/.git/refs/heads/main", "abcdef1234567890abcdef1234567890abcdef12\n");
            $branchProcessor = new GitReleaseProcessor($tmpDir);
            $this->assertSame(['release' => 'main@abcdef1'], $branchProcessor([]));

            // 3. Detached HEAD
            file_put_contents("{$tmpDir}/.git/HEAD", "9876543210fedcba9876543210fedcba98765432\n");
            $detachedProcessor = new GitReleaseProcessor($tmpDir);
            $this->assertSame(['release' => '9876543'], $detachedProcessor([]));
        } finally {
            @unlink("{$tmpDir}/.git/refs/heads/main");
            @unlink("{$tmpDir}/.git/HEAD");
            @rmdir("{$tmpDir}/.git/refs/heads");
            @rmdir("{$tmpDir}/.git/refs");
            @rmdir("{$tmpDir}/.git");
            @rmdir($tmpDir);

            if ($prevEnv !== null) {
                $_ENV['APP_RELEASE'] = $prevEnv;
            }
            if ($prevGetenv !== false) {
                putenv("APP_RELEASE={$prevGetenv}");
            }
        }
    }
}
