# Nette × FrankenPHP × Mercure

*Made possible by [contributte/demo-frankenphp](https://github.com/contributte/demo-frankenphp) - huge thanks to [@f3l1x](https://github.com/f3l1x).*

A [Nette](https://nette.org) application running in [FrankenPHP](https://frankenphp.dev) **worker mode**,
with real-time updates pushed through the [Mercure](https://mercure.rocks) hub built into FrankenPHP
(via [raneomik/nette-mercure](https://github.com/raneomik/nette-mercure)).

The demo app is a multiplayer **Rock · Paper · Scissors · Lizard · Spock**: a live lobby of waiting rooms
and two-player duels, updated as [Turbo Streams](https://turbo.hotwired.dev/handbook/streams) rendered from Latte templates.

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

Requires Docker with Compose (PHP 8.4+, Composer and Node only for the built-in server mode).

```bash
git clone https://github.com/raneomik/nette-frankenphp
cd nette-frankenphp
make build   # FrankenPHP in the background (dev: hot reload, Xdebug, debug mode)
make certs   # once, from WSL: trust the local Caddy CA in Windows (bin/certs -h for other targets)
```

Then open <https://localhost:8000> (ports by default). The game is at `/rock-paper-scissors`:
open it in two browsers to play against yourself.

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

## Adding a game

Rooms (presence, lobby, invitation, cleanup) are shared by every game: `App\Model\Game\Room\RoomFacade`
and the abstract `App\Presentation\Game\GamePresenter`. A new game brings three things:

1. **An engine** implementing `App\Model\Game\Engine\GameEngine`: `decide()` turns a `Move` into events
   (or throws `IllegalMove` with a translation key), `apply()` folds an event into the state (pure),
   `view()` projects the state for one player. `GamePlay` replays the room's `game_events` and appends the new ones
   in an immediate transaction. Register it in `config/services.neon`.
2. **A presenter** in `app/Presentation/Game/<Name>/` extending `GamePresenter`: `engine()`, its signals
   (e.g. `handlePlay`) and, if needed, `streamParams()`; a `<Name>Template` class next to it is picked up by convention.
3. **Templates** next to the presenter: `@layout.latte`, `default.latte`, `game.latte` and `template/*.stream.latte`
   (`joined`, `left`, `played`, `waitingRooms`), plus a route in `App\Core\RouterFactory`.

`tests/Support/CounterEngine.php` is the smallest engine; `RockPaperScissorsEngine` a simultaneous one,
`TicTacToeEngine` a turn-based one (stable seats, matches via `matchNumber`, a computer opponent decided in `decide()`).
A presenter can override `arrived()` to react to a player entering the room. Translations: `game.*` for the shared
room strings, one domain per game (`rps.*`, `tictactoe.*`).

## License

MIT, see [LICENSE](LICENSE).
