<?php

namespace Workbench\App\Filament\Pages;

use Filament\Auth\Pages\Login;

/**
 * Fills in the demo account, so trying the plugin takes one click.
 */
class DemoLogin extends Login
{
    public function mount(): void
    {
        parent::mount();

        $this->form->fill(['email' => 'demo@example.com', 'password' => 'password', 'remember' => true]);
    }
}
