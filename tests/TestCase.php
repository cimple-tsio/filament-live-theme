<?php

namespace FilamentLiveTheme\Tests;

use Closure;
use Filament\Facades\Filament;
use FilamentLiveTheme\LiveThemePlugin;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Orchestra\Testbench\Concerns\WithWorkbench;
use Orchestra\Testbench\TestCase as Orchestra;
use Workbench\App\Models\User;

abstract class TestCase extends Orchestra
{
    use RefreshDatabase;
    use WithWorkbench;

    protected $enablesPackageDiscoveries = true;

    protected function defineEnvironment($app): void
    {
        $app['config']->set('auth.providers.users.model', User::class);
    }

    protected function plugin(): LiveThemePlugin
    {
        /** @var LiveThemePlugin */
        return Filament::getPanel('demo')->getPlugin('live-theme');
    }

    protected function signIn(bool|Closure $canEdit = true): User
    {
        $user = User::query()->create(['name' => 'Ada', 'email' => 'ada@example.com', 'password' => 'password']);
        $this->plugin()->authorize($canEdit);
        $this->actingAs($user);

        return $user;
    }
}
