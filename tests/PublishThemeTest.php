<?php

namespace FilamentLiveTheme\Tests;

use FilamentLiveTheme\Models\LiveTheme;
use Illuminate\Support\Facades\Schema;
use Workbench\App\Models\User;

class PublishThemeTest extends TestCase
{
    private const THEME = ['styles' => ['sidebar' => ['base' => ['light' => ['background' => '#112233']]]], 'customCss' => '.x{color:red}'];

    public function test_an_editor_publishes_a_theme_that_every_visitor_gets(): void
    {
        $this->signIn();

        $this->putJson('/live-theme', ['theme' => self::THEME])->assertOk()->assertJsonPath('theme.styles', self::THEME['styles']);

        auth()->logout();
        $this->get('/login')->assertOk()->assertSee('.fi-sidebar{background-color:#112233', false)->assertSee('.x{color:red}', false);
    }

    public function test_publishing_again_replaces_the_theme(): void
    {
        $this->signIn();

        $this->putJson('/live-theme', ['theme' => self::THEME])->assertOk();
        $this->get('/')->assertSee('#112233', false);
        $this->putJson('/live-theme', ['theme' => ['styles' => [], 'customCss' => '']])->assertOk();

        $this->get('/')->assertDontSee('#112233', false);
        $this->assertSame(1, LiveTheme::query()->count());
    }

    public function test_users_who_may_not_edit_get_no_editor_and_cannot_publish(): void
    {
        $this->signIn(canEdit: fn (User $user): bool => $user->email === 'someone-else@example.com');

        $this->get('/')->assertOk()->assertDontSee('live-theme-editor', false);
        $this->putJson('/live-theme', ['theme' => self::THEME])->assertForbidden();
        $this->assertSame(0, LiveTheme::query()->count());
    }

    public function test_guests_cannot_publish(): void
    {
        $this->putJson('/live-theme', ['theme' => self::THEME])->assertUnauthorized();
    }

    public function test_without_an_authorization_rule_nobody_can_edit_outside_local(): void
    {
        $this->signIn();
        $plugin = $this->plugin();
        (fn () => $this->authorization = null)->call($plugin);

        $this->assertFalse($plugin->canEdit());

        $this->app['env'] = 'local';
        $this->assertTrue($plugin->canEdit());
    }

    public function test_custom_css_can_be_switched_off(): void
    {
        $this->signIn();
        $this->putJson('/live-theme', ['theme' => self::THEME])->assertOk();
        $this->plugin()->customCss(false);

        $this->get('/')->assertSee('#112233', false)->assertDontSee('.x{color:red}', false);
        $this->putJson('/live-theme', ['theme' => self::THEME])->assertOk()->assertJsonPath('theme.customCss', '');
    }

    public function test_custom_css_that_loads_files_is_rejected(): void
    {
        $this->signIn();

        $this->putJson('/live-theme', ['theme' => ['styles' => [], 'customCss' => 'body{background:url(https://example.com)}']])
            ->assertUnprocessable()->assertJsonValidationErrors('theme.customCss');
        $this->assertSame(0, LiveTheme::query()->count());
    }

    public function test_unsafe_css_already_in_the_database_is_not_shown(): void
    {
        LiveTheme::query()->create(['panel' => 'demo', 'theme' => ['styles' => [], 'customCss' => '@import "https://example.com/x.css";']]);

        $this->get('/login')->assertOk()->assertDontSee('example.com/x.css', false);
    }

    public function test_the_panel_still_works_before_migrating(): void
    {
        Schema::drop('live_themes');

        $this->get('/login')->assertOk();
    }
}
