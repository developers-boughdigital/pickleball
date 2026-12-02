<?php

namespace Tests;

use App\Support\Installer;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        // Run as installed even without a .env; InstallerTest puts the real check back.
        $this->app->instance(Installer::class, new class extends Installer
        {
            public function installed(): bool
            {
                return true;
            }
        });
    }
}
