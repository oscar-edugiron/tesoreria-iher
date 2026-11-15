<?php

namespace Tests\Feature;

use Tests\TestCase;

class ApplicationConfigurationTest extends TestCase
{
    public function test_dates_use_the_honduras_timezone(): void
    {
        $this->assertSame('America/Tegucigalpa', config('app.timezone'));
        $this->assertSame('America/Tegucigalpa', now()->getTimezone()->getName());
    }
}
