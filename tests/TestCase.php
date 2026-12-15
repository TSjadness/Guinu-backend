<?php

namespace Tests;

use App\Services\Catalog\SettingsService;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        // O cache estático de settings não vê o RefreshDatabase; zera entre testes
        // para não vazar configuração (ex.: transportadora ativa) de um teste a outro.
        SettingsService::flush();
    }
}
