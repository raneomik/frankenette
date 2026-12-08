# Nette × FrankenPHP × Mercure

A [Nette](https://nette.org) application running in [FrankenPHP](https://frankenphp.dev) **worker mode**,
with real-time updates pushed through the [Mercure](https://mercure.rocks) hub built into FrankenPHP
(via [raneomik/nette-mercure](https://github.com/raneomik/nette-mercure)).

The home page holds live demos: toasts broadcast to every visitor, as plain Mercure messages or as
[Turbo Streams](https://turbo.hotwired.dev/handbook/streams) rendered from Latte templates, rate limited.

## What's inside

- **One entry point, two runners**: FrankenPHP worker mode, or the plain Nette request cycle
  on the PHP built-in server (based on `APP_RUNNER` env var, provided only by compose.yml file).
- **Mercure**: broadcasting from presenters, per-topic subscriber JWTs, a TypeScript Turbo Streams client built with Vite.
- **SQLite** shared by all worker threads (a file in WAL mode: `:memory:` would give each thread its own empty database),
  migrations with [dbmate](https://github.com/amacneil/dbmate).
- **Dev**: hot reload, Xdebug.
- **Monitoring** (optional): Prometheus, Grafana, Dozzle.
- **Deployment**: a git tag builds the prod image, pushes it to GHCR and deploys it on a VPS
  behind caddy-docker-proxy, with Litestream backups. See [.docker/deploy/README.md](.docker/deploy/README.md).

## Getting started

Requires Docker with Compose, plus PHP 8.5+ and Composer (Node only for the built-in server mode).

To start a project of your own, use the blank
[raneomik/frankenette-skeleton](https://github.com/raneomik/frankenette-skeleton) instead.

```bash
git clone https://github.com/raneomik/frankenette
cd frankenette
composer install && composer run-script post-create-project-cmd   # .env, with a random MERCURE_JWT_SECRET
make build   # FrankenPHP in the background (dev: hot reload, Xdebug, debug mode)
make certs   # once, from WSL: trust the local Caddy CA in Windows (bin/certs -h for other targets)
```

Then open <https://localhost:8000> (ports by default), in two browsers to watch the live updates.

| Target | |
|---|---|
| `make up` / `start` / `down` / `restart` | FrankenPHP in the background / foreground / stop / restart |
| `make build` | (Re)build the image |
| `make php` | Same app on the PHP built-in server (`http://localhost:8000`) |
| `make migrate` / `migration name=…` / `rollback` | dbmate migrations|
| `make test` | Nette Tester suite (runs in the app container) |
| `make certs` | Move FrankenPHP tls certificates & load them in navigator (wsl) |
| `make monitor` | Grafana on `:3000` (admin/admin), Dozzle on `:8888` |

`make` lists every target; append `PROD=1` to disable debug mode, `PORT=448` to set the port to run on, `V=-v` to print the executed commands.

## Games

The multiplayer games (Rock · Paper · Scissors · Lizard · Spock, Tic-Tac-Toe) and their engine moved to
[raneomik/frankenette-games](https://github.com/raneomik/frankenette-games), built on this stack.

## License

MIT, see [LICENSE](LICENSE).
