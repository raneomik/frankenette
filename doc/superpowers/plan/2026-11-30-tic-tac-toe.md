# Morpion (tic-tac-toe) — plan d'implémentation

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal :** un morpion jouable à deux ou contre l'ordinateur, deuxième jeu sur `GameEngine`, premier tour par tour.

**Architecture :** un moteur `TicTacToeEngine` (règles, sièges, parties via `matchNumber`, ordinateur minimax dans `decide()`), un presenter `TicTacToePresenter` sur `GamePresenter` (signaux `mark!`/`rematch!`, une publication privée par présence), un point d'accroche `arrived()` dans `GamePresenter`. Traductions découpées : `game.*` générique, `rps.*`, `tictactoe.*`.

**Tech Stack :** PHP 8.6, Nette 3 / Latte 3, SQLite, Turbo + Mercure (`Messenger`), Nette Tester, PHPStan 8, ECS, Rector, daisyUI.

**Spec :** `doc/superpowers/specs/2026-11-30-tic-tac-toe-design.md`

## Global Constraints

- Branche `feat/tic-tac-toe`. `doc/` n'est pas commité.
- Tests : `make test` (conteneur, `docker compose exec -e XDEBUG_MODE=off app vendor/bin/tester tests -C -s`). Fin de chaque tâche : `make test` vert ; fin de plan : `make ci` vert.
- ECS : toujours `vendor/bin/ecs … -c .ecs.php` (sans `-c`, ECS génère un `ecs.php` parasite).
- Clé du jeu `tic-tac-toe` ; lobby `room/lobby-tic-tac-toe` (défaut de `GamePresenter::lobbyId()`) ; route `tic-tac-toe`.
- `playerId` de l'ordinateur : `TicTacToeEngine::Computer = 'computer'`.
- Ordinateur : minimax complet, un coup au hasard 1 fois sur 4 (`Randomizer::getInt(1, 4) === 1`).
- `apply()` pur : tout hasard est tiré dans `decide()` et stocké dans l'événement.
- Rate limit des signaux : `$this->rateLimiter->enforce('play', 60, 60)`.
- Interface `GameEngine` inchangée ; `RockPaperScissorsEngine` inchangé hormis ses clés de traduction.
- Toutes les chaînes visibles en en/fr/cs.

## Review Focus

1. Spectateur (3ᵉ présence) qui clique une case ou « Revanche » : refusé avec un toast, rien d'écrit — test dans la tâche 2.
2. Arrivée d'un spectateur après une partie *entre humains* terminée : ne relance pas de partie — test dans la tâche 3.
3. Double clic / deux onglets du même joueur : le second `mark` est refusé (`notYourTurn`), une seule marque écrite — test dans la tâche 2.
4. Adversaire parti puis revenu avant que l'autre rejoue : il retrouve la grille d'origine — test dans la tâche 3.
5. Case hors bornes ou non numérique dans le POST : 404, pas de 500 — test dans la tâche 4.

---

### Task 1 : découpage des traductions (`rps.*`)

**Files :**
- Create : `i18n/rps.{en,fr,cs}.neon`
- Modify : `i18n/game.{en,fr,cs}.neon`, `app/Presentation/Game/RockPaperScissors/**/*.latte`, `RockPaperScissorsPresenter.php`, `app/Model/Game/RockPaperScissors/RockPaperScissorsEngine.php` (clés `game.unknownHand|noOpponent|notYet` → `rps.*`), `tests/Model/Game/RockPaperScissorsEngineTest.phpt`, `tests/Presentation/Game/RockPaperScissorsPresenterTest.phpt`, `app/Presentation/Seo/*` et `Home/*.latte` s'ils lisent `game.title`/`game.description`.

**Interfaces :**
- Produces : `game.*` = `you, vs, computer, newGame, join, cleanAll, playAgainst, copyInvite, backToLobby, previous, next, waiting, joined, playerJoined, notification, left, roomGone`. Tout le reste de `game.*` actuel passe tel quel (mêmes sous-clés) dans `rps.*`.

- [ ] **Step 1 : test** — dans `RockPaperScissorsPresenterTest.phpt`, nouveau test `translations: no raw key on the lobby and game pages` : ouvrir `default` puis `game` d'une salle neuve et `Assert::notContains('game.', $html)` et `Assert::notContains('rps.', $html)` sur les deux pages (le traducteur renvoie la clé brute quand elle manque). Dans `RockPaperScissorsEngineTest`, remplacer `'game.notYet'` par `'rps.notYet'`.
- [ ] **Step 2 :** `make test` → FAIL (`rps.notYet` attendu, `game.notYet` reçu).
- [ ] **Step 3 :** déplacer les clés (3 langues), remplacer `game.<clé spécifique>` par `rps.<clé>` dans les templates, le presenter et le moteur RPS. `grep -rn "game\.\(title\|hand\|beats\|rules\|draw\|win\|lose\|hasPlayed\|thinking\|notYet\|moveIn\|soloHint\)" app` ne renvoie plus rien.
- [ ] **Step 4 :** `make test` → OK.
- [ ] **Step 5 :** commit `refactor(i18n): rock paper scissors strings move to rps.*, game.* keeps the shared room strings`.

