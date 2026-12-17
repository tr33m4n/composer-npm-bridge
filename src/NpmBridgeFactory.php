<?php

namespace Eloquent\Composer\NpmBridge;

use Composer\IO\IOInterface;

/**
 * Creates NPM bridges.
 */
class NpmBridgeFactory
{
    /**
     * Create a new NPM bridge factory.
     *
     * @return self The newly created factory.
     */
    public static function create(): self
    {
        return new self(
            new NpmVendorFinder(),
            NpmClient::create()
        );
    }

    /**
     * Construct a new NPM bridge factory.
     *
     * @access private
     *
     * @param NpmVendorFinder $vendorFinder The vendor finder to use.
     * @param NpmClient       $client       The client to use.
     */
    public function __construct(
        private readonly NpmVendorFinder $vendorFinder,
        private readonly NpmClient $client,
    ) {
    }

    /**
     * Construct a new Composer NPM bridge plugin.
     *
     * @param \Composer\IO\IOInterface $io The i/o interface to use.
     */
    public function createBridge(IOInterface $io): NpmBridge
    {
        return new NpmBridge($io, $this->vendorFinder, $this->client);
    }
}
