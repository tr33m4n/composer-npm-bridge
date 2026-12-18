<?php

namespace Eloquent\Composer\NpmBridge;

use Composer\Util\ProcessExecutor;
use Eloquent\Composer\NpmBridge\Exception\NpmCommandFailedException;
use Eloquent\Composer\NpmBridge\Exception\NpmNotFoundException;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use Symfony\Component\Process\ExecutableFinder;

class NpmClientTest extends TestCase
{
    private ProcessExecutor&MockObject $processExecutor;
    private ExecutableFinder&MockObject $executableFinder;
    private NpmClient $client;
    private int $previousTimeout;
    private array $calls = [];
    private ?string $npmPath = '/path/to/npm';
    private string | false $workingDirectory = '/path/to/cwd';

    protected function setUp(): void
    {
        $this->previousTimeout = ProcessExecutor::getTimeout();
        ProcessExecutor::setTimeout(127);

        $this->processExecutor = $this->getMockBuilder(ProcessExecutor::class)
            ->disableOriginalConstructor()->onlyMethods(['execute'])->getMock();

        $this->executableFinder = $this->createMock(ExecutableFinder::class);
        $this->executableFinder->method('find')->willReturnCallback(fn (): ?string => $this->npmPath);

        $this->client = new NpmClient(
            $this->processExecutor,
            $this->executableFinder,
            function (): string | false {
                $this->calls[] = ['getcwd'];

                return $this->workingDirectory;
            },
            function (string $path): bool {
                $this->calls[] = ['chdir', $path];

                return true;
            }
        );
    }

    protected function tearDown(): void
    {
        try {
            self::assertSame(127, ProcessExecutor::getTimeout(), 'The original process timeout must be restored.');
        } finally {
            ProcessExecutor::setTimeout($this->previousTimeout);
        }
    }

    /**
     * @return void
     * @throws \Eloquent\Composer\NpmBridge\Exception\NpmCommandFailedException
     * @throws \Eloquent\Composer\NpmBridge\Exception\NpmNotFoundException
     */
    public function testInstall(): void
    {
        $this->expectExecution("'/path/to/npm' 'install'");

        $this->client->install();

        self::assertSame([['execute', "'/path/to/npm' 'install'", NpmClient::DEFAULT_TIMEOUT]], $this->calls);
    }

    /**
     * @return void
     * @throws \Eloquent\Composer\NpmBridge\Exception\NpmCommandFailedException
     * @throws \Eloquent\Composer\NpmBridge\Exception\NpmNotFoundException
     */
    public function testInstallWithWorkingDirectory(): void
    {
        $this->expectExecution("'/path/to/npm' 'install'");

        $this->client->install('/path/to/project');

        self::assertSame([
            ['getcwd'],
            ['chdir', '/path/to/project'],
            ['execute', "'/path/to/npm' 'install'", NpmClient::DEFAULT_TIMEOUT],
            ['chdir', '/path/to/cwd'],
        ], $this->calls);
    }

    /**
     * @return void
     * @throws \Eloquent\Composer\NpmBridge\Exception\NpmCommandFailedException
     * @throws \Eloquent\Composer\NpmBridge\Exception\NpmNotFoundException
     */
    public function testInstallWithoutDevMode(): void
    {
        $this->expectExecution("'/path/to/npm' 'install' '--omit=dev'");

        $this->client->install(null, false);
    }

    /**
     * @return void
     * @throws \Eloquent\Composer\NpmBridge\Exception\NpmCommandFailedException
     * @throws \Eloquent\Composer\NpmBridge\Exception\NpmNotFoundException
     */
    public function testInstallWithCustomTimeout(): void
    {
        $this->expectExecution("'/path/to/npm' 'install'", timeout: 42);

        $this->client->install(null, true, 42);
    }

    /**
     * @return void
     * @throws \Eloquent\Composer\NpmBridge\Exception\NpmCommandFailedException
     * @throws \Eloquent\Composer\NpmBridge\Exception\NpmNotFoundException
     */
    public function testInstallFailureNpmNotFound(): void
    {
        $this->npmPath = null;
        $this->processExecutor->expects(self::never())->method('execute');

        $this->expectException(NpmNotFoundException::class);
        $this->client->install('/path/to/project');
    }

    /**
     * @return void
     * @throws \Eloquent\Composer\NpmBridge\Exception\NpmCommandFailedException
     * @throws \Eloquent\Composer\NpmBridge\Exception\NpmNotFoundException
     */
    public function testInstallFailureCommandFailed(): void
    {
        $this->expectExecution("'/path/to/npm' 'install'", exitCode: 1);
        $this->expectException(NpmCommandFailedException::class);

        try {
            $this->client->install('/path/to/project');
        } catch (NpmCommandFailedException $exception) {
            self::assertSame([
                ['getcwd'],
                ['chdir', '/path/to/project'],
                ['execute', "'/path/to/npm' 'install'", NpmClient::DEFAULT_TIMEOUT],
                ['chdir', '/path/to/cwd'],
            ], $this->calls);

            throw $exception;
        }
    }

