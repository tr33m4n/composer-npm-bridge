<?php

namespace Eloquent\Composer\NpmBridge;

use Composer\Composer;
use Composer\IO\NullIO;
use Composer\Package\Link;
use Composer\Package\Package;
use Composer\Repository\InstalledArrayRepository;
use Composer\Repository\RepositoryManager;
use Composer\Semver\Constraint\Constraint;
use PHPUnit\Framework\TestCase;

class NpmVendorFinderTest extends TestCase
{
    private NpmVendorFinder $finder;
    private Composer $composer;
    private NpmBridge $bridge;
    private Package $packageA;
    private Package $packageB;
    private Package $packageC;
    private Package $packageD;

    protected function setUp(): void
    {
        $this->finder = new NpmVendorFinder();

        $this->composer = new Composer();
        $repositoryManager = $this->createStub(RepositoryManager::class);
        $localRepository = new InstalledArrayRepository();

        $this->bridge = NpmBridgeFactory::create()->createBridge(new NullIO());

        $this->packageA = new Package('vendorA/packageA', '1.0.0.0', '1.0.0');
        $this->packageB = new Package('vendorB/packageB', '1.0.0.0', '1.0.0');
        $this->packageC = new Package('vendorC/packageC', '1.0.0.0', '1.0.0');
        $this->packageD = new Package('vendorD/packageD', '1.0.0.0', '1.0.0');

        $linkA1 = new Link('vendorA/packageA', 'vendorX/packageX', new Constraint('=', '1.0.0.0'));
        $linkA2 = new Link('vendorA/packageA', 'vendorY/packageY', new Constraint('=', '1.0.0.0'));
        $linkB1 = new Link('vendorB/packageB', 'vendorZ/packageZ', new Constraint('=', '1.0.0.0'));
        $linkB2 = new Link('vendorB/packageB', 'eloquent/composer-npm-bridge', new Constraint('=', '1.0.0.0'));
        $linkC1 = new Link('vendorC/packageC', 'vendorZ/packageZ', new Constraint('=', '1.0.0.0'));
        $linkC2 = new Link('vendorC/packageC', 'eloquent/composer-npm-bridge', new Constraint('=', '1.0.0.0'));
        $linkD1 = new Link('vendorD/packageD', 'eloquent/composer-npm-bridge', new Constraint('=', '1.0.0.0'));
        $linkD2 = new Link('vendorD/packageD', 'vendorZ/packageZ', new Constraint('=', '1.0.0.0'));

        $this->composer->setRepositoryManager($repositoryManager);
        $repositoryManager->method('getLocalRepository')->willReturn($localRepository);

        $localRepository->addPackage($this->packageA);
        $localRepository->addPackage($this->packageB);
        $localRepository->addPackage($this->packageC);
        $localRepository->addPackage($this->packageD);

        $this->packageA->setRequires([
            $linkA1->getTarget() => $linkA1,
            $linkA2->getTarget() => $linkA2,
        ]);
        $this->packageB->setRequires([
            $linkB1->getTarget() => $linkB1,
            $linkB2->getTarget() => $linkB2,
        ]);
        $this->packageC->setDevRequires([
            $linkC1->getTarget() => $linkC1,
            $linkC2->getTarget() => $linkC2,
        ]);
        $this->packageD->setRequires([
            $linkD1->getTarget() => $linkD1,
            $linkD2->getTarget() => $linkD2,
        ]);
    }

    public function testFind(): void
    {
        $this->assertSame([$this->packageB, $this->packageD], $this->finder->find($this->composer, $this->bridge));
    }
}
