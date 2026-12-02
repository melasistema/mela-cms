# Contributing to MelaCMS

This repository is the core of MelaCMS: the Composer package `melasistema/mela-cms`. It is a Laravel package, not an application. There is no `artisan`, no `.env` and no asset build here. Each website is its own Laravel app that requires the package and runs `php artisan mela:install`, so the code here runs inside those sites, from `vendor/`.

Changes are welcome as pull requests to `master`. For a larger change, open an issue first, so we can agree on the direction before you write it. To report a vulnerability, follow [SECURITY.md](SECURITY.md) instead.

## Setup

PHP 8.4 or 8.5 with the `intl` extension, and Composer.

```bash
git clone https://github.com/melasistema/mela-cms && cd mela-cms
composer install
```

| Task | Command |
| :--- | :--- |
| Run the tests | `composer test` |
| Run one test file | `vendor/bin/pest tests/Feature/InstallCommandTest.php` |
| Check formatting (what CI runs) | `composer lint` |
| Fix formatting | `composer format` |
| Static analysis (what CI runs, Larastan level 6) | `composer analyse` |

The tests run with Pest inside a throwaway Laravel app provided by [Orchestra Testbench](https://packages.tools/testbench), on in-memory SQLite. You don't need a `.env` or a database server. Before you open a pull request, run `composer format`, `composer analyse` and `composer test`.

### Trying a change in a real app

The package has no `artisan` and no pages of its own. To click through the admin while you work, require your clone into a throwaway Laravel app next to it, through a Composer path repository:

```bash
cd .. && laravel new mela-cms-sandbox && cd mela-cms-sandbox
composer config repositories.mela-cms path ../mela-cms
composer require melasistema/mela-cms:@dev
php artisan mela:install
npm install
composer run dev
```

Composer symlinks `vendor/melasistema/mela-cms` to the clone, so an edit to the package shows up at once in the app at `http://localhost:8000/admin`. The sandbox is disposable: delete it and create it again whenever you want a clean install. A path repository is for development only and never belongs in a real site.

The sandbox is for looking. A test in this repository is the proof.

## How a change gets in

There is no `development` branch: every change is a pull request to `master`, and it is merged only when all its checks pass.

1. Fork the repository and create a branch from `master`, named after the work: `feat/media-library`, `fix/login-redirect`.
2. Open a pull request to `master`. Every push runs:
   - the formatting check and static analysis;
   - the tests on SQLite and MySQL, PHP 8.4 and 8.5, with the highest and the lowest dependencies;
   - a smoke test that installs the core in a fresh Laravel site and adds the entity of `docs/entity.md` to it;
   - a check on the pull request title.
3. Give the pull request a conventional-commit title. Pull requests are squash-merged, so the title becomes the commit on `master`, and release-please reads that commit to choose the next version and write the changelog. Name the commits inside the branch however you like.
4. Keep one feature or one fix per pull request, so that each gets its own line in the changelog.
5. Add a test for new behaviour. A fix starts with a test that fails without it.

| Title | Effect |
| :--- | :--- |
| `feat: ...` | New minor version, listed in the changelog |
| `fix: ...` | New patch version, listed in the changelog |
| `feat!: ...`, `fix!: ...` | Breaking change. Bumps the minor version while the package is below 1.0 |
| `docs:`, `ci:`, `chore:`, `test:`, `refactor:` | No release, not in the changelog |

Sites receive a change only through a release. So a change to anything that runs in a site is a `feat` or a `fix`, even when the file is a workflow in `stubs/`. `ci:` is for this repository's own `.github/`.

### How releases are made

Nobody tags a release by hand. After each merge to `master`, release-please opens or updates a single release PR that collects the `feat` and `fix` changes since the last version and proposes the next one. Merging that PR creates the `vX.Y.Z` tag and the GitHub Release, and Packagist picks up the tag. Versions follow [semantic versioning](https://semver.org).

Leave `CHANGELOG.md` and `.release-please-manifest.json` alone: release-please maintains both.

## Rules of the codebase

What the tests cannot always catch:

- **Never overwrite what the site owns.** A file the installer copied belongs to the site. It is replaced only with `--force` or after the developer confirms. `mela:install` can run any number of times: each step checks what is already in place and skips it.
- **Write project files through `Project`.** Resolve every path in the site with `Project::path()`, never `base_path()`. The tests bind `Project` to a temporary directory.
- **A core screen can be replaced from the site.** Core resources and pages are listed in the config. The user model comes from `config('auth.providers.users.model')`, never `App\Models\User`.
- **No hard-coded text in the panel.** Every label is a key in all five `resources/lang/*/panel.php` files, read with `Labels::get()`.
- **Read the languages through `Languages`**, never from the config, which holds only the starting values.
- **Every file is a `Media` record**, and a field stores a media id, never a path.
- **The guides are run by the tests.** `EntityGuideTest` writes the code of `docs/entity.md` into a site and uses it. When behaviour the guide describes changes, change the guide in the same pull request. `stubs/agent-guidelines.md` is loaded into every agent session of a site, so keep it short and accurate.
- **Filament 5 and Laravel 13 are recent.** Check an API in `vendor/` before you rely on what you remember of older versions.
- **Add a dependency when it is first used.** A new file at the root that a site does not need goes in `.gitattributes` with `export-ignore`.

The full documentation is at <https://docs.mela-cms.melasistema.com>.
