<?php

namespace Tests;

use Illuminate\Filesystem\Filesystem;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Facades\ParallelTesting;
use Illuminate\Support\Str;

abstract class TestCase extends BaseTestCase
{
    private string $fakeDiskToken;

    protected function setUp(): void
    {
        parent::setUp();
        // Storage::fake otherwise reuses the same directory across sequential tests.
        $this->fakeDiskToken = 'isolated_'.str_replace('-', '', (string) Str::uuid());
        ParallelTesting::resolveTokenUsing(fn () => $this->fakeDiskToken);
    }

    protected function tearDown(): void
    {
        $root = storage_path('framework/testing/disks/local_test_'.$this->fakeDiskToken);
        $cleaned = ! is_dir($root) || (new Filesystem)->deleteDirectory($root);
        parent::tearDown();
        if (! $cleaned) {
            throw new \RuntimeException('Unable to remove the isolated synthetic test disk: '.$root);
        }
    }
}
