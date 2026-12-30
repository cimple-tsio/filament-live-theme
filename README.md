# Filament Live Theme

Click any part of your Filament panel and restyle it live, straight from the browser. No build step and no theme files to edit.

![Clicking a button in a Filament panel, changing its colours and corners, trying the starter themes and publishing](art/demo.gif)

## Features

- **Click to style:** pick the sidebar, buttons, tables, cards, inputs, menus, modals and more, right on the page.
- **Live preview:** colours, gradients, fonts, corners, shadows and spacing change as you drag.
- **Light and dark mode:** each has its own colours.
- **Private drafts:** nobody else sees your changes until you publish. Undo and redo included.
- **Starter themes:** begin with Harbor, Gazette or Sorbet.
- **Portable:** export a theme and import it into another project.
- **Custom CSS:** for everything the controls don't cover.

## Requirements

- PHP 8.3 or later
- Filament 4 or 5

## Installation

```bash
composer require cimple-tsio/filament-live-theme
php artisan migrate
php artisan filament:assets
```

Add the plugin to your panel provider and choose who may change the theme:

```php
use FilamentLiveTheme\LiveThemePlugin;

public function panel(Panel $panel): Panel
{
    return $panel
        // ...
        ->plugin(
            LiveThemePlugin::make()
                ->authorize(fn ($user) => $user->is_admin)
        );
}
```

Replace `is_admin` with your own check. Without `authorize()`, the editor only appears in the `local` environment. The published theme always applies to everyone.

## Usage

1. Press **Customize** in the bottom corner of your panel.
2. Click something on the page and change it.
3. Press **Publish** to make it live for everyone.

Use **Browse** to move around the panel normally, and **Select** to go back to picking things. Colours apply to the mode you are looking at, light or dark. Sizes, fonts and shadows apply to both.

## Configuration

Themes, including imported files, are checked on the server: only known settings with valid values are kept, and they can never add HTML or scripts.

Custom CSS cannot load anything: `url()` and `@import` are rejected. It can still hide or move parts of the page, so only give access to people you trust, and read the CSS tab after importing someone else's file. To turn custom CSS off:

```php
LiveThemePlugin::make()->customCss(false)
```

## Good to know

- Each panel has its own theme.
- Every font you pick except System loads from [Bunny Fonts](https://fonts.bunny.net).
- If two people edit at once, the last one to publish wins.
- The editor works best on a computer screen.
- Automatic button text colour needs a browser from 2024 or later.

## Development

```bash
composer install
composer demo
composer test
```

`composer demo` starts a small demo shop at http://127.0.0.1:8000 with the login filled in.

## License

MIT. See [LICENSE.md](LICENSE.md).
