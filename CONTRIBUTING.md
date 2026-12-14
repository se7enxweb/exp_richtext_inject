# Contributing to exp_richtext_inject

## Before you start

- For a bug, open an issue with the version, the PHP version, the rich text that misbehaves (the HTML of
  `output_text`, reduced to the smallest example) and the options used.
- For a new option, open an issue first: options and INI settings are public interface.
- Security problems: never in an issue, see [SECURITY.md](SECURITY.md).

## Working on the code

```bash
git clone https://github.com/se7enxweb/exp_richtext_inject.git
cd exp_richtext_inject
php tests/run.php
for f in classes/*.php modules/exp_richtext_inject/*.php autoloads/*.php ezinfo.php; do php -l "$f"; done
```

## Rules of the code

- PHP 7.4 syntax as the floor (no `match`, no constructor promotion, no union types, no nullsafe operator); no
  deprecated functions of the newest PHP. Lint with 7.4 and the newest PHP.
- Never inspect or change HTML with regular expressions. Use DOM.
- Never parse the block markup.
- When in doubt, fall back: the text must come back byte for byte.
- A new option needs: a key in `expRichTextInjector::defaults()`, its INI name in
  `expRichTextInjectSettings::INI_MAP` and `HASH_KEYS`, a commented line in the INI file, a row in doc/USAGE.md
  and tests.
- Templates: no `<style>` and no `style=""`; CSS in `design/standard/stylesheets/exp_richtext_inject.css` through
  custom properties, light and dark.
- American English.

## Commits

Prefix the title with `Added:`, `Updated:`, `Removed:` or `Renamed:` and say what changed and why.