### Task 2 : moteur du morpion entre deux humains

**Files :**
- Create : `app/Model/Game/TicTacToe/TicTacToeEngine.php`, `TicTacToeState.php`, `Value/TicTacToeView.php`
- Modify : `config/services.neon` (enregistrer le moteur)
- Test : `tests/Model/Game/TicTacToeEngineTest.phpt` (même helper `room(array $players)` que `RockPaperScissorsEngineTest`, clé `tic-tac-toe`)

**Interfaces :**
- Consumes : `GameEngine`, `State`, `Event`, `Move`, `IllegalMove`, `Seats`, `Player`, `GamePlay`, `EventStore`, `RoomFacade`.
- Produces :
  - `final readonly class TicTacToeEngine implements GameEngine` (`@implements GameEngine<TicTacToeState, TicTacToeView>`), `__construct(private Randomizer $randomizer = new Randomizer())`, `const string Computer = 'computer'`, `key(): 'tic-tac-toe'`, `seats(): new Seats(2, 2)`.
  - Moves : `new Move('mark', ['cell' => int 0..8])`, `new Move('rematch')`.
  - Events : `new Event('marked', $playerId, ['cell' => $cell], $matchNumber)`, `new Event('matchStarted', $playerId, [], $matchNumber + 1)`.
  - `final readonly class TicTacToeState implements State` : `list<Player> $players`, `int $matchNumber = 1`, `array<int, string|null> $board` (9 cases), `?string $x`, `?string $o`, `?string $firstOfNextMatch`, `list<array{x: string, o: string, winner: ?string}> $results` ; méthodes `turn(): ?string` (userId attendu, `null` si partie finie ou X inconnu), `winner(): ?string`, `winningLine(): list<int>`, `isFull(): bool`, `isOver(): bool`, `isPresent(string $userId): bool`.
  - `final readonly class TicTacToeView` : `list<'X'|'O'|null> $cells`, `?string $mySymbol`, `bool $myTurn`, `?string $xName`, `?string $oName`, `?Result $outcome` (enum `App\Model\Game\RockPaperScissors\Enum\Result`, cas seulement), `list<int> $winningLine`, `int $myScore`, `int $theirScore`, `bool $canRematch`, `bool $solo`, `bool $spectator`, `bool $waiting`. `xName`/`oName` : `username` de la présence, ou `null` pour l'ordinateur (le template affiche `game.computer`).
  - Clés d'`IllegalMove` : `tictactoe.over`, `tictactoe.taken`, `tictactoe.notYourTurn`, `tictactoe.spectator`, `tictactoe.noRematch`.

- [ ] **Step 1 : tests** (joueurs `a` Alice, `b` Bob, `c` Carol arrivés dans cet ordre) :
  - `first to mark is X and starts, turns alternate` : `a` marque 4 → `view(...,'a')->mySymbol === 'X'`, `b` voit `'O'` et `myTurn === true` ; `a` remarque → `IllegalMove` `tictactoe.notYourTurn` et `Assert::count(1, $store->load('r1'))` (Review Focus 3).
  - `taken cell is refused` : `a` 4, `b` 4 → `tictactoe.taken`.
  - `the 8 lines win` : pour chaque ligne `[0,1,2],[3,4,5],[6,7,8],[0,3,6],[1,4,7],[2,5,8],[0,4,8],[2,4,6]`, une partie où X la complète → `outcome === Result::Win` pour X, `Lose` pour O, `winningLine` égale à la ligne, `isOver() === true`, un `mark` de plus → `tictactoe.over`.
  - `full board without line is a draw` : X 0,2,3,7,5 / O 1,4,6,8 → `Result::Draw`, `winningLine === []`.
  - `rematch: O of the previous match starts, score counts` : partie gagnée par `a` (X) ; `b` envoie `rematch` → événement `matchStarted` avec `matchNumber` 2, grille vide ; `a` marque → `tictactoe.notYourTurn` ; `b` marque → `b` est X ; vue de `a` : `myScore === 1`, `theirScore === 0`.
  - `rematch refused while the match runs` : `tictactoe.noRematch`.
  - `spectator cannot play nor rematch` (Review Focus 1) : `a` et `b` jouent, `c` marque → `tictactoe.spectator` ; partie finie, `c` `rematch` → `tictactoe.noRematch` ; `view(...,'c')` : `spectator === true`, `mySymbol === null`, `myTurn === false`.
