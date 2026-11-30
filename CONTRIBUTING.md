# Contributing

Issues and pull requests are welcome. Please read [SECURITY.md](SECURITY.md)
before changing the helper: it runs as `bareos` and is the security boundary.

## Development setup

You need Docker, `sh` and Python 3. No Bareos installation is required for the
automated checks: the tests run the helper in a throw-away `php:8.3-cli`
container with stub `bareos-dir`, `bareos-sd` and `bconsole` programs.

```bash
sh tests/run.sh                 # all tests
sh tests/run.sh test_storage    # one test
python3 tests/i18n_check.py .   # translations only
```

| Test | Covers |
|---|---|
| `tests/test_helper.sh` | new backup/client: preview, apply, duplicates, rollback when `bareos-dir -t` fails, injection attempts, refusal to run as root |
| `tests/test_delete.sh` | delete plan, removal of job/FileSet/Schedule/Pool, shared resources, volume files, path traversal |
| `tests/test_users.sh` | user create/update/delete, levels, "at least one full user" rule, custom consoles untouched |
| `tests/test_storage.sh` | locations: create (with/without directory), system directories refused, duplicates, `bareos-sd -t` failure rollback, delete rules |
| `tests/views_*.php` | the views render with sample data, escape HTML, show/hide buttons by permission |
| `tests/i18n_check.py` | every string shown by the module has a pt_BR translation (fails otherwise) |

The helper tests print the helper's JSON answers; many cases are expected
refusals (`"ok":false`). Compare the output with the comment above each case.
CI (GitHub Actions, `.github/workflows/ci.yml`) runs PHP lint on 8.1 and 8.3, shellcheck,
`msgfmt --check`, the translation check and the sandbox tests.

### Testing on a real server

Use a test system, not production. Install with `sudo sh install.sh`, log in to
the webui with a user of each level and go through the screens. Afterwards
remove the test jobs with **Delete backup → The job and its data**.

## Code guidelines

- Keep the module compatible with bareos-webui 25 (Laminas) and PHP 8.1+.
- **Helper:** accept only structured fields; validate every field with a strict
  pattern before touching any file; never overwrite; validate with
  `bareos-dir -t` and roll back on failure; return errors through `fail($fmt, $args)`
  so they can be translated.
- **Controller:** check the user's Command ACL before acting; use one Director
  connection per request (`withDirector()`); POST for every change.
- **Views:** escape everything with `$e()`/`$t()`; translate with the `wizard` domain.
- Files use LF line endings and UTF-8 (enforced by `.gitattributes`).

## Translations

UI strings are written in English and translated with gettext, domain `wizard`.

1. Add or change a string in a view (`$t('...')`), the controller (`$this->tr('...')`)
   or the helper (`fail('...')`).
2. Add the entry to `module/Wizard/language/pt_BR.po` (use `#, php-format`
   when it has `%s`).
3. Compile: `msgfmt -o module/Wizard/language/pt_BR.mo module/Wizard/language/pt_BR.po`
4. Check: `python3 tests/i18n_check.py .`

New language: copy `pt_BR.po` to `<locale>.po` (e.g. `de_DE.po`), translate the
`msgstr` lines, compile it to `<locale>.mo` and commit both files.

## Releases

1. Update `VERSION`, `CHANGELOG.md`, the `Project-Id-Version` in `pt_BR.po` and
   the version in the install examples of `README.md` and `LEIAME.pt_BR.md`.
2. Commit, then tag: `git tag -a v1.4.0 -m "v1.4.0"`.
3. `sh tools/build-release.sh` writes `dist/bareos-webui-wizard-<version>.tar.gz`
   and its `.sha256` (tests and CI files are left out through `export-ignore`),
   removing the previous version: `dist/` always holds only the latest release.
4. Commit `dist/` (`git add -A dist && git commit -m "dist: <version>"`), then
   push the branch and the tag.
