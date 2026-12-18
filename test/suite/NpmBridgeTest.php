<?php

namespace Eloquent\Composer\NpmBridge;

use Composer\Composer;
use Composer\Installer\InstallationManager;
use Composer\IO\IOInterface;
use Composer\Package\Link;
use Composer\Package\Package;
use Composer\Package\PackageInterface;
use Composer\Package\RootPackage;
use Composer\Semver\Constraint\Constraint;
use Eloquent\Composer\NpmBridge\Exception\NpmNotFoundException;
use PHPUnit\Framework\TestCase;

class NpmBridgeTest extends TestCase
{
    private NpmBridge $bridge;

    private Composer $composer;

    private RootPackage $rootPackage;

    private Package $packageA;

    private Package $packageB;

    private Link $linkRoot1;

    private Link $linkRoot2;

    private Link $linkRoot3;

    private bool $available = true;

    private array $packages = [];

    private array $calls = [];

    private array $installCalls = [];

    private ?NpmNotFoundException $installFailure = null;

    protected function setUp(): void
    {
        $io = $this->createStub(IOInterface::class);
        $vendorFinder = $this->createMock(NpmVendorFinder::class);
        $client = $this->createStub(NpmClient::class);
        $this->bridge = new NpmBridge($io, $vendorFinder, $client);

        $client->method('isAvailable')->willReturnCallback(fn (): bool => $this->available);

        $this->composer = new Composer();

        $this->rootPackage = new RootPackage('vendor/package', '1.0.0.0', '1.0.0');
        $this->packageA = new Package('vendorA/packageA', '1.0.0.0', '1.0.0');
        $this->packageB = new Package('vendorB/packageB', '1.0.0.0', '1.0.0');

        $this->linkRoot1 = new Link('vendor/package', 'vendorX/packageX', new Constraint('=', '1.0.0.0'));
        $this->linkRoot2 = new Link('vendor/package', 'vendorY/packageY', new Constraint('=', '1.0.0.0'));
        $this->linkRoot3 = new Link('vendor/package', 'eloquent/composer-npm-bridge', new Constraint('=', '1.0.0.0'));

        $installationManager = $this->createStub(InstallationManager::class);
        $installationManager->method('getInstallPath')->willReturnCallback(
            fn (PackageInterface $package): string => match ($package) {
                $this->packageA => '/path/to/install/a',
                $this->packageB => '/path/to/install/b',
            }
        );

        $this->composer->setPackage($this->rootPackage);
        $this->composer->setInstallationManager($installationManager);

        $vendorFinder->method('find')->with($this->composer, $this->bridge)
            ->willReturnCallback(fn (): array => $this->packages);

        $io->method('write')->willReturnCallback(function (string $message): void {
            $this->calls[] = ['write', $message];
        });

        $client->method('install')->willReturnCallback(
            function (?string $path = null, bool $isDevMode = true, ?int $timeout = null): void {
                $this->calls[] = ['install', $path, $isDevMode, $timeout];
                $this->installCalls[] = [$path, $isDevMode, $timeout];

                if ($this->installFailure !== null) {
                    throw $this->installFailure;
                }
            }
        );

        $client->method('update')->willReturnCallback(
            function (?string $path = null, ?int $timeout = null): void {
                $this->calls[] = ['update', $path, $timeout];
            }
        );
    }

    /**
     * @return void
     * @throws \Eloquent\Composer\NpmBridge\Exception\NpmCommandFailedException
     * @throws \Eloquent\Composer\NpmBridge\Exception\NpmNotFoundException
     */
    public function testInstall(): void
    {
        $this->rootPackage->setRequires([
            $this->linkRoot1->getTarget() => $this->linkRoot1,
            $this->linkRoot2->getTarget() => $this->linkRoot2,
            $this->linkRoot3->getTarget() => $this->linkRoot3,
        ]);

        $this->packages = [$this->packageA, $this->packageB];
        $this->bridge->install($this->composer);

        self::assertSame([
            ['write', '<info>Installing NPM dependencies for root project</info>'],
            ['install', null, true, null],
            ['write', '<info>Installing NPM dependencies for Composer dependencies</info>'],
            ['write', '<info>Installing NPM dependencies for vendorA/packageA</info>'],
            ['install', '/path/to/install/a', false, null],
            ['write', '<info>Installing NPM dependencies for vendorB/packageB</info>'],
            ['install', '/path/to/install/b', false, null],
        ], $this->calls);
    }

