<?php

namespace Eloquent\Composer\NpmBridge;

use Composer\Composer;
use Composer\IO\NullIO;
use Composer\Package\Link;
use Composer\Package\RootPackage;
use Composer\Semver\Constraint\Constraint;
use PHPUnit\Framework\TestCase;

class NpmBridgeFactoryTest extends TestCase
{
    /**
     * @return void
     * @throws \Eloquent\Composer\NpmBridge\Exception\NpmCommandFailedException
     * @throws \Eloquent\Composer\NpmBridge\Exception\NpmNotFoundException
     * @throws \PHPUnit\Framework\MockObject\Exception
     */
    public function testCreateBridge(): void
    {
        $io = new NullIO();
        $client = $this->createMock(NpmClient::class);
        $vendorFinder = $this->createMock(NpmVendorFinder::class);

        $factory = new NpmBridgeFactory($vendorFinder, $client);
        $bridge = $factory->createBridge($io);

        $composer = new Composer();
        $package = new RootPackage('vendor/package', '1.0.0.0', '1.0.0');
        $package->setRequires([
            'eloquent/composer-npm-bridge' => new Link(
                'vendor/package',
                'eloquent/composer-npm-bridge',
                new Constraint('=', '1.0.0.0')
            ),
        ]);

        $composer->setPackage($package);

        $client->method('isAvailable')->willReturn(true);
        $client->expects(self::once())->method('install')->with(null, true, null);
        $vendorFinder->expects(self::once())->method('find')->with($composer, $bridge)->willReturn([]);

        $bridge->install($composer);
    }

    public function testCreateDefaultFactory(): void
    {
        self::assertInstanceOf(NpmBridge::class, NpmBridgeFactory::create()->createBridge(new NullIO()));
    }
}
