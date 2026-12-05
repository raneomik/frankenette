# frankenette — abstraction moteur de jeu (phase 1) — plan d'implémentation

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal :** séparer le cycle de vie des salles (générique) des règles du RPS, et faire tourner le RPS sur un moteur `GameEngine` à journal d'événements, **sans changement visible** pour les joueurs, pour que morpion, Puissance 4 et 10000 ne soient ensuite que de nouveaux moteurs.

**Architecture :** `RoomFacade` gère présence, lobby et nettoyage pour tous les jeux (`rooms.game` dit à quel jeu appartient une salle). Chaque jeu fournit un `GameEngine` (`decide` valide un coup et produit des événements, `apply` les replie en état, `view` projette l'état pour un joueur) ; `GamePlay` charge le journal `game_events`, rejoue, décide et ajoute. Un `GamePresenter` abstrait porte tout le code de salle de l'actuel `BasePresenter`, un presenter fin par jeu ne garde que ses signaux.

**Tech Stack :** PHP ≥ 8.5, Nette 3 (application, database, DI), Latte 3, SQLite (WAL) + dbmate, nette/tester, PHPStan niveau 8, ECS, Rector, Mercure via les broadcasters de `raneomik/nette-mercure` (`Messenger`).

**Spec :** la conversation du 23/11/2026 « nouveaux jeux dans frankenette » (section « L'abstraction proposée ») ; base de code : branche `nette-mercure-intergration` @ `baf66d0`.

## Global Constraints

- Aucun changement d'URL : `/[<locale>/]rock-paper-scissors[/<room>]/<action>` reste identique (liens d'invitation et notifications push déjà envoyés).
- Clé de session des salles émises inchangée pour le RPS : `rps.newRooms` (pas de perte des salles en cours au déploiement).
- Topic du lobby RPS inchangé : `room/lobby`.
- Migrations dbmate (`-- migrate:up` / `-- migrate:down`) compatibles avec l'ancien code pendant quelques secondes : on **ajoute** (tables, colonnes, backfill), on ne supprime `game_records` que dans une release suivante.
- Publication Mercure uniquement via `App\Model\Service\Messenger` (broadcasters nette-mercure), jamais `HubInterface` directement.
- Mot réservé : `match` est réservé en PHP **et** en SQLite → colonne `matchNumber`, pas de classe `Match`.
- `make ci` (ECS, Rector, PHPStan niveau 8, TS) + `make test` verts à chaque commit.
- Clés de traduction `game.*` existantes réutilisées telles quelles (le découpage par jeu viendra avec le morpion).

## Review Focus

1. **Rechargement de la page de partie** : pas de nouvel « X a rejoint » ni de push (`join()` renvoie `false`) — test dans la tâche 2.
2. **Beacon de l'ancienne page après rechargement** : il ne doit pas faire sortir le joueur (`pageId` différent) — test dans la tâche 2.
3. **Parties en cours pendant le déploiement** : scores et manches retrouvés après migration (backfill de `game_records`) — test dans la tâche 3. Les coups joués pendant les quelques secondes où l'ancien code tourne sur la base migrée sont perdus : accepté, à dire dans la note de release.
4. **Troisième joueur ou adversaire remplacé** : l'adversaire reste « le dernier autre arrivé » et le score ne compte que les manches entre moi et lui — scénario de caractérisation dans les tâches 1 et 5.
5. **Coup en avance** (j'ai joué la manche n, l'adversaire pas encore) : refusé avec `game.notYet`, rien d'écrit — test dans la tâche 5. Le solo (pas d'adversaire) n'écrit aucun événement — test dans la tâche 5.

---

## Structure des fichiers

```
app/Model/Game/
  Room/Player.php              VO : userId, username, joinedAt
  Room/WaitingRoom.php         (déplacé depuis RockPaperScissors/Value)
  Room/RoomFacade.php          présence, existence, lobby, nettoyage — tous jeux
  Engine/GameEngine.php        interface générique
  Engine/State.php             interface marqueur
  Engine/Move.php, Event.php   VO
  Engine/Seats.php             VO min/max
  Engine/IllegalMove.php       exception portant une clé de traduction
  Engine/EventStore.php        table game_events
  Engine/GamePlay.php          charge → rejoue → décide → ajoute
  RockPaperScissors/
    RockPaperScissorsEngine.php, RockPaperScissorsState.php
    Enum/Hand.php, Enum/Result.php, Value/Rule.php, RulesMap.php, DuelState.php  (déplacés)
app/Presentation/Game/
  GamePresenter.php            abstrait : tout le cycle de vie de salle
  GameTemplate.php             données de template génériques
  RockPaperScissors/
    RockPaperScissorsPresenter.php, RockPaperScissorsTemplate.php
    @layout.latte, default.latte, game.latte, template/*  (déplacés)
db/migrations/20261201000000_create_rooms_and_game_events.sql
tests/bootstrap.php, tests/Support/TestDatabase.php, tests/Support/CounterEngine.php
tests/Model/Game/*.phpt
tests/Support/{TestContainer,TestClient,TestResult,SpyBroadcaster}.php, config/test.neon
tests/Presentation/Game/RockPaperScissorsPresenterTest.phpt
```

