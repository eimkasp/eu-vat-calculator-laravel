<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Foundation\Testing\WithCachedConfig;
use Illuminate\Foundation\Testing\WithCachedRoutes;

abstract class TestCase extends BaseTestCase
{
    // Each worker reads the config files and registers the routes once, and keeps both in memory for its next tests.
    // Neither is written to bootstrap/cache, so no test can run on a cached config left there.
    use WithCachedConfig, WithCachedRoutes;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
    }
}
