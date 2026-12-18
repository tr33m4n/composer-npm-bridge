<?php

namespace Eloquent\Composer\NpmBridge;

use Composer\Composer;
use Composer\IO\IOInterface;
use Composer\Package\PackageInterface;

/**
 * Manages NPM installs, and updates for Composer projects.
 */
class NpmBridge
{
    public const EXTRA_KEY = 'npm-bridge';
    public const EXTRA_KEY_OPTIONAL = 'optional';
    public const EXTRA_KEY_TIMEOUT = 'timeout';

    /**
     * Construct a new Composer NPM bridge plugin.
     *
     * @access private
     *
     * @param \Composer\IO\IOInterface $io The i/o interface to use.
     * @param NpmVendorFinder $vendorFinder The vendor finder to use.
     * @param NpmClient $client The NPM client to use.
     */
    public function __construct(
        private readonly IOInterface $io,
        private readonly NpmVendorFinder $vendorFinder,
        private readonly NpmClient $client,
    ) {
    }

    /**
     * Install NPM dependencies for a Composer project and its dependencies.
     *
     * @param \Composer\Composer $composer The main Composer object.
     * @param bool $isDevMode True if dev mode is enabled.
     *
     * @throws \Eloquent\Composer\NpmBridge\Exception\NpmNotFoundException      If the npm executable cannot be located.
     * @throws \Eloquent\Composer\NpmBridge\Exception\NpmCommandFailedException If the operation fails.
     */
    public function install(Composer $composer, bool $isDevMode = true): void
    {
        $this->io->write(
            '<info>Installing NPM dependencies for root project</info>'
        );

        $package = $composer->getPackage();

        if ($this->isDependantPackage($package, $isDevMode)) {
            $isNpmAvailable = $this->client->isAvailable();
            $extra = $package->getExtra();

            if (!$isNpmAvailable && $this->isPackageOptional($extra)) {
                $this->io->write('Skipping as NPM is unavailable');
            } else {
                $this->client
                    ->install(null, $isDevMode, $this->packageTimeout($extra));
            }
        } else {
            $this->io->write('Nothing to install');
        }

        $this->installForVendors($composer);
    }

    /**
     * Update NPM dependencies for a Composer project and its dependencies.
     *
     * @param \Composer\Composer $composer The main Composer object.
     *
     * @throws \Eloquent\Composer\NpmBridge\Exception\NpmNotFoundException      If the npm executable cannot be located.
     * @throws \Eloquent\Composer\NpmBridge\Exception\NpmCommandFailedException If the operation fails.
     */
    public function update(Composer $composer): void
    {
        $this->io->write(
            '<info>Updating NPM dependencies for root project</info>'
        );

        $package = $composer->getPackage();

        if ($this->isDependantPackage($package, true)) {
            $timeout = $this->packageTimeout($package->getExtra());

            $this->client->update(null, $timeout);
            $this->client->install(null, true, $timeout);
        } else {
            $this->io->write('Nothing to update');
        }

        $this->installForVendors($composer);
    }

    /**
     * Returns true if the supplied package requires the Composer NPM bridge.
     *
     * @param \Composer\Package\PackageInterface $package The package to inspect.
     * @param bool $includeDevDependencies True if the dev dependencies should also be inspected.
     *
     * @return bool True if the package requires the bridge.
     */
    public function isDependantPackage(
        PackageInterface $package,
        bool $includeDevDependencies = false
    ): bool {
        foreach ($package->getRequires() as $link) {
            if ('eloquent/composer-npm-bridge' === $link->getTarget()) {
                return true;
            }
        }

        if ($includeDevDependencies) {
            foreach ($package->getDevRequires() as $link) {
                if ('eloquent/composer-npm-bridge' === $link->getTarget()) {
                    return true;
                }
            }
        }

        return false;
    }

    /**
     * @throws \Eloquent\Composer\NpmBridge\Exception\NpmCommandFailedException
     * @throws \Eloquent\Composer\NpmBridge\Exception\NpmNotFoundException
     */
    private function installForVendors(Composer $composer): void
    {
        $this->io->write(
            '<info>Installing NPM dependencies for Composer dependencies</info>'
        );

        $packages = $this->vendorFinder->find($composer, $this);

        if (count($packages) > 0) {
            $isNpmAvailable = $this->client->isAvailable();
            $installationManager = $composer->getInstallationManager();

            foreach ($packages as $package) {
                $extra = $package->getExtra();

                if (!$isNpmAvailable && $this->isPackageOptional($extra)) {
                    $this->io->write(
                        sprintf(
                            'Skipping optional NPM dependencies for %s as NPM' .
                            ' is unavailable',
                            $package->getPrettyName()
                        )
                    );

                    continue;
                }

                $this->io->write(
                    sprintf(
                        '<info>Installing NPM dependencies for %s</info>',
                        $package->getPrettyName()
                    )
                );

                $this->client->install(
                    $installationManager->getInstallPath($package),
                    false,
                    $this->packageTimeout($extra)
                );
            }
        } else {
            $this->io->write('Nothing to install');
        }
    }

    /**
     * @param array<mixed> $extra
     */
    private function packageTimeout(array $extra): ?int
    {
        $options = $extra[self::EXTRA_KEY] ?? null;

        if (!is_array($options)) {
            return null;
        }

        $timeout = $options[self::EXTRA_KEY_TIMEOUT] ?? null;

        return is_scalar($timeout) ? intval($timeout) : null;
    }

    /**
     * @param array<mixed> $extra
     */
    private function isPackageOptional(array $extra): bool
    {
        $options = $extra[self::EXTRA_KEY] ?? null;

        return is_array($options) && !empty($options[self::EXTRA_KEY_OPTIONAL]);
    }
}
