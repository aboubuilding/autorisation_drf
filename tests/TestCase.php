<?php

namespace Tests;

use App\Models\Parametre;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Facades\Storage;

abstract class TestCase extends BaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('archive');
        Storage::fake('local');
        Parametre::viderCache();
    }
}
