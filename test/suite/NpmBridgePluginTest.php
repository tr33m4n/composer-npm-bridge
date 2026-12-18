<?php

namespace Eloquent\Composer\NpmBridge;

use Composer\Composer;
use Composer\IO\NullIO;
use Composer\Script\Event;
use Composer\Script\ScriptEvents;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

class NpmBridgePluginTest extends TestCase
{
    private NpmBridgeFactory&MockObject $bridgeFactory;

    private NpmBridge&MockObject $bridge;

    private NpmBridgePlugin $plugin;

    private Composer $composer;

    private NullIO $io;

    private string | false $previousDisableSetting;

    protected function setUp(): void
    {
        $this->bridgeFactory = $this->createMock(NpmBridgeFactory::class);
        $this->bridge = $this->createMock(NpmBridge::class);
        $this->plugin = new NpmBridgePlugin($this->bridgeFactory);
        $this->composer = new Composer();
        $this->io = new NullIO();
        $this->previousDisableSetting = getenv('COMPOSER_NPM_BRIDGE_DISABLE');
    }

    protected function tearDown(): void
    {
        putenv($this->previousDisableSetting === false
            ? 'COMPOSER_NPM_BRIDGE_DISABLE'
            : 'COMPOSER_NPM_BRIDGE_DISABLE=' . $this->previousDisableSetting);
    }

    public function testConstructorWithoutArguments(): void
    {
        self::assertInstanceOf(NpmBridgePlugin::class, new NpmBridgePlugin());
    }

    public function testActivate(): void
    {
        $this->bridgeFactory->expects(self::never())->method('createBridge');

        $this->plugin->activate($this->composer, $this->io);

        foreach ([NpmBridge::class, NpmBridgeFactory::class, NpmClient::class, NpmVendorFinder::class] as $class) {
            self::assertTrue(class_exists($class, false));
        }
    }

    public function testGetSubscribedEvents(): void
    {
        putenv('COMPOSER_NPM_BRIDGE_DISABLE=1');
        self::assertSame([], NpmBridgePlugin::getSubscribedEvents());

        putenv('COMPOSER_NPM_BRIDGE_DISABLE');

        self::assertSame([
            ScriptEvents::POST_INSTALL_CMD => ['onPostInstallCmd', 1],
            ScriptEvents::POST_UPDATE_CMD => ['onPostUpdateCmd', 1],
        ], NpmBridgePlugin::getSubscribedEvents());
    }

    /**
     * @return void
     * @throws \Eloquent\Composer\NpmBridge\Exception\NpmCommandFailedException
     * @throws \Eloquent\Composer\NpmBridge\Exception\NpmNotFoundException
     */
    public function testOnPostInstallCmd(): void
    {
        $this->bridgeFactory->expects(self::once())->method('createBridge')
            ->with($this->io)->willReturn($this->bridge);

        $this->bridge->expects(self::once())->method('install')->with($this->composer, true);

        $this->plugin->onPostInstallCmd(new Event(ScriptEvents::POST_INSTALL_CMD, $this->composer, $this->io, true));
    }

    /**
     * @return void
     * @throws \Eloquent\Composer\NpmBridge\Exception\NpmCommandFailedException
     * @throws \Eloquent\Composer\NpmBridge\Exception\NpmNotFoundException
     */
    public function testOnPostInstallCmdProductionMode(): void
    {
        $this->bridgeFactory->expects(self::once())->method('createBridge')
            ->with($this->io)->willReturn($this->bridge);

        $this->bridge->expects(self::once())->method('install')->with($this->composer, false);

        $this->plugin->onPostInstallCmd(new Event(ScriptEvents::POST_INSTALL_CMD, $this->composer, $this->io, false));
    }

    /**
     * @return void
     * @throws \Eloquent\Composer\NpmBridge\Exception\NpmCommandFailedException
     * @throws \Eloquent\Composer\NpmBridge\Exception\NpmNotFoundException
     */
    public function testOnPostUpdateCmd(): void
    {
        $this->bridgeFactory->expects(self::once())->method('createBridge')
            ->with($this->io)->willReturn($this->bridge);

        $this->bridge->expects(self::once())->method('update')->with($this->composer);

        $this->plugin->onPostUpdateCmd(new Event(ScriptEvents::POST_UPDATE_CMD, $this->composer, $this->io));
    }
}
