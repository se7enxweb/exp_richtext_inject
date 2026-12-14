# Security policy

## Reporting a vulnerability

Please report security problems **privately**, not in a public issue:

- GitHub: <https://github.com/se7enxweb/exp_richtext_inject/security/advisories/new> (private vulnerability
  report), or
- email: info@se7enx.com, subject starting with `[exp_richtext_inject security]`.

Include the version, a description, steps to reproduce and the impact you see.

## What happens next

| Step | Target time |
|---|---|
| Acknowledgement of your report | 3 working days |
| First assessment | 10 working days |
| Fix for a confirmed high or critical issue | 30 days |
| Fix for a confirmed low or medium issue | next regular release, at most 90 days |

A fix is published as a new version (never by changing an existing tag) together with a GitHub security advisory.

## Supported versions

| Version | Security fixes |
|---|---|
| 1.x (latest minor) | Yes |

## Design notes

- The rich text is parsed with `DOMDocument` with `LIBXML_NONET`; no network access, no external entities.
- Block markup is placed as given and never parsed: markup built from user input must be washed by the template
  that builds it.
- Block templates are limited to `design:` paths ending in `.tpl` without `..`.
- Wrapper element and class names are checked against fixed lists and patterns; the block name is reduced to
  `[a-z0-9_-]`.
- The preview view is read only, needs the `exp_richtext_inject/preview` policy and read access to the node.
