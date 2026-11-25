<?php

namespace Modules\Identity\Tests\Feature\Providers;

use Modules\Identity\Providers\IdentityServiceProvider;
use Modules\Identity\Providers\RouteServiceProvider;
use Nwidart\Modules\Contracts\RepositoryInterface;
use Nwidart\Modules\Laravel\Module;
use Tests\TestCase;

class IdentityServiceProviderTest extends TestCase
{
    public function test_enabled_identity_module_loads_its_providers_from_its_manifest(): void
    {
        $module = $this->app->make(RepositoryInterface::class)->find('Identity');

        $this->assertInstanceOf(Module::class, $module);
        $this->assertTrue($module->isEnabled());
        $this->assertInstanceOf(IdentityServiceProvider::class, $this->app->getProvider(IdentityServiceProvider::class));
        $this->assertInstanceOf(RouteServiceProvider::class, $this->app->getProvider(RouteServiceProvider::class));
    }
}
