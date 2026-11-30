# Notes for maintainers

Everything here is for people who build, release or change the package. Users need only `README.md`.

## Layout

```
com/                          component (admin only)
mod/                          administrator dashboard module
plg/                          task plugin
pkg/                          package manifest and install script
tools/build.sh                builds dist/pkg_updatemonitor.zip and refreshes the update XML
tests/                        security and logic tests (tests/run.sh)
updatemonitor_update.xml      Joomla update server file
updatemonitor_changelog.xml   changelog (Joomla changelog format)
```

PHP namespaces are `Custom\Component\UpdateMonitor`, `Custom\Plugin\Task\UpdateMonitor` and `Custom\Module\UpdateMonitor`. Replace them, and the author and copyright in the manifests, with your own before publishing.

## Build

`tools/build.sh` (needs `bash`, `zip` and `sha256sum` or `shasum`; works on Linux and macOS) builds `dist/pkg_updatemonitor.zip` and writes version, download URL and SHA-256 into `updatemonitor_update.xml`. On macOS do not use Finder's "Compress".

## Release

Once: replace `YOUR_GITHUB_USER/YOUR_REPO` in `pkg/pkg_updatemonitor.xml` and `updatemonitor_update.xml`, and set the maintainer name. Do this before building; the checksum changes with every build.

Per release:

1. Raise `<version>` in `com/updatemonitor.xml`, `plg/updatemonitor.xml`, `mod/mod_updatemonitor.xml` and `pkg/pkg_updatemonitor.xml`; add an entry to `updatemonitor_changelog.xml`.
2. Run `tests/run.sh`, then `tools/build.sh`.
3. Install the package on a test site.
4. Create the GitHub release `v<version>` and upload that exact `dist/pkg_updatemonitor.zip`.
5. Then push `updatemonitor_update.xml` and `updatemonitor_changelog.xml`, so the update server never points to a missing file.

Do not rebuild after uploading: the checksum would no longer match.

## Tests

`tests/run.sh` needs PHP CLI with `mbstring`, `dom` and `SimpleXML`; no Joomla, database or network. It covers URL validation, the address check (including IPv4-mapped and other bypass forms), redirect attacks on changelog downloads, changelog parsing limits, escaping of hostile update data in emails, the vulnerable-extension version logic and the severity thresholds. Run it after every change in these areas.

## Security design

Update data comes from remote servers and is treated as untrusted.

- Only plain `http(s)` links are stored or rendered (no other schemes, no user info, no quotes, angle brackets or whitespace, at most 1024 characters).
- Downloads accept public addresses only: loopback, private, link-local, shared (100.64.0.0/10), documentation and benchmarking ranges are rejected, as is every IPv6 form that can embed an IPv4 address. Redirects are followed manually (at most 3), each step validated. Size and time are limited; changelogs are parsed without XPath and documents with a DTD are rejected.
- Remote texts lose control and bidirectional-override characters and are length-limited. All output is HTML-escaped; chat messages neutralise masked links and mentions.
- Actions need `core.admin` and a valid form token; ids must exist. One malformed update entry is skipped and logged instead of stopping the check.
- Channel URLs and tokens never appear in the log.

### Known limits

- **DNS rebinding:** the host is resolved before the request. A malicious update server with its own DNS could answer differently at connection time (blind GET). Pinning the address needs support from Joomla's HTTP layer.
- **Redirects** rely on Joomla's HTTP client honouring `follow_location`.
- *Stop ignoring* and the automatic check on opening are GET requests (token, session-bound; the check is rate-limited).
- Webhook URLs and tokens are stored in the options and may appear in the page source for administrators.
- New database columns are added by an `ALTER TABLE` on first access after an update, not through Joomla's schema updater.
- Vulnerable-extension matching is by name, type and author and can be wrong.
- The package is as trustworthy as the GitHub account behind it: use two-factor authentication and verify the checksum.
