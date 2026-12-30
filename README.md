# Filament Live Theme

Click any part of your Filament panel and restyle it live, straight from the browser. No build step, no PHP.

## Install

Requires PHP 8.3 and Filament 5.

```bash
composer require cimple-tsio/filament-live-theme
php artisan migrate
php artisan filament:assets
```

Add the plugin to your panel, and say who may change the theme:

```php
use FilamentLiveTheme\LiveThemePlugin;

$panel->plugin(
    LiveThemePlugin::make()->authorize(fn ($user) => $user->is_admin)
);
```

Without `authorize()`, the editor only appears in the `local` environment. The published theme always applies to everyone.

## Use

Press **Customize** in the bottom corner, then click something on the page.

- **Select** picks things to style. **Browse** lets you use the page normally, for example to open another page.
- Colours belong to light or dark mode, whichever you are looking at. Sizes, fonts and shadows apply to both.
- Your draft stays in your browser tab until you press **Publish**.
- **Themes** has starter themes, and lets you export a theme and import it into another project.

## Good to know

- Custom CSS can load outside images and hide parts of the page. Turn it off with `LiveThemePlugin::make()->customCss(false)`.
- Fonts other than Inter and System are loaded from [Bunny Fonts](https://fonts.bunny.net).
- Automatic button text colour needs a browser from 2024 or later.
- Each panel has its own theme.

## Develop

```bash
composer install
composer demo   # a demo shop at http://127.0.0.1:8000, login is filled in
composer test
```
