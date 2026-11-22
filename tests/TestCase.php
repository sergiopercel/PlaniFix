<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Facades\Http;

abstract class TestCase extends BaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        // Ningún test puede llamar a una API real (kDrive con el token del .env): si una petición no está
        // simulada con Http::fake(), el test falla en lugar de conectarse.
        Http::preventStrayRequests();
    }
}