- [ ] **Step 2 :** `make test` → FAIL (classe absente).
- [ ] **Step 3 :** implémenter. Règles de siège de `decide(mark)`, dans l'ordre : partie finie → `over` ; case hors 0..8 ou occupée → `taken` ; si `x` et `o` connus : joueur non assis → `spectator`, pas son tour → `notYourTurn` ; si seul `x` connu : O = premier humain présent ≠ X par ordre d'arrivée (sinon l'ordinateur, tâche 3), un autre joueur → `spectator` ; si personne n'a joué : le joueur doit être `firstOfNextMatch` quand il est défini et présent, sinon l'un des deux premiers humains présents (autre → `spectator` ; l'autre des deux qui joue alors que `firstOfNextMatch` doit commencer → `notYourTurn`). `apply(marked)` fixe `x` puis `o` au premier marquage de chacun et, en fin de partie, ajoute à `results` ; `firstOfNextMatch` = `o` si la partie était entre humains, sinon `null`. `apply(matchStarted)` : nouvelle grille, `x`/`o` à `null`. Score de la vue : résultats où `{x, o}` = `{moi, mon adversaire}`.
- [ ] **Step 4 :** `make test` → OK ; `vendor/bin/phpstan` → OK.
- [ ] **Step 5 :** commit `feat(tic-tac-toe): engine for two players, seats, rematch and score`.

### Task 3 : ordinateur, solo, départ et arrivée

**Files :**
- Modify : `app/Model/Game/TicTacToe/TicTacToeEngine.php`, `TicTacToeState.php` si besoin
- Test : `tests/Model/Game/TicTacToeEngineTest.phpt`

**Interfaces :**
- Produces : `public function bestCell(TicTacToeState $state): int` (minimax pur, à égalité la plus petite case) ; dans `decide(mark)` en solo, deux événements `marked` (humain puis `computer`) ; règles `rematch` étendues.

- [ ] **Step 1 : tests** (Randomizer `new Randomizer(new Xoshiro256StarStar(<graine>))` où le moteur tient compte du hasard ; `bestCell` testé seul) :
  - `bestCell wins when it can, blocks otherwise` : X(humain) 0,1 / O(ordi) 3,4, tour de O → 5 ; X 0,1 / O 4, tour de O → 2.
  - `solo: the computer answers in the same transaction` : seul `a` présent ; `a` marque 0 → 2 événements, le second `playerId === 'computer'` ; vue de `a` : `solo === true`, `oName === null`, `myTurn === true`.
  - `solo: the computer plays at random about 1 time in 4` : `decide()` appelé 400 fois sur le même état (seul `a` présent, grille vide, `mark` 0), moteur seedé ; nombre de réponses de l'ordinateur ≠ 4 (seule réponse qui ne perd pas) dans [50, 150] (attendu ≈ 400 × ¼ × ⅞ = 87).
  - `arrival during a solo match starts a new match` : `a` joue contre l'ordinateur, `b` arrive et envoie `rematch` → `matchStarted` ; vue de `a` : grille vide, `solo === false`, `waiting === false`.
  - `a spectator arriving after a human match does not restart it` (Review Focus 2) : `a`/`b` finissent une partie, `c` arrive, `rematch` de `c` → `tictactoe.noRematch`.
  - `opponent left: the one who stays plays a new match against the computer` : `a`/`b` jouent 2 coups, `b` quitte (`RoomFacade::leave`) ; vue de `a` : `waiting === true`, `cells` tous `null`, `myTurn === true` ; `a` marque 4 → événements `matchStarted`, `marked a`, `marked computer`.
  - `opponent back before the next move finds the board` (Review Focus 4) : idem jusqu'au départ, `b` revient (`join`) ; vue de `a` : les 2 marques d'origine, `waiting === false`.
