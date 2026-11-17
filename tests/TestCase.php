<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        // Pages include @vite(...) asset tags. Tests check the HTML Laravel
        // produces, so they should not depend on `npm run build` having run.
        $this->withoutVite();
    }
}