    /**
     * @return void
     * @throws \Eloquent\Composer\NpmBridge\Exception\NpmCommandFailedException
     * @throws \Eloquent\Composer\NpmBridge\Exception\NpmNotFoundException
     */
    public function testInstallProductionMode(): void
    {
        $this->rootPackage->setRequires([
            $this->linkRoot1->getTarget() => $this->linkRoot1,
            $this->linkRoot2->getTarget() => $this->linkRoot2,
            $this->linkRoot3->getTarget() => $this->linkRoot3,
        ]);

        $this->packages = [$this->packageA, $this->packageB];
        $this->bridge->install($this->composer, false);

        self::assertSame([
            ['write', '<info>Installing NPM dependencies for root project</info>'],
            ['install', null, false, null],
            ['write', '<info>Installing NPM dependencies for Composer dependencies</info>'],
            ['write', '<info>Installing NPM dependencies for vendorA/packageA</info>'],
            ['install', '/path/to/install/a', false, null],
            ['write', '<info>Installing NPM dependencies for vendorB/packageB</info>'],
            ['install', '/path/to/install/b', false, null],
        ], $this->calls);
    }

    /**
     * @return void
     * @throws \Eloquent\Composer\NpmBridge\Exception\NpmCommandFailedException
     * @throws \Eloquent\Composer\NpmBridge\Exception\NpmNotFoundException
     */
    public function testInstallRootDevDependenciesInDevMode(): void
    {
        $this->rootPackage->setDevRequires([$this->linkRoot3->getTarget() => $this->linkRoot3]);
        $this->packages = [];
        $this->bridge->install($this->composer, true);

        self::assertSame([[null, true, null]], $this->installCalls);
    }

    /**
     * @return void
     * @throws \Eloquent\Composer\NpmBridge\Exception\NpmCommandFailedException
     * @throws \Eloquent\Composer\NpmBridge\Exception\NpmNotFoundException
     */
    public function testInstallRootDevDependenciesInProductionMode(): void
    {
        $this->rootPackage->setDevRequires([$this->linkRoot3->getTarget() => $this->linkRoot3]);
        $this->packages = [];
        $this->bridge->install($this->composer, false);

        self::assertSame([], $this->installCalls);
    }

    /**
     * @return void
     * @throws \Eloquent\Composer\NpmBridge\Exception\NpmCommandFailedException
     * @throws \Eloquent\Composer\NpmBridge\Exception\NpmNotFoundException
     */
    public function testInstallWithRootTimeout(): void
    {
        $this->rootPackage->setRequires([$this->linkRoot3->getTarget() => $this->linkRoot3]);
        $this->rootPackage->setExtra([
            NpmBridge::EXTRA_KEY => [
                NpmBridge::EXTRA_KEY_TIMEOUT => 111,
            ],
        ]);

        $this->bridge->install($this->composer, false);

        self::assertSame([[null, false, 111]], $this->installCalls);
    }

    /**
     * @return void
     * @throws \Eloquent\Composer\NpmBridge\Exception\NpmCommandFailedException
     * @throws \Eloquent\Composer\NpmBridge\Exception\NpmNotFoundException
     */
    public function testInstallWithDependencyTimeout(): void
    {
        $this->rootPackage->setRequires([$this->linkRoot3->getTarget() => $this->linkRoot3]);
        $this->packages = [$this->packageA, $this->packageB];
        $this->packageA->setExtra([
            NpmBridge::EXTRA_KEY => [
                NpmBridge::EXTRA_KEY_TIMEOUT => 111,
            ],
        ]);

        $this->bridge->install($this->composer);

        self::assertSame([
            ['write', '<info>Installing NPM dependencies for root project</info>'],
            ['install', null, true, null],
            ['write', '<info>Installing NPM dependencies for Composer dependencies</info>'],
            ['write', '<info>Installing NPM dependencies for vendorA/packageA</info>'],
            ['install', '/path/to/install/a', false, 111],
            ['write', '<info>Installing NPM dependencies for vendorB/packageB</info>'],
            ['install', '/path/to/install/b', false, null],
        ], $this->calls);
    }

    /**
     * @return void
     * @throws \Eloquent\Composer\NpmBridge\Exception\NpmCommandFailedException
     * @throws \Eloquent\Composer\NpmBridge\Exception\NpmNotFoundException
     */
    public function testInstallRootFailureWhenUnavailable(): void
    {
        $this->available = false;
        $expected = new NpmNotFoundException();
        $this->installFailure = $expected;
        $this->rootPackage->setRequires([$this->linkRoot3->getTarget() => $this->linkRoot3]);

        $this->expectExceptionObject($expected);
        $this->bridge->install($this->composer, false);
    }

