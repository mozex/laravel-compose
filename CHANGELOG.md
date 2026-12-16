# Changelog

All notable changes to `laravel-compose` will be documented in this file.

## 1.3.0 - 2026-12-16

### What's Changed

* The stack health check no longer fails while a new release waits for `compose:redeploy`. A release unpacked into a fresh directory has no stack env file until the redeploy writes it, and a `${VAR}` without a default in a bind mount made `docker compose ps` reject the compose file, so a running stack read as not running. Until the file exists, compose now gets the values the redeploy is about to write.
* A healthcheck still `starting` no longer warns on a container created in the last five minutes, which is what every redeploy leaves behind. An older container still warns, so a crash loop (Docker resets health to `starting` on each restart) doesn't pass. Change the window with `StacksCheck::new()->startingGraceSeconds(600)`.
* `ContainerStatus` has a `createdAt` property: the container's creation time as a Unix timestamp, or null when compose doesn't print one.

If you extend `Docker` and override the protected `shadowedKeys()`, override `stackEnvironment()` instead.

**Full Changelog**: https://github.com/mozex/laravel-compose/compare/1.2.0...1.3.0

## 1.2.0 - 2026-11-16

### What's Changed

* A stack whose `build()` returns true is now built once per redeploy. `compose:redeploy` used to run `compose build --pull` and then pass `--build` to `up`, which built the image a second time after the old containers were removed, with nothing serving and under the `up` timeout instead of `buildTimeout()`. `up` now starts the image the build step made.
* The build step now runs after the pull and before the old containers are removed. `pull --ignore-buildable` still pulls an image name that a service without `build:` shares with a building one, so building last keeps the fresh build on that name.
* Compose still builds an image that's missing at `up`, so a stack with a `build:` section comes up on its first deploy whatever `build()` returns.
* `compose:doctor` warns about pull policies that undo the build step in a stack whose `build()` returns true: `pull_policy: always` or `refresh` on a service using an image the stack builds (`up` would start the registry copy), and `pull_policy: build` on a building service (`up` would build again after the old containers are removed).

If a service in a building stack sets `pull_policy: always` or `refresh` on an image the stack builds, `up` now follows that policy and starts the registry image; `--build` used to override it. Run `php artisan compose:doctor` to find these and remove the `pull_policy`. If you bound your own subclass of `RedeployStack` and rely on `upArguments()` returning `--build`, add it in your override.

**Full Changelog**: https://github.com/mozex/laravel-compose/compare/1.1.1...1.2.0

## 1.1.1 - 2026-10-14

### What's Changed

* `StacksCheck` now fails a stack whose running container holds none of the ports its compose file publishes (meta `no ports`). Docker publishes all or nothing: a container whose bind failed at start (an address not on the host yet at boot) and was then started by hand runs healthy with no ports, and the check used to report it as running.
* `compose run` containers are left out of that check, since they publish nothing by design (needs Compose 2.21+ for the label).
* The docs, the doctor's warning and the Boost skill now say to keep publishes on loopback and let a VPN forward to them (`tailscale serve --bg --tcp=7700 tcp://127.0.0.1:7700`) instead of publishing on the VPN address.

**Full Changelog**: https://github.com/mozex/laravel-compose/compare/1.1.0...1.1.1

## 1.1.0 - 2026-10-08

### What's Changed

* Drop Laravel 11 support
* Bump minimum `illuminate/*` requirements from `^11.0|^12.0|^13.0` to `^12.69|^13.30`
* Add the package banner and icon

Laravel 11 stopped receiving security fixes on March 12, 2026. Three advisories published since then ([GHSA-5vg9-5847-vvmq](https://github.com/advisories/GHSA-5vg9-5847-vvmq), [GHSA-crmm-hgp2-wgrp](https://github.com/advisories/GHSA-crmm-hgp2-wgrp) and [GHSA-jh5r-qr3c-85q8](https://github.com/advisories/GHSA-jh5r-qr3c-85q8)) affect every Laravel 11 release and were fixed only in Laravel 12 and 13. The new minimums, 12.69.0 and 13.30.0, are the first releases that include all three fixes.

If your app is still on Laravel 11, Composer keeps you on 1.0.3.

**Full Changelog**: https://github.com/mozex/laravel-compose/compare/1.0.3...1.1.0

## 1.0.3 - 2026-10-04

### What's Changed

* Improve package setup

**Full Changelog**: https://github.com/mozex/laravel-compose/compare/1.0.2...1.0.3

## 1.0.2 - 2026-09-13

### What's Changed

* The operator link is now named after the stack with dashes turned into underscores, so a stack named `acme-search` is linked at `/home/ploi/containers/acme_search`. That's the directory Ploi's panel creates for a container of that name. Until now the link landed next to it, where the panel never looks. A server that already has a dashed link keeps it as a leftover, so delete it once. Stacks that override `linkPath()` aren't affected.
* When a directory with files sits where the link should go, the deploy log and `compose:doctor` now print the `sudo rm -rf` that clears it. Ploi's panel leaves exactly that behind: a root-owned directory holding the panel's own `docker-compose.yml`, which the deploy user can't remove.
* The Ploi section of the hosting docs covers the setup in three steps: create the container in the panel with the stack's name, remove the directory the panel created, then deploy.

**Full Changelog**: https://github.com/mozex/laravel-compose/compare/1.0.1...1.0.2

## 1.0.1 - 2026-09-12

### What's Changed

* Scaffolded healthchecks probe `127.0.0.1` instead of `localhost`. Inside a container `localhost` can resolve to `::1` first while the service listens on IPv4, and the check then fails with "connection refused" against a service that is fine. The compose file `compose:make` writes, the docs, and the Boost skill all follow suit.
* Two copy-and-paste recipes in the docs: Meilisearch for Laravel Scout, and a local Telegram Bot API server. Each has the compose file, the stack class, the `config/services.php` block, the `.env` keys, and the deploy lines, and both were brought up against a real daemon before publishing.

**Full Changelog**: https://github.com/mozex/laravel-compose/compare/1.0.0...1.0.1

## 1.0.0 - 2026-09-12

### What's Changed

The first release. A Laravel app can now own the Docker Compose stacks it depends on and recreate them on every deploy with one command.

* A stack is a directory with a `docker-compose.yml` and, usually, a small `Stack` class beside it. `app/Docker/*` and `Modules/*/Docker` are found without configuration, and a directory with no class still counts.
* `php artisan compose:redeploy` writes the stack's env file from your config, refreshes the operator link, builds when asked, pulls, sweeps stale containers by name, and runs `compose up`. The order comes from production incidents, and the command is safe to run again.
* Env files are generated, quoted the way Compose reads them, written with `0600` permissions, and never shadowed by the app's own `.env`.
* `compose:doctor` checks the docker binary, the Compose plugin version, the daemon, every compose file, `${VAR}` coverage, publishes on every interface, the link directory, and whether git ignores the env file.
* `compose:status`, `compose:logs`, and `compose:down` cover the day-to-day, and a `StacksCheck` for spatie/laravel-health watches the containers between deploys.
* Remote daemons through `DOCKER_HOST` or a docker context, four lifecycle events, and `Compose::fake()` with `assertRedeployed()` and friends for tests.
* Supports PHP 8.2 to 8.5 and Laravel 11 to 13.

**Full Changelog**: https://github.com/mozex/laravel-compose/commits/1.0.0
