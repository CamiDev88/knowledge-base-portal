<?php

declare(strict_types=1);

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        // Rendering a view must not depend on compiled front-end assets:
        // `npm run build` happens in the Docker image, and CI runs the suite
        // without Node installed at all.
        $this->withoutVite();
    }
}
