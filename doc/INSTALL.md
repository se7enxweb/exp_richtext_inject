# Installing exp_richtext_inject

## Requirements

- Exponential 6.x (legacy kernel)
- PHP 7.4 to 8.6 with the `dom` and `libxml` extensions (`mbstring` is used when present)

## With Composer

```bash
composer require se7enxweb/exp_richtext_inject
```

The legacy installer puts the extension in `extension/exp_richtext_inject`.

## By hand

Clone or unpack the repository into `extension/exp_richtext_inject`:

```bash
git clone https://github.com/se7enxweb/exp_richtext_inject.git extension/exp_richtext_inject
```

## Activate

`settings/override/site.ini.append.php`:

```ini
[ExtensionSettings]
ActiveExtensions[]=exp_richtext_inject
```

Then:

```bash
php bin/php/ezpgenerateautoloads.php -e
php bin/php/ezcache.php --clear-all
```

Reload PHP-FPM so the new classes are seen. Persistent PHP workers (Exponential Velocity and similar) keep the
template operator list they built at start: restart them after activating, then clear the template cache, or the
operators are unknown there.

The extension registers (all in its own `settings/`):

| File | What |
|---|---|
| `site.ini.append.php` | `[TemplateSettings] ExtensionAutoloadPath[]` for the operators |
| `module.ini.append.php` | the `exp_richtext_inject` module (preview view) |
| `design.ini.append.php` | the design extension and `exp_richtext_inject.css` in `FrontendCSSFileList` and `BackendCSSFileList` |
| `exp_richtext_inject.ini.append.php` | defaults and presets |

## Permissions

The preview view needs the policy `exp_richtext_inject/preview` (and read access to the node). Administrators
have it already. Give it to an editor role so editors can check placements. The operators need no policy.

## Check it works

```bash
php extension/exp_richtext_inject/tests/run.php
```

Then open `/exp_richtext_inject/preview/<NodeID of an article>` in the administration.

## Uninstall

Remove the `ActiveExtensions[]` line and the operator calls from your templates, then clear the caches. The
extension stores nothing in the database.
