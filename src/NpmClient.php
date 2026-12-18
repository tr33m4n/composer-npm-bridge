<?php

namespace Eloquent\Composer\NpmBridge;

use Closure;
use Composer\Util\ProcessExecutor;
use Eloquent\Composer\NpmBridge\Exception\NpmCommandFailedException;
use Eloquent\Composer\NpmBridge\Exception\NpmNotFoundException;
use RuntimeException;
use Symfony\Component\Process\ExecutableFinder;

/**
 * A simple client for performing NPM operations.
 */
class NpmClient
{
    public const DEFAULT_TIMEOUT = 300;

    /**
     * Create a new NPM client.
     *
     * @return self The newly created client.
     */
    public static function create(): self
    {
        return new self(new ProcessExecutor(), new ExecutableFinder());
    }

    /**
     * Construct a new NPM client.
     *
     * @access private
     *
     * @param \Composer\Util\ProcessExecutor $processExecutor The process executor to use.
     * @param \Symfony\Component\Process\ExecutableFinder $executableFinder The executable finder to use.
     * @param (callable(): (string|false))|null $getcwd The getcwd() implementation to use.
     * @param (callable(string): bool)|null $chdir The chdir() implementation to use.
     * @param class-string<\Composer\Util\ProcessExecutor> $processExecutorClass The process executor class.
     */
    public function __construct(
        private readonly ProcessExecutor $processExecutor,
        private readonly ExecutableFinder $executableFinder,
        ?callable $getcwd = null,
        ?callable $chdir = null,
        string $processExecutorClass = ProcessExecutor::class
    ) {
        $this->getcwd = $getcwd === null ? getcwd(...) : $getcwd(...);
        $this->chdir = $chdir === null ? chdir(...) : $chdir(...);

        $this->getTimeout = $processExecutorClass::getTimeout(...);
        $this->setTimeout = $processExecutorClass::setTimeout(...);
    }

    /**
     * Install NPM dependencies for the project at the supplied path.
     *
     * @param string|null $path The path to the NPM project, or null to use the current working directory.
     * @param bool $isDevMode True if dev dependencies should be included.
     * @param int|null $timeout The process timeout, in seconds.
     *
     * @throws \Eloquent\Composer\NpmBridge\Exception\NpmNotFoundException      If the npm executable cannot be located.
     * @throws \Eloquent\Composer\NpmBridge\Exception\NpmCommandFailedException If the operation fails.
     */
    public function install(string $path = null, bool $isDevMode = true, int $timeout = null): void
    {
        if ($isDevMode) {
            $arguments = ['install'];
        } else {
            $arguments = ['install', '--omit=dev'];
        }

        $timeout ??= self::DEFAULT_TIMEOUT;

        $this->executeNpm($arguments, $path, $timeout);
    }

    /**
     * Update NPM dependencies for the project at the supplied path.
     *
     * @param string|null $path The path to the NPM project, or null to use the current working directory.
     * @param int|null $timeout The process timeout, in seconds.
     *
     * @throws \Eloquent\Composer\NpmBridge\Exception\NpmCommandFailedException If the operation fails.
     * @throws \Eloquent\Composer\NpmBridge\Exception\NpmNotFoundException If the npm executable cannot be located.
     */
    public function update(string $path = null, ?int $timeout = null): void
    {
        $timeout ??= self::DEFAULT_TIMEOUT;

        $this->executeNpm(['update'], $path, $timeout);
    }

    /**
     * Check if the npm executable is available.
     *
     * @return bool True if available.
     */
    public function isAvailable(): bool
    {
        return null !== $this->npmPath();
    }

    /**
     * @param list<string> $arguments
     *
     * @throws \Eloquent\Composer\NpmBridge\Exception\NpmCommandFailedException
     * @throws \Eloquent\Composer\NpmBridge\Exception\NpmNotFoundException
     */
    private function executeNpm(array $arguments, ?string $workingDirectoryPath, int $timeout): void
    {
        $npmPath = $this->npmPath();

        if (null === $npmPath) {
            throw new NpmNotFoundException();
        }

        array_unshift($arguments, $npmPath);
        $command = implode(' ', array_map(escapeshellarg(...), $arguments));

        if (null !== $workingDirectoryPath) {
            $previousWorkingDirectoryPath = call_user_func($this->getcwd);

            if ($previousWorkingDirectoryPath === false) {
                throw new RuntimeException('Unable to determine the current working directory.');
            }

            call_user_func($this->chdir, $workingDirectoryPath);
        }

        $oldTimeout = call_user_func($this->getTimeout);
        call_user_func($this->setTimeout, $timeout);

        $exitCode = $this->processExecutor->execute($command);

        call_user_func($this->setTimeout, $oldTimeout);

        if (null !== $workingDirectoryPath) {
            call_user_func($this->chdir, $previousWorkingDirectoryPath);
        }

        if (0 !== $exitCode) {
            throw new NpmCommandFailedException($command);
        }
    }

    private function npmPath(): ?string
    {
        if (!$this->npmPathChecked) {
            $this->npmPath = $this->executableFinder->find('npm');
            $this->npmPathChecked = true;
        }

        return $this->npmPath;
    }

    /**
     * @var \Closure(): (string|false)
     */
    private readonly Closure $getcwd;

    /**
     * @var \Closure(string): bool
     */
    private readonly Closure $chdir;

    private ?string $npmPath = null;
    private ?bool $npmPathChecked = null;

    /**
     * @var \Closure(): int
     */
    private readonly Closure $getTimeout;

    /**
     * @var \Closure(int): void
     */
    private readonly Closure $setTimeout;
}
