# Security policy

## Reporting a vulnerability

Please do not open a public issue or pull request for a vulnerability. Report it privately through GitHub: **Security → Report a vulnerability** on this repository, or directly at <https://github.com/melasistema/mela-cms/security/advisories/new>.

Include what you can of:

- the version of `melasistema/mela-cms` (`composer show melasistema/mela-cms`), and of Laravel and Filament if it matters;
- what an attacker can do, and with which role: a visitor, an `editor`, an `admin`;
- the steps or a minimal site that shows it.

The report stays private between you and the maintainer until a fixed release is out. The fix is published with a GitHub security advisory, which credits you unless you ask otherwise.

## Supported versions

MelaCMS is below 1.0, so only the newest release receives security fixes. A fix ships as a new release; a site takes it with `php artisan mela:update`, then its usual test, commit and deploy.

## Scope

This repository is the core package: the admin panel, its roles and policies, the password reset, the media library and uploads, the sanitizing of rich text, the public pages, the sitemap and the head tags, and the files `mela:install` and `mela:update` write into a site.

The code a site writes itself is not part of it, nor are its server and deploy, even when it started from a file the installer copied (`stubs/`). A flaw in one of those templates as shipped is in scope. A flaw in Laravel, Filament or another dependency goes to that project; tell us too if MelaCMS makes it reachable.