Supprimés à la tâche 5 : `app/Model/RockPaperScissors/GameFacade.php`, `GameResolver.php`, `Value/GameRecord.php`.

---

### Task 1 : harnais de tests + tests de caractérisation de l'existant

Les tests figent le comportement actuel de `GameFacade` avant de le déplacer ; ils seront repointés, pas réécrits.

**Files :**
- Create : `tests/bootstrap.php`, `tests/Support/TestDatabase.php`, `tests/Model/RockPaperScissors/GameFacadeTest.phpt`
- Modify : `composer.json` (`autoload-dev`), `Makefile` (cible `test`, ajoutée à `ci`), `.github/workflows/php.yml` (étape « Tests » après PhpStan)

**Interfaces :**
- Produces : `Tests\Support\TestDatabase::create(): Nette\Database\Explorer` — SQLite `:memory:`, applique dans l'ordre la section `-- migrate:up` de chaque `db/migrations/*.sql` via `PDO::exec` (plusieurs instructions par fichier). Explorer construit avec `Structure` + `DiscoveredConventions` + `DevNullStorage`.

- [ ] **Step 1 : scaffolding** — `composer.json` : `"autoload-dev": {"psr-4": {"Tests\\": "tests"}}` ; `tests/bootstrap.php` : autoload + `Tester\Environment::setup()` ; Makefile : `test: ## Run tests` → `@vendor/bin/tester tests -C -s`, `ci: ecs rector stan ts test` ; workflow : `run: vendor/bin/tester tests -C -s`.
- [ ] **Step 2 : écrire les tests de caractérisation** dans `GameFacadeTest.phpt` (un `test()` par cas, `GameFacade` construit sur `TestDatabase::create()`) :

```php
test('reload: second join of the same player is not an arrival', function () {
    Assert::true($facade->join('r1', 'a', 'Alice', 'p1'));
    Assert::false($facade->join('r1', 'a', 'Alice', 'p2'));
});
test('stale beacon from the previous page does not remove the player', function () {
    $facade->join('r1', 'a', 'Alice', 'p1');
    $facade->join('r1', 'a', 'Alice', 'p2');
    Assert::false($facade->leave('r1', 'a', 'p1'));
    Assert::true($facade->exists('r1'));
    Assert::true($facade->leave('r1', 'a', 'p2'));
    Assert::false($facade->exists('r1'));
});
test('waiting rooms list rooms with exactly one player, oldest first', ...);   // r1 (1 joueur), r2 (2 joueurs) → [r1]
test('cleanRooms(-1) removes every presence, keeps the history', ...);          // retourne le nombre supprimé ; round() inchangé
test('duel scenarios', function () { foreach (duelScenarios() as ...) ... });
```