    /**
     * @return void
     * @throws \Eloquent\Composer\NpmBridge\Exception\NpmCommandFailedException
     * @throws \Eloquent\Composer\NpmBridge\Exception\NpmNotFoundException
     */
    public function testInstallRootOptionalWhenUnavailable(): void
    {
        $this->available = false;
        $this->rootPackage->setRequires([$this->linkRoot3->getTarget() => $this->linkRoot3]);
        $this->rootPackage->setExtra([
            NpmBridge::EXTRA_KEY => [
                NpmBridge::EXTRA_KEY_OPTIONAL => true,
            ],
        ]);

        $this->bridge->install($this->composer, false);

        self::assertSame([
            ['write', '<info>Installing NPM dependencies for root project</info>'],
            ['write', 'Skipping as NPM is unavailable'],
            ['write', '<info>Installing NPM dependencies for Composer dependencies</info>'],
            ['write', 'Nothing to install'],
        ], $this->calls);
        self::assertSame([], $this->installCalls);
    }

    /**
     * @return void
     * @throws \Eloquent\Composer\NpmBridge\Exception\NpmCommandFailedException
     * @throws \Eloquent\Composer\NpmBridge\Exception\NpmNotFoundException
     */
    public function testInstallRootOptionalWhenAvailable(): void
    {
        $this->available = true;
        $this->rootPackage->setRequires([$this->linkRoot3->getTarget() => $this->linkRoot3]);
        $this->rootPackage->setExtra([
            NpmBridge::EXTRA_KEY => [
                NpmBridge::EXTRA_KEY_OPTIONAL => true,
            ],
        ]);

        $this->bridge->install($this->composer, false);

        self::assertSame([
            ['write', '<info>Installing NPM dependencies for root project</info>'],
            ['install', null, false, null],
            ['write', '<info>Installing NPM dependencies for Composer dependencies</info>'],
            ['write', 'Nothing to install'],
        ], $this->calls);
    }

    /**
     * @return void
     * @throws \Eloquent\Composer\NpmBridge\Exception\NpmCommandFailedException
     * @throws \Eloquent\Composer\NpmBridge\Exception\NpmNotFoundException
     */
    public function testInstallDependencyFailureWhenUnavailable(): void
    {
        $this->available = false;
        $expected = new NpmNotFoundException();
        $this->installFailure = $expected;
        $this->packages = [$this->packageA, $this->packageB];

        $this->expectExceptionObject($expected);
        $this->bridge->install($this->composer, false);
    }

    /**
     * @return void
     * @throws \Eloquent\Composer\NpmBridge\Exception\NpmCommandFailedException
     * @throws \Eloquent\Composer\NpmBridge\Exception\NpmNotFoundException
     */
    public function testInstallDependencyOptionalWhenUnavailable(): void
    {
        $this->available = false;
        $this->packages = [$this->packageA, $this->packageB];
        $this->packageA->setExtra([
            NpmBridge::EXTRA_KEY => [
                NpmBridge::EXTRA_KEY_OPTIONAL => true,
            ],
        ]);
        $this->packageB->setExtra([
            NpmBridge::EXTRA_KEY => [
                NpmBridge::EXTRA_KEY_OPTIONAL => true,
            ],
        ]);

        $this->bridge->install($this->composer, false);

        self::assertSame([
            ['write', '<info>Installing NPM dependencies for root project</info>'],
            ['write', 'Nothing to install'],
            ['write', '<info>Installing NPM dependencies for Composer dependencies</info>'],
            ['write', 'Skipping optional NPM dependencies for vendorA/packageA as NPM is unavailable'],
            ['write', 'Skipping optional NPM dependencies for vendorB/packageB as NPM is unavailable'],
        ], $this->calls);
        self::assertSame([], $this->installCalls);
    }

