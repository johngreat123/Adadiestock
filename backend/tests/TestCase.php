<?php

namespace Tests;

use App\Support\CurrentShop;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        CurrentShop::set(null); // each test starts outside any shop
    }
}