- [ ] **Step 2 :** `make test` → FAIL.
- [ ] **Step 3 :** implémenter : adversaire = ordinateur si aucun autre humain présent (siège O libre) ; après le coup humain, si la partie n'est pas finie, coup de l'ordinateur `1 === getInt(1, 4) ? case libre au hasard : bestCell()`. Adversaire humain assis mais absent et partie non finie : le coup de celui qui reste produit `matchStarted` + son coup (+ réponse de l'ordinateur). `rematch` autorisé : joueur assis d'une partie finie, ou humain non assis quand O de la partie en cours est l'ordinateur. Vue : adversaire humain absent et partie non finie → grille vide, `waiting`, `myTurn`.
- [ ] **Step 4 :** `make test` → OK ; phpstan OK.
- [ ] **Step 5 :** commit `feat(tic-tac-toe): computer opponent while waiting, departures and arrivals`.

### Task 4 : presenter, pages et câblage

**Files :**
- Modify : `app/Presentation/Game/GamePresenter.php` (hook `arrived()`), `app/Core/RouterFactory.php`, `app/Presentation/Home/default.latte`, `app/Presentation/Seo/SeoPresenter.php` (`Pages`), `tests/Support/TestClient.php` (paramètre `string $presenter = 'Game:RockPaperScissors'` au constructeur, utilisé à la place de la constante), `README.md` (« Adding a game » : citer le morpion comme exemple tour par tour)
- Create : `app/Presentation/Game/TicTacToe/{TicTacToePresenter.php,TicTacToeTemplate.php,@layout.latte,default.latte,game.latte}`, `template/{_board.latte,_waitingRooms.latte,joined.stream.latte,left.stream.latte,played.stream.latte,waitingRooms.stream.latte}`, `i18n/tictactoe.{en,fr,cs}.neon`
- Test : `tests/Presentation/Game/TicTacToePresenterTest.phpt`

**Interfaces :**
- Consumes : tâches 2–3 ; `Messenger::toPlayer(string $playerId, string $template, array $params)` ; `RoomFacade::players()`.
- Produces :
  - `GamePresenter::arrived(string $room, string $playerId): void` (protégée, vide par défaut), appelée dans `actionGame()` juste après un `join()` qui renvoie `true`, avant `notifyJoined()`.
  - `TicTacToePresenter` (`@extends GamePresenter<TicTacToeState, TicTacToeView>`) : `handleMark(string $room, int $cell)` et `handleRematch(string $room)`, `#[Requires(methods: 'POST')]`, case hors 0..8 → `$this->error()` (404) ; `arrived()` = `rematch` en ignorant `IllegalMove`.
  - Après chaque coup : `rooms->join($room, key, $myId, username)` (rafraîchit `joinedAt`, comme RPS).
  - Après chaque coup ou revanche : redraw des snippets `board` et `toasts` pour le joueur ; pour chaque présence ≠ joueur, `toPlayer($id, streamTemplate('played'), ['player' => username, 'state' => view(state, $id)])`.
  - Snippet `board` = `template/_board.latte` (`{parameters TicTacToeView $state}`), cases libres = `<button name="cell" value="N">` d'un formulaire POST `mark!`, `aria-label` « ligne L, colonne C » traduit, `disabled` hors de mon tour ; bouton « Revanche » si `canRematch`.
  - `tictactoe.*` : `title, description, inviteDescription, lobbyTitle, rules, rulesHint, yourTurn, theirTurn (%player%), win, lose, draw, rematch, cell (%row%, %col%), soloHint, spectating, hasPlayed, over, taken, notYourTurn, spectator, noRematch`.

- [ ] **Step 1 : tests** (`new TestClient('a', 'Alice', 'Game:TicTacToe')`, helpers `newRoom`/`sent` comme le test RPS, lien `~^/tic-tac-toe/…/game$~`) :
  - `solo: my mark and the computer answer in the board snippet` : `a` ouvre la salle, `signal('mark', ['room' => $r, 'cell' => 4])` → snippet `snippet--board` avec 2 marques, aucune publication `played`.
  - `arrival during solo: Alice gets an empty board` : `b` ouvre la salle → une publication `joined.stream.latte` sur `room/<r>` dont `params['state']->cells` sont tous `null`.
  - `a mark goes privately to every other presence` : `a`, `b`, `c` dans la salle, `a` marque → 2 publications `played.stream.latte`, topics `player/b` et `player/c`, chacune avec la vue de son destinataire (`spectator` vrai pour `c`).
  - `illegal move: toast, nothing published` : `b` marque hors tour → toast contenant le texte de `tictactoe.notYourTurn`, aucune publication.
  - `out of range cell: 404` (Review Focus 5) : `cell` = 9 puis `'x'` → `BadRequestException` 404.
  - `no raw translation key` : pages `default` et `game` sans `tictactoe.` ni `game.`.
- [ ] **Step 2 :** `make test` → FAIL.
- [ ] **Step 3 :** implémenter (structure de `RockPaperScissorsPresenter` et de ses templates, une seule carte pour la grille, schéma de la spec ; lien d'invitation, push, retour au lobby et `data-leave-url` repris de `RockPaperScissors/game.latte`). Route `$locale . 'tic-tac-toe[/<room [A-Za-z0-9-]{1,64}>]/<action>'` → `'TicTacToe:default'` dans le même `withModule('Game')`. Bouton vers `:Game:TicTacToe:default` sur l'accueil, `':Game:TicTacToe:default'` dans `SeoPresenter::Pages`.
- [ ] **Step 4 :** `make test` → OK ; `make ci` → OK.
- [ ] **Step 5 :** smoke test HTTP à deux sessions (curl, comme pour PR #5) : lobby, salle, `mark` solo, arrivée de B, page de A grille vide.
- [ ] **Step 6 :** commit `feat(tic-tac-toe): presenter, pages, lobby and route`.