    /**
     * @return void
     * @throws \Eloquent\Composer\NpmBridge\Exception\NpmCommandFailedException
     * @throws \Eloquent\Composer\NpmBridge\Exception\NpmNotFoundException
     */
    public function testInstallDependencyOptionalWhenAvailable(): void
    {
        $this->available = true;
        $this->packages = [$this->packageA, $this->packageB];
        $this->packageA->setExtra([
            NpmBridge::EXTRA_KEY => [
                NpmBridge::EXTRA_KEY_OPTIONAL => true,
            ],
        ]);
        $this->packageB->setExtra([
            NpmBridge::EXTRA_KEY => [
                NpmBridge::EXTRA_KEY_OPTIONAL => true,
            ],
        ]);

        $this->bridge->install($this->composer, false);

        self::assertSame([
            ['write', '<info>Installing NPM dependencies for root project</info>'],
            ['write', 'Nothing to install'],
            ['write', '<info>Installing NPM dependencies for Composer dependencies</info>'],
            ['write', '<info>Installing NPM dependencies for vendorA/packageA</info>'],
            ['install', '/path/to/install/a', false, null],
            ['write', '<info>Installing NPM dependencies for vendorB/packageB</info>'],
            ['install', '/path/to/install/b', false, null],
        ], $this->calls);
    }

    /**
     * @return void
     * @throws \Eloquent\Composer\NpmBridge\Exception\NpmCommandFailedException
     * @throws \Eloquent\Composer\NpmBridge\Exception\NpmNotFoundException
     */
    public function testInstallNothing(): void
    {
        $this->rootPackage->setRequires([
            $this->linkRoot1->getTarget() => $this->linkRoot1,
            $this->linkRoot2->getTarget() => $this->linkRoot2,
        ]);
        $this->packages = [];
        $this->bridge->install($this->composer);

        self::assertSame([
            ['write', '<info>Installing NPM dependencies for root project</info>'],
            ['write', 'Nothing to install'],
            ['write', '<info>Installing NPM dependencies for Composer dependencies</info>'],
            ['write', 'Nothing to install'],
        ], $this->calls);
    }

    /**
     * @return void
     * @throws \Eloquent\Composer\NpmBridge\Exception\NpmCommandFailedException
     * @throws \Eloquent\Composer\NpmBridge\Exception\NpmNotFoundException
     */
    public function testUpdate(): void
    {
        $this->rootPackage->setRequires([
            $this->linkRoot1->getTarget() => $this->linkRoot1,
            $this->linkRoot2->getTarget() => $this->linkRoot2,
            $this->linkRoot3->getTarget() => $this->linkRoot3,
        ]);
        $this->packages = [$this->packageA, $this->packageB];
        $this->bridge->update($this->composer);

        self::assertSame([
            ['write', '<info>Updating NPM dependencies for root project</info>'],
            ['update', null, null],
            ['install', null, true, null],
            ['write', '<info>Installing NPM dependencies for Composer dependencies</info>'],
            ['write', '<info>Installing NPM dependencies for vendorA/packageA</info>'],
            ['install', '/path/to/install/a', false, null],
            ['write', '<info>Installing NPM dependencies for vendorB/packageB</info>'],
            ['install', '/path/to/install/b', false, null],
        ], $this->calls);
    }

    /**
     * @return void
     * @throws \Eloquent\Composer\NpmBridge\Exception\NpmCommandFailedException
     * @throws \Eloquent\Composer\NpmBridge\Exception\NpmNotFoundException
     */
    public function testUpdateNothing(): void
    {
        $this->rootPackage->setRequires([
            $this->linkRoot1->getTarget() => $this->linkRoot1,
            $this->linkRoot2->getTarget() => $this->linkRoot2,
        ]);
        $this->packages = [];
        $this->bridge->update($this->composer);

        self::assertSame([
            ['write', '<info>Updating NPM dependencies for root project</info>'],
            ['write', 'Nothing to update'],
            ['write', '<info>Installing NPM dependencies for Composer dependencies</info>'],
            ['write', 'Nothing to install'],
        ], $this->calls);
    }

    public function testIsDependantPackage(): void
    {
        $this->packageA->setRequires([$this->linkRoot3->getTarget() => $this->linkRoot3]);
        $this->packageB->setDevRequires([$this->linkRoot3->getTarget() => $this->linkRoot3]);

        $this->assertTrue($this->bridge->isDependantPackage($this->packageA));
        $this->assertFalse($this->bridge->isDependantPackage($this->packageB));
        $this->assertTrue($this->bridge->isDependantPackage($this->packageA, false));
        $this->assertFalse($this->bridge->isDependantPackage($this->packageB, false));
        $this->assertTrue($this->bridge->isDependantPackage($this->packageA, true));
        $this->assertTrue($this->bridge->isDependantPackage($this->packageB, true));
    }
}