`duelScenarios()` (fonction dans le même fichier, réutilisée tâche 5) — chaque entrée : joueurs (ordre d'arrivée), coups `[userId, hand, round]`, viewer, `DuelState` attendu :
  - a,b ; a:rock r1 → viewer a : `opponent 'Bob', opponentPlayed false, revealed null` ; viewer b : `opponentPlayed true`
  - a,b ; a:rock r1, b:scissors r1 → viewer a : `revealed Scissors, mine Rock, myScore 1, theirScore 0`
  - a,b ; 2 manches (rock/scissors, paper/scissors) → viewer a : `myScore 1, theirScore 1, revealed Scissors, mine Paper`
  - a,b,c (c arrive en dernier) ; a:rock r1, b:paper r1 → viewer a : `opponent 'Carol', myScore 0, theirScore 0, revealed null` (le score ne compte que contre l'adversaire courant)
  - a seul → viewer a : `new DuelState()`

- [ ] **Step 3 : lancer** `make test` — Expected : PASS (on caractérise l'existant ; un échec veut dire que le scénario est faux, corriger le scénario, pas le code).
- [ ] **Step 4 : commit** — `test: characterization tests for rooms and duel state`

---

### Task 2 : extraire `RoomFacade` (sans changement de schéma)

**Files :**
- Create : `app/Model/Game/Room/Player.php`, `app/Model/Game/Room/RoomFacade.php`, `tests/Model/Game/RoomFacadeTest.phpt`
- Move : `app/Model/RockPaperScissors/Value/WaitingRoom.php` → `app/Model/Game/Room/WaitingRoom.php` (namespace `App\Model\Game\Room`)
- Modify : `GameFacade.php` (ne garde que `record`, `round`, `duelState` ; reçoit `RoomFacade`), `GameResolver.php`, `BasePresenter.php`, `GameTemplate.php`, `template/_waitingRooms.latte`, `config/services.neon` (ajouter `*Facade` déjà couvert ; rien si la recherche le trouve)

**Interfaces :**
- Produces :
  - `final readonly class Player { __construct(public string $userId, public string $username, public int $joinedAt) }`
  - `RoomFacade::join(string $room, string $userId, string $username, ?string $pageId = null): bool`
  - `RoomFacade::leave(string $room, string $userId, string $pageId): bool`
  - `RoomFacade::exists(string $room): bool`
  - `RoomFacade::players(string $room): list<Player>` — ordre `joinedAt ASC`
  - `RoomFacade::opponent(string $room, string $userId): ?Player` — dernier autre arrivé
  - `RoomFacade::waitingRooms(): list<WaitingRoom>`
  - `RoomFacade::cleanRooms(int $ttl = 3600): int`
  - `GameResolver::resolveDuel(array $rounds, string $me, Player $opponent, int $myRound, int $theirRound): DuelState` — plus d'`ActiveRow` ; le repli `'Computer'` disparaît (`username` n'est jamais vide dans `room_players`)

- [ ] **Step 1 : déplacer les 4 tests de salle** de la tâche 1 vers `RoomFacadeTest.phpt` en visant `RoomFacade`, + `players() returns arrival order` et `opponent() is the last other arrival`. Lancer : FAIL (classe absente).
- [ ] **Step 2 : implémenter `RoomFacade`** en déplaçant le code SQL tel quel depuis `GameFacade` ; `opponent()` hydrate un `Player`.
- [ ] **Step 3 : brancher** `GameFacade` et `BasePresenter` (`$this->rooms->…` pour join/leave/exists/opponent/waitingRooms/cleanRooms ; `$opponent->userId` reste valide sur `Player`).
- [ ] **Step 4 : lancer** `make test && make stan` — Expected : PASS, 0 erreur.
- [ ] **Step 5 : commit** — `refactor: extract RoomFacade from GameFacade`

---

### Task 3 : migration `rooms` + `game_events` (expand + backfill)

**Files :**
- Create : `db/migrations/20261201000000_create_rooms_and_game_events.sql`, `tests/Model/Game/MigrationTest.phpt`
- Modify : `RoomFacade.php`, `BasePresenter.php`, `db/schema.sql` (régénéré par `make migrate`)

**Interfaces :**
- Produces (remplacent les signatures de la tâche 2) :
  - `RoomFacade::join(string $room, string $game, string $userId, string $username, ?string $pageId = null): bool` — `INSERT OR IGNORE INTO rooms` puis upsert de présence
  - `RoomFacade::exists(string $room, string $game): bool` — présence **et** `rooms.game = $game`
  - `RoomFacade::waitingRooms(string $game, int $maxSeats): list<WaitingRoom>` — `HAVING COUNT(DISTINCT userId) < $maxSeats` (RPS : 2 → identique à `= 1`)
  - `RoomFacade::cleanRooms(int $ttl = 3600): int` — supprime aussi les lignes `rooms` sans présence et `createdAt < now - ttl` (l'historique `game_events` reste)

Migration (`migrate:up`) :

```sql
CREATE TABLE IF NOT EXISTS rooms (id TEXT PRIMARY KEY, game TEXT NOT NULL, createdAt INTEGER NOT NULL);
CREATE TABLE IF NOT EXISTS game_events (id INTEGER PRIMARY KEY, room TEXT NOT NULL, matchNumber INTEGER NOT NULL DEFAULT 1,
    userId TEXT, type TEXT NOT NULL, payload TEXT NOT NULL DEFAULT '{}', createdAt INTEGER NOT NULL);
CREATE INDEX IF NOT EXISTS game_events_room ON game_events (room, id);
INSERT OR IGNORE INTO rooms (id, game, createdAt) SELECT room, 'rps', MIN(joinedAt) FROM room_players GROUP BY room;
INSERT INTO game_events (room, matchNumber, userId, type, payload, createdAt)
    SELECT room, 1, userId, 'handChosen', json_object('hand', move, 'round', round), COALESCE(unixepoch(createdAt), unixepoch())
    FROM game_records ORDER BY id;
```

`migrate:down` : `DROP TABLE game_events; DROP TABLE rooms;`. Les rooms d'historique sans présence n'ont pas besoin de ligne `rooms` (une salle sans présence « n'existe pas »).

- [ ] **Step 1 : test de migration** — `MigrationTest.phpt` : appliquer les migrations **jusqu'à** `20261111180204` (paramètre `TestDatabase::create(?string $until = null)`), insérer 2 `room_players` + 3 `game_records` (dont `createdAt` au format `Y-m-d H:i:s`), appliquer la nouvelle, puis : 1 ligne `rooms` `game='rps'` ; 3 `game_events` `type='handChosen'` dans l'ordre des `id` ; `json_extract(payload,'$.hand')` et `'$.round'` égaux aux valeurs d'origine ; `createdAt` entier > 0. Lancer : FAIL.
- [ ] **Step 2 : écrire la migration.** Vérifier `unixepoch()` sur la version SQLite de l'image (`docker compose exec app php -r 'echo SQLite3::version()["versionString"];'` ≥ 3.38).
- [ ] **Step 3 : test** `exists('r1', 'other-game')` est `false` quand `r1` est une salle `rps` occupée ; `waitingRooms('rps', 2)` ignore une salle d'un autre jeu. Adapter `RoomFacade` + appels du presenter (`'rps'` en dur pour l'instant, remplacé par `engine()->key()` à la tâche 6).
- [ ] **Step 4 : lancer** `make test && make stan`, puis sur une **copie** de la base de prod : `dbmate up` et comparer le score d'une partie avant/après dans l'appli locale. Expected : identique.
- [ ] **Step 5 : commit** — `feat(db): rooms and game_events tables, backfilled from game_records`

---

### Task 4 : cœur du moteur (`GameEngine`, `EventStore`, `GamePlay`)

**Files :**
- Create : `app/Model/Game/Engine/{GameEngine,State,Move,Event,Seats,IllegalMove,EventStore,GamePlay}.php`, `tests/Support/CounterEngine.php`, `tests/Model/Game/GamePlayTest.phpt`

**Interfaces :**
- Consumes : `RoomFacade::players()` (tâche 3), `Player` (tâche 2), `Nette\Database\Explorer`
- Produces :

```php
/** @template TState of State @template TView of object */
interface GameEngine
{
    public function key(): string;                                   // 'rps'
    public function seats(): Seats;
    /** @param list<Player> $players @return TState */
    public function start(array $players): State;
    /** @param TState $state @return list<Event> @throws IllegalMove */
    public function decide(State $state, string $playerId, Move $move): array;
    /** @param TState $state @return TState */
    public function apply(State $state, Event $event): State;        // pur, déterministe
    /** @param TState $state @return TView */
    public function view(State $state, string $viewerId): object;
    /** @param TState $state */
    public function isOver(State $state): bool;
}
```

  - `final readonly class Move { __construct(public string $type, public array $payload = []) }`
  - `final readonly class Event { __construct(public string $type, public ?string $playerId, public array $payload = [], public int $matchNumber = 1) }`
  - `final readonly class Seats { __construct(public int $min, public int $max) }`
  - `final class IllegalMove extends \DomainException { __construct(public readonly string $translationKey) }`
  - `EventStore::append(string $room, Event ...$events): void` (payload en JSON, `createdAt = time()`) ; `EventStore::load(string $room): list<Event>` (ordre `id`)
  - `GamePlay::state(GameEngine $engine, string $room): State` = `fold(start(rooms->players(room)), store->load(room))`
  - `GamePlay::play(GameEngine $engine, string $room, string $playerId, Move $move): State` — dans `BEGIN IMMEDIATE … COMMIT` (rollback sur exception) : charger, décider, ajouter, replier ; renvoie le nouvel état. Le verrou immédiat compte surtout pour le tour par tour (morpion) : deux coups simultanés ne lisent pas le même état.

`CounterEngine` (test seulement) : état `int $total`, move `add` `{n}`, `decide` refuse `n <= 0` (`IllegalMove('counter.positive')`), `isOver` à 10.

- [ ] **Step 1 : tests** `GamePlayTest.phpt` : `play` ajoute 1 événement et renvoie `total 3` ; deux `play` successifs → `state()` relu depuis la base donne `total 5` ; `IllegalMove` → aucun événement écrit (`store->load()` vide) et l'exception remonte avec `translationKey 'counter.positive'` ; payload JSON aller-retour (tableau imbriqué conservé). Lancer : FAIL.
- [ ] **Step 2 : implémenter** les classes ci-dessus. Une exception dans `decide` doit déclencher le `ROLLBACK`.
- [ ] **Step 3 : lancer** `make test && make stan` — Expected : PASS (les génériques passent au niveau 8).
- [ ] **Step 4 : commit** — `feat: game engine core with event store`

---

### Task 5 : porter le RPS sur le moteur

**Files :**
- Create : `app/Model/Game/RockPaperScissors/RockPaperScissorsEngine.php`, `RockPaperScissorsState.php`, `tests/Model/Game/RockPaperScissorsEngineTest.phpt`
- Move (namespace `App\Model\Game\RockPaperScissors`) : `Enum/Hand.php`, `Enum/Result.php`, `Value/Rule.php`, `Value/RulesMap.php`, `Value/DuelState.php`
- Delete : `GameFacade.php`, `GameResolver.php`, `Value/GameRecord.php`, `tests/Model/RockPaperScissors/GameFacadeTest.phpt` (scénarios repris)
- Modify : `BasePresenter.php`, `GameTemplate.php`, `template/_opponent.latte`, `template/_hand.latte` (FQCN des `{parameters}`)

**Interfaces :**
- Consumes : `GameEngine`, `GamePlay`, `Move`, `Event`, `IllegalMove` (tâche 4), `Player` (tâche 2)
- Produces :
  - `@implements GameEngine<RockPaperScissorsState, DuelState>` ; `key()` = `'rps'`, `seats()` = `new Seats(2, 2)`, `isOver()` = `false`
  - `final readonly class RockPaperScissorsState implements State { __construct(public array $players /* list<Player> */, public array $rounds = [] /* array<int, array<string, Hand>> */) }`
  - Move `new Move('hand', ['hand' => 'rock'])` → Event `handChosen`, payload `{hand, round}`
  - `decide` : main inconnue → `IllegalMove('game.unknownHand')` ; pas d'adversaire → `IllegalMove('game.noOpponent')` ; ma manche > manche adverse → `IllegalMove('game.notYet')`
  - `view(state, viewerId)` : reprend `GameResolver::resolveDuel` (adversaire = dernier autre de `players`, score sur les manches complètes entre nous deux) ; sans adversaire → `new DuelState()`
  - `RockPaperScissorsEngine::solo(Hand $mine, string $computerName): DuelState` — main de l'ordinateur via `Random\Randomizer` injecté ; n'écrit rien

- [ ] **Step 1 : tests** — reprendre `duelScenarios()` de la tâche 1 : rejouer chaque scénario via `GamePlay::play` puis comparer `view()` au `DuelState` attendu (mêmes valeurs). Ajouter : `notYet` (a joue r1 et tente r2 avant b → `IllegalMove('game.notYet')`, 1 seul événement en base) ; `noOpponent` ; `solo()` renvoie `solo: true, mine` = main passée, `revealed` ∈ `Hand::cases()`, et 0 événement. (`game.noOpponent` n'a pas besoin de traduction : le presenter passe en solo avant d'appeler `play`, l'exception est un garde-fou.) Lancer : FAIL.
- [ ] **Step 2 : implémenter** moteur + état ; déplacer enums et VO (mettre à jour les `use` et les FQCN dans les templates).
- [ ] **Step 3 : brancher `handlePlay`** : sans adversaire → `$engine->solo(...)` ; sinon `try { $state = $this->gamePlay->play(...) } catch (IllegalMove $e) { flash translate($e->translationKey), warning ; redraw toasts ; return }` ; puis `rooms->join(...)` (rafraîchit `joinedAt`), stream `played` avec `state: $engine->view($state, $opponent->userId)`. `renderGame`, `notifyJoined`, `handleLeave` lisent `view(gamePlay->state(...), …)`. La validation `Hand::tryFrom(...) ?? $this->error()` reste en tête de signal (404 comme aujourd'hui).
- [ ] **Step 4 : supprimer** `GameFacade`, `GameResolver`, `GameRecord` ; `grep -rn "game_records" app` → vide.
- [ ] **Step 5 : lancer** `make test && make ci` — Expected : PASS.
- [ ] **Step 6 : commit** — `refactor: rock paper scissors runs on the game engine`

---

### Task 6 : `GamePresenter` abstrait + module `Game`

**Files :**
- Create : `app/Presentation/Game/GamePresenter.php`, `app/Presentation/Game/GameTemplate.php`, `app/Presentation/Game/RockPaperScissors/RockPaperScissorsPresenter.php`, `RockPaperScissorsTemplate.php`
- Move : `app/Presentation/RockPaperScissors/{@layout,default,game}.latte` et `template/` → `app/Presentation/Game/RockPaperScissors/`
- Delete : `app/Presentation/RockPaperScissors/BasePresenter.php`, `TemplateData/GameTemplate.php`
- Modify : `config/common.neon` (mapping), `app/Core/RouterFactory.php`, `app/Presentation/Seo/SeoPresenter.php`, `app/Presentation/Home/default.latte`, `template/_waitingRooms.latte`, `default.latte`, `game.latte`

**Interfaces :**
- Consumes : `RoomFacade` (tâche 3), `GamePlay`, `GameEngine` (tâche 4), `RockPaperScissorsEngine` (tâche 5)
- Produces :
  - `abstract class GamePresenter extends Presenter` — reprend de `BasePresenter` : `startup`, `actionDefault`, `renderDefault`, `actionJoin`, `actionGame`, `renderGame` (partie générique), `handleLeave`, `handleCleanAll`, `notifyJoined`, `issueNewRoom`, `mayCreate`, `isLinkPreview`, `username`, `refreshWaitingRoomList`
  - `abstract protected function engine(): GameEngine;`
  - `protected function lobbyId(): string` — défaut `'lobby-' . engine()->key()` ; **RPS surcharge avec `'lobby'`** (topic inchangé)
  - `protected function streamParams(): array` — paramètres en plus pour les streams `joined`/`played` (RPS : `['availableHands' => Hand::cases()]`)
  - `protected function streamTemplate(string $name): string` — `dirname((new \ReflectionClass($this))->getFileName()) . "/template/{$name}.stream.latte"`
  - Session : `engine()->key() . '.newRooms'` (= `rps.newRooms`)
  - `handleLeave` : après `leave`, stream `left` avec `state: view(state, $restant->userId ?? '')` (pour le RPS ça vaut `new DuelState()`, comme aujourd'hui)
  - `GameTemplate` (non `final`) : `user`, `flashes`, `rooms`, `room`, `newRoom`, `pageId`, `debug` ; `RockPaperScissorsTemplate extends GameTemplate` : `availableHands`, `rulesMap`, `duelState`
  - Mapping : `Game: App\Presentation\Game\*\*Presenter` (remplace l'entrée `RockPaperScissors`) ; route `rock-paper-scissors[/<room …>]/<action>` → `Game:RockPaperScissors:default`
  - Liens : `:Game:RockPaperScissors:default`, `:Game:RockPaperScissors:game`, `join` / `leave!` relatifs dans les templates du jeu

- [ ] **Step 1 : déplacer** presenter et templates, découper en abstrait + concret ; le concret ne garde que `engine()`, `lobbyId()`, `streamParams()`, `formatTemplateClass()`, `handlePlay` et la partie RPS de `renderGame`.
- [ ] **Step 2 : vérifier la résolution de templates** : `@layout.latte` et `default.latte` sont trouvés à côté du presenter concret (Nette les cherche dans le dossier du presenter) ; `tRoot('@layout.latte')` inchangé.
- [ ] **Step 3 : lancer** `make ci` et `vendor/bin/rector --dry-run` — Expected : 0 erreur ; `grep -rn "RockPaperScissors:Base\|Base:" app` → vide.
- [ ] **Step 4 : smoke test manuel** (`make up`, deux navigateurs, l'un en privé) :
  - lobby → nouvelle partie ; l'URL est toujours `/rock-paper-scissors/<id>/game`
  - B rejoint par le lien d'invitation : toast « a rejoint » + push chez A
  - coups simultanés, révélation, score ; coup en avance → toast `notYet`
  - recharger la page de B : pas de nouveau « a rejoint »
  - fermer l'onglet de B : A repasse en attente et la salle réapparaît dans le lobby
  - solo : A joue seul contre l'ordinateur, le score ne bouge pas
  - `/fr/` et `/cs/` : textes traduits, lien d'invitation sans langue
  - `/sitemap.xml` : contient toujours la page lobby RPS
- [ ] **Step 5 : commit** — `refactor: abstract GamePresenter, rock paper scissors as the first game module`

---

### Task 7 : tests de presenter (client de test maison + broadcaster espion)

Automatise la partie « serveur » du smoke test de la tâche 6, sans dépendance : chaque requête tourne dans un conteneur DI neuf (classe compilée une fois), avec une requête HTTP fabriquée et le cookie de session du « joueur », comme un navigateur. Ce qui dépend du JS (Turbo, beacon, toasts) reste manuel ou en e2e (voir « Ensuite »).

**Files :**
- Modify : `tests/Support/TestDatabase.php` (extraire `migrate(Nette\Database\Connection $connection, ?string $until = null): void`, réutilisé par `create()`)
- Create : `config/test.neon`, `tests/Support/TestContainer.php`, `tests/Support/TestClient.php`, `tests/Support/TestResult.php`, `tests/Support/SpyBroadcaster.php`, `tests/Presentation/Game/RockPaperScissorsPresenterTest.phpt`

**Interfaces :**
- Consumes : `RockPaperScissorsPresenter` et `:Game:RockPaperScissors:*` (tâche 6), `TestDatabase` (tâche 1)
- Produces :
  - `TestContainer::create(string $dbFile, Nette\Http\IRequest $httpRequest): Nette\DI\Container` — `$configurator = new Configurator` ; `new App\Bootstrap($configurator)->prepare()` ; puis `setTempDirectory(sys_get_temp_dir() . '/frankenette-tests')` (crée `sessions/`), `addConfig('config/test.neon')`, `addDynamicParameters(['testDsn' => "sqlite:$dbFile"])` ; après création : `removeService('http.request')` + `addService('http.request', $httpRequest)` avant que quoi que ce soit ne l'utilise.
  - `TestContainer::database(): string` — fichier SQLite temporaire par processus de test (`frankenette-<getmypid()>.db`), recréé et migré au premier appel. Un fichier et non `:memory:`, parce que plusieurs conteneurs (A, B) doivent voir la même base.
  - `config/test.neon` : `database: dsn: %testDsn%` ; service `Raneomik\NetteMercure\BroadcasterInterface` remplacé par `Tests\Support\SpyBroadcaster` ; rien d'autre (push désactivé sans clés VAPID, `RateLimiter` ouvert en CLI sans APCu).
  - `SpyBroadcaster implements BroadcasterInterface` : signature identique à celle appelée par `Messenger` (`broadcast($topic, $params, $options, $template)`, à vérifier dans `vendor/raneomik/nette-mercure`) ; `public array $sent` (`list<array{topic: string, params: array, template: string}>`).
  - `final class TestClient` :
    - `__construct(public readonly string $userId, public readonly string $username)` — le premier appel à `request()` connecte cet utilisateur (`User::login(new SimpleIdentity($userId, ['player'], ['username' => $username]))`) avant de lancer le presenter ; les suivants retrouvent l'identité par la session.
    - `request(string $action, array $params = [], string $method = 'GET', array $post = [], bool $ajax = false): TestResult` — fabrique `new Nette\Http\Request(new UrlScript('http://localhost/'), post: $post, cookies: [<nom de session> => $sessionId], headers: $ajax ? ['X-Requested-With' => 'XMLHttpRequest'] : [], method: $method, remoteAddress: '127.0.0.1')`, crée le conteneur, `createPresenter('Game:RockPaperScissors')`, `autoCanonicalize = false`, `run(new Nette\Application\Request('Game:RockPaperScissors', $method, $params + ['action' => $action, 'locale' => 'en'], $post))` ; garde l'id de session (lu après le run, `Session::getId()`), puis `Session::close()`.
    - `signal(string $signal, array $params, bool $ajax = true): TestResult` — `request('game', $params + ['do' => $signal], 'POST', ajax: $ajax)`.
  - `final readonly class TestResult` : `?Nette\Application\Response $response`, `?\Throwable $exception` (une `BadRequestException` est attrapée et rangée ici), `list<array{topic, params, template}> $published` (les entrées de l'espion pour cette requête) ; helpers `html(): string` (rend la `TextResponse`), `snippets(): array` (payload de la `JsonResponse`), `redirectUrl(): ?string`, `publishedTemplates(): list<string>` (noms de fichier seuls, ex. `played.stream.latte`).

- [ ] **Step 1 : écrire le client** (`TestContainer`, `TestClient`, `TestResult`, `SpyBroadcaster`, `config/test.neon`) et un premier test de fumée : `new TestClient('a', 'Alice')->request('default')` → `html()` contient le titre traduit de `game.lobbyTitle`. Points à vérifier en route :
  - le nom de session réel (`session.name` dans la config, ou `session_name()`) pour le cookie ;
  - que `DatabaseExtension` accepte un DSN en paramètre dynamique ; sinon `addStaticParameters` (un conteneur compilé par fichier de test, plus lent mais correct) ;
  - que le remplacement de `http.request` arrive avant toute création de `Session` ou de `User`.
- [ ] **Step 2 : écrire les tests** `RockPaperScissorsPresenterTest.phpt` (A = `new TestClient('a', 'Alice')`, B = `new TestClient('b', 'Bob')`, base partagée via `TestContainer::database()`) :
  - `room id hors masque` : `A->request('game', ['room' => 'x y'])` → `exception` est une `BadRequestException` de code 404
  - `salle inconnue non émise par le lobby` → `redirectUrl()` pointe sur le lobby
  - `lobby puis salle émise` : `A->request('default')`, lire `newRoom` (attribut `href` du bouton « nouvelle partie » dans `html()`, via `Tester\DomQuery`), puis `A->request('game', ['room' => $id])` → rendu OK ; `publishedTemplates()` contient `waitingRooms.stream.latte` sur `room/lobby`
  - `arrivée de B` : `B->request('game', ['room' => $id])` → une publication `joined.stream.latte` sur `room/<id>` avec `params['sender'] === 'b'`
  - `rechargement de B` : `B->request('game', ['room' => $id])` → aucune publication `joined.stream.latte`
  - `coup` : `A->signal('play', ['room' => $id, 'hand' => 'rock'])` → `snippets()` contient `snippet--toasts` et `snippet--opponent` ; publication `played.stream.latte` avec `sender 'a'`
  - `coup en avance` : `A->signal('play', ['room' => $id, 'hand' => 'paper'])` avant B → le snippet `toasts` contient le texte anglais de `game.notYet` ; aucune publication `played`
  - `main inconnue` (`hand: 'banana'`) → `BadRequestException` 404
  - `signal play en GET` : `A->request('game', ['room' => $id, 'do' => 'play', 'hand' => 'rock'])` → `BadRequestException` (refus de `#[Requires(methods: 'POST')]`)
- [ ] **Step 3 : lancer** `make test` — Expected : PASS. Si un test échoue sur un écart de comportement réel par rapport au smoke test de la tâche 6, corriger le code, pas le test.
- [ ] **Step 4 : commit** — `test: presenter tests with an in-house test client and a spy broadcaster`

---

### Task 8 : vérification finale et notes

**Files :**
- Modify : `README.md` (section « Ajouter un jeu » : un moteur + un presenter + des templates, ~10 lignes), `.docker/deploy/README.md` (note sur la migration)

- [ ] **Step 1 :** `make test && make ci` sur une copie propre (`composer install` depuis le lock).
- [ ] **Step 2 :** note de release : migration additive ; quelques coups peuvent être perdus pendant la bascule ; suppression de `game_records` prévue dans la prochaine release (nouvelle migration `DROP TABLE game_records`).
- [ ] **Step 3 :** PR `refactor/game-engine` → `nette-mercure-intergration`, puis tag.

---

## Ensuite (plans séparés, un par jeu)

1. **Morpion** : premier jeu tour par tour. Sièges stables X/O (premier coup = X, ou événement `seated`), fin de partie + revanche via `matchNumber`, `toAll` (info publique), bot minimax, lobby `room/lobby-tic-tac-toe`, traductions `tictactoe.*` ; c'est aussi là qu'on découpe `game.*` en `app.*` générique + `rps.*`.
2. **Puissance 4** : moteur seul, en réutilisant les templates de grille du morpion.
3. **10000 / 5000** : 2 à 6 sièges, `decide` lance les dés (`Rolled{dice}`), tour en plusieurs actions (`roll`, `keep`, `bank`), `ScoringRules` (5 ou 6 dés, ouverture, suite) ; demande un délai par tour ou la présence via l'API d'abonnements Mercure.
4. **Perudo / bataille navale** : `Messenger::toEach()` pour les vues privées (`player/<id>`).
5. **Bot asynchrone** : branché sur la future démo « traitement façon Messenger » (« l'ordi réfléchit… »).
6. **Tests de bout en bout** (hors CI au début) : Playwright en TypeScript (npm et TS déjà dans le projet), deux contextes de navigateur = deux joueurs, contre `make up`. Scénarios : invitation → « a rejoint » reçu par Mercure, révélation simultanée, départ (beacon) → retour en attente et salle relistée au lobby, `/fr/` et `/cs/`. Alternative PHP : Panther en autonome avec `PANTHER_EXTERNAL_BASE_URI`, piloté à la main depuis Nette Tester (son `PantherTestCase` est fait pour PHPUnit).
