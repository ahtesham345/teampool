<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        // public/build is git-ignored: tests must pass from a fresh clone without `npm run build`.
        $this->withoutVite();
    }
}
