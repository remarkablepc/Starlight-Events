# Starlight Events

> **Download:** [starlight-events.zip](https://github.com/remarkablepc/Starlight-Events/releases/latest/download/starlight-events.zip)  
> *Install using the `starlight-events.zip` release asset rather than GitHub's "Code -> Download ZIP" button, which extracts into `Starlight-Events-main` instead of `starlight-events`.*

**Starlight Events** (**Star** for 1-click `★` starred events + **Light** for its fast, zero-CPT lightweight footprint) keeps Google Calendar or any `.ics` feed as your single source of truth in WordPress (`starlight-events/`).

## Build & Quality Gates

Run a dry-run lint + test check (PHP lint, JS syntax check, PHP unit/template tests, and Node frontend tests):

```powershell
powershell -NoProfile -File build.ps1 -DryRun
```

Build a release zip in `dist/starlight-events.zip` with a patch version bump:

```powershell
powershell -NoProfile -File build.ps1 -BumpPatch -NoCommit
```

## Tests

- `tests/run-tests.php`: Zero-dependency PHP unit & template tests (wildcard exclude rules, visibility precedence, `RRULE`/`EXDATE`/`RECURRENCE-ID` parsing, `.ics` payload generation, GitHub updater, row meta, and layout templates).
- `tests/test-frontend.mjs`: Node `node:test` suite covering drawer toggle, `Escape` key handling, and the **Next Date / Full Series** link switcher.

## Installation

1. Download `starlight-events.zip` from the latest [GitHub Release](https://github.com/remarkablepc/Starlight-Events/releases/latest).
2. In WordPress, go to **Plugins → Add New → Upload Plugin**, upload the zip, and activate **Starlight Events**.
3. Future updates are delivered directly inside WordPress via the built-in GitHub Releases updater.

## Support Development

If Starlight Events saves you time, consider supporting ongoing maintenance:

- [Sponsor on GitHub](https://github.com/sponsors/remarkablepc?utm_source=starlight-events&utm_medium=readme&utm_campaign=sponsor)
- [Donate via PayPal / Venmo](https://www.paypal.com/ncp/payment/EKH76RTYHH24S?utm_source=starlight-events&utm_medium=readme&utm_campaign=donate)

## License

Licensed under the [GPL-2.0-or-later](LICENSE) license.