    /**
     * @return void
     * @throws \Eloquent\Composer\NpmBridge\Exception\NpmCommandFailedException
     * @throws \Eloquent\Composer\NpmBridge\Exception\NpmNotFoundException
     */
    public function testUpdate(): void
    {
        $this->expectExecution("'/path/to/npm' 'update'");

        $this->client->update();

        self::assertSame([['execute', "'/path/to/npm' 'update'", NpmClient::DEFAULT_TIMEOUT]], $this->calls);
    }

    /**
     * @return void
     * @throws \Eloquent\Composer\NpmBridge\Exception\NpmCommandFailedException
     * @throws \Eloquent\Composer\NpmBridge\Exception\NpmNotFoundException
     */
    public function testUpdateWithWorkingDirectory(): void
    {
        $this->expectExecution("'/path/to/npm' 'update'");

        $this->client->update('/path/to/project');

        self::assertSame([
            ['getcwd'],
            ['chdir', '/path/to/project'],
            ['execute', "'/path/to/npm' 'update'", NpmClient::DEFAULT_TIMEOUT],
            ['chdir', '/path/to/cwd'],
        ], $this->calls);
    }

    /**
     * @return void
     * @throws \Eloquent\Composer\NpmBridge\Exception\NpmCommandFailedException
     * @throws \Eloquent\Composer\NpmBridge\Exception\NpmNotFoundException
     */
    public function testUpdateWithCustomTimeout(): void
    {
        $this->expectExecution("'/path/to/npm' 'update'", timeout: 42);

        $this->client->update(null, 42);
    }

    /**
     * @return void
     * @throws \Eloquent\Composer\NpmBridge\Exception\NpmCommandFailedException
     * @throws \Eloquent\Composer\NpmBridge\Exception\NpmNotFoundException
     */
    public function testUpdateFailureNpmNotFound(): void
    {
        $this->npmPath = null;
        $this->processExecutor->expects(self::never())->method('execute');

        $this->expectException(NpmNotFoundException::class);
        $this->client->update('/path/to/project');
    }

    /**
     * @return void
     * @throws \Eloquent\Composer\NpmBridge\Exception\NpmCommandFailedException
     * @throws \Eloquent\Composer\NpmBridge\Exception\NpmNotFoundException
     */
    public function testUpdateFailureCommandFailed(): void
    {
        $this->expectExecution("'/path/to/npm' 'update'", exitCode: 1);

        $this->expectException(NpmCommandFailedException::class);
        $this->client->update('/path/to/project');
    }

    public function testIsAvailableTrue(): void
    {
        self::assertTrue($this->client->isAvailable());
    }

    public function testIsAvailableFalse(): void
    {
        $this->npmPath = null;

        self::assertFalse($this->client->isAvailable());
    }

    public function testNpmLookupIsCached(): void
    {
        $finder = $this->createMock(ExecutableFinder::class);
        $finder->expects(self::once())->method('find')->with('npm')->willReturn('/path/to/npm');
        $client = new NpmClient($this->processExecutor, $finder);

        self::assertTrue($client->isAvailable());
        self::assertTrue($client->isAvailable());
    }

    /**
     * @return void
     * @throws \Eloquent\Composer\NpmBridge\Exception\NpmCommandFailedException
     * @throws \Eloquent\Composer\NpmBridge\Exception\NpmNotFoundException
     */
    public function testFailedGetcwdDoesNotExecuteNpm(): void
    {
        $this->workingDirectory = false;
        $this->processExecutor->expects(self::never())->method('execute');
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Unable to determine the current working directory.');

        try {
            $this->client->install('/path/to/project');
        } catch (RuntimeException $exception) {
            self::assertSame([['getcwd']], $this->calls);

            throw $exception;
        }
    }

    /**
     * @return void
     * @throws \Eloquent\Composer\NpmBridge\Exception\NpmCommandFailedException
     * @throws \Eloquent\Composer\NpmBridge\Exception\NpmNotFoundException
     */
    public function testDefaultCallbacksRestoreWorkingDirectory(): void
    {
        $previousDirectory = getcwd();
        self::assertNotFalse($previousDirectory);

        $directory = realpath(sys_get_temp_dir());
        self::assertNotFalse($directory);

        $client = new NpmClient($this->processExecutor, $this->executableFinder);

        $this->processExecutor->expects(self::once())->method('execute')
            ->with("'/path/to/npm' 'install'")
            ->willReturnCallback(static function () use ($directory): int {
                self::assertSame($directory, getcwd());
                self::assertSame(NpmClient::DEFAULT_TIMEOUT, ProcessExecutor::getTimeout());

                return 0;
            });

        try {
            $client->install($directory);

            self::assertSame($previousDirectory, getcwd());
        } finally {
            chdir($previousDirectory);
        }
    }

    private function expectExecution(string $command, int $timeout = NpmClient::DEFAULT_TIMEOUT, int $exitCode = 0): void
    {
        $this->processExecutor->expects(self::once())->method('execute')->with($command)
            ->willReturnCallback(function (string $actualCommand) use ($timeout, $exitCode): int {
                self::assertSame($timeout, ProcessExecutor::getTimeout());
                $this->calls[] = ['execute', $actualCommand, $timeout];

                return $exitCode;
            });
    }
}
