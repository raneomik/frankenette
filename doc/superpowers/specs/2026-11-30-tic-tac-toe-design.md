# Morpion (tic-tac-toe) — conception

## Intention

Deuxième jeu sur le moteur à événements (`GameEngine`, PR #5), premier jeu **tour par tour**. Le but est double :
un jeu jouable (à deux ou contre l'ordinateur), et la preuve que le moteur tient ce qu'il promet avant Puissance 4
et le 10000 : sièges stables, fin de partie, revanche (`matchNumber`), coups publics, ordinateur côté moteur.

## Objectifs

- Morpion 3×3 à deux joueurs humains dans une salle, invitation par lien, lobby propre au jeu.
- En attendant un adversaire, partie contre l'ordinateur (minimax avec un peu de hasard), enregistrée comme une vraie partie.
- Fin de partie (3 alignés ou grille pleine) avec ligne gagnante en évidence, bouton « Revanche », score entre les deux humains.
- Un troisième visiteur arrivé par le lien regarde la partie sans jouer.
- Découpage des traductions : le générique (salles, lobby, invitation) reste dans `game.*`, le spécifique part dans `rps.*` et `tictactoe.*`.

## Non-objectifs

- Pas de réglage de difficulté, pas de chronomètre par coup, pas de détection de déconnexion (beacon + `cleanRooms` comme aujourd'hui).
- Pas d'ordinateur asynchrone (« l'ordi réfléchit… ») : point 5 du plan moteur, plus tard.
- Pas de `Messenger::toEach()` générique : une boucle sur `toPlayer()` suffit ici (voir Diffusion).
- Pas de changement visible sur pierre-feuille-ciseaux (hors renommage des clés de traduction).

## Anti-objectifs

- L'ordinateur imbattable (on s'ennuie) ou trop faible pour être un adversaire.
- Une grille où l'ordinateur n'a pas encore répondu, ou deux coups simultanés qui passent tous les deux.
- Un adversaire qui voit « à toi de jouer » alors que ce n'est pas son tour (diffusion d'une seule vue à tout le monde).
- Toucher l'interface `GameEngine` ou casser `RockPaperScissorsEngine`.

## Contraintes

- Stack et conventions existantes : Nette 3, Latte 3, SQLite/WAL, Turbo + Mercure via `Messenger`, PHPStan niveau 8, ECS, Rector, Nette Tester (`make test` dans le conteneur), `make ci` vert.
- `GamePlay::state()` rejoue **tous** les événements de la salle, toutes parties confondues : c'est le moteur qui gère `matchNumber` dans `apply()`.
- `apply()` pur et déterministe : le hasard de l'ordinateur est tiré dans `decide()` et stocké dans l'événement.
- Les topics et la clé du jeu respectent `[A-Za-z0-9-]` (TopicAccess, masque du routeur).
- Rate limit sur les coups comme pour pierre-feuille-ciseaux (`play`, 60/60 s).

## Approches envisagées

**Où vit l'ordinateur.**
- **A. Dans le moteur (retenue).** En solo, `decide()` renvoie le coup de l'humain *et* la réponse de l'ordinateur ; une transaction, une écriture. Hasard via `Random\Randomizer` injecté (tests déterministes). Réutilisable pour Puissance 4 (minimax à profondeur limitée).
- B. Dans le presenter : second appel à `GamePlay::play()` au nom de l'ordinateur. Moteur ignorant du bot, mais deux transactions avec une fenêtre entre les deux. Pertinent seulement pour un bot asynchrone.

**Mode solo** (décision de l'utilisateur, parmi trois) : contre l'ordinateur en attendant un adversaire, coups enregistrés ;
l'arrivée d'un humain démarre une nouvelle partie. Écartés : salle solo privée depuis le lobby (perd le « je joue en attendant ») ;
solo en session (contourne le moteur qu'on veut valider).

**Arrivée d'un adversaire** : traitée comme une revanche (même coup `rematch`), via un point d'accroche dans `GamePresenter`,
sans toucher à `GameEngine`.

## Décisions (validées avec l'utilisateur)

- Solo contre l'ordinateur en attendant, enregistré ; arrivée d'un humain → nouvelle partie (`matchNumber` + 1).
- Le premier à jouer d'une partie prend X et commence, l'autre O. En solo, l'humain commence toujours.
- Fin de partie : ligne gagnante en évidence, bouton « Revanche » ; à la revanche, celui qui avait O commence. Score des victoires entre les deux humains (parties contre l'ordinateur exclues).
- Départ en cours de partie : la grille reste ; le joueur qui revient avec sa session la retrouve. Celui qui reste repasse en attente et peut jouer contre l'ordinateur (ce qui démarre une nouvelle partie).
- Salle pleine : plus listée au lobby ; un visiteur arrivé par le lien est spectateur (lecture seule).
- Ordinateur : minimax complet (9 cases, coût négligeable) qui joue un coup au hasard 1 fois sur 4.
- Ordinateur dans le moteur (approche A).

## Conception

### Moteur — `App\Model\Game\TicTacToe\`

- `TicTacToeEngine implements GameEngine` ; clé `tic-tac-toe` (lobby `room/lobby-tic-tac-toe`, session `tic-tac-toe.newRooms`) ; `Seats(2, 2)` (l'ordinateur n'est pas une présence).
- Constante `TicTacToeEngine::Computer = 'computer'` : `playerId` des coups de l'ordinateur (jamais un id de session : ceux-ci viennent de `Randomiser::id()`).
- Événements (tous portent le `matchNumber` de leur partie) :
  - `marked {cell: 0..8}`, `playerId` = humain ou `computer` ;
  - `matchStarted {}` avec `matchNumber` = précédent + 1, `playerId` = celui qui l'a provoqué. N'efface rien en base : `apply()` repart d'une grille vide.
- `TicTacToeState` (readonly) : `players` (présences, ordre d'arrivée), `matchNumber`, `board` (9 cases : `userId|null`), `x`/`o` (`userId|null`, `o` peut valoir `computer`), `firstOfNextMatch` (celui qui avait O dans une partie entre humains, pour la revanche ; `null` après une partie contre l'ordinateur), `results` (liste `{x, o, winner|null}` des parties terminées, pour le score), helpers `turn()`, `winner()`, `winningLine()`, `isFull()`.
- `apply()` :
  - `marked` : X = premier joueur à marquer dans la partie, O = le second ; pose la marque ; si la partie se termine, ajoute le résultat.
  - `matchStarted` : nouvelle grille, `x`/`o` à `null`, `matchNumber` de l'événement.
- `decide(state, playerId, Move)` :
  - `mark {cell}` :
    - partie terminée → `IllegalMove('tictactoe.over')` ;
    - case hors 0..8 ou occupée → `IllegalMove('tictactoe.taken')` (case hors bornes : 404 côté presenter, comme une main inconnue) ;
    - **siège** : si X et O sont pris, seul celui dont c'est le tour joue (`tictactoe.notYourTurn`, ou `tictactoe.spectator` pour un non-assis). Si seul X est pris : O revient au premier autre humain présent par ordre d'arrivée, sinon à l'ordinateur. Si personne n'a joué : le joueur doit être `firstOfNextMatch` quand il est défini et présent, sinon l'un des deux premiers humains présents.
    - **adversaire parti** : si l'adversaire humain de la partie en cours n'est plus présent et que celui qui reste joue, `decide()` renvoie `matchStarted` puis le coup (nouvelle partie contre l'ordinateur).
    - **solo** : si l'adversaire est l'ordinateur et que la partie n'est pas finie après le coup, ajoute `marked` de `computer` (minimax ; 1 fois sur 4 une case libre au hasard).
  - `rematch` : autorisé pour un joueur assis (X ou O) d'une partie terminée, ou pour un humain non assis quand la partie en cours (finie ou non) se joue contre l'ordinateur (arrivée d'un adversaire). Sinon `IllegalMove('tictactoe.noRematch')` : un spectateur arrivé après une partie entre humains ne relance rien. Renvoie `matchStarted`.
- `view(state, viewerId)` → `TicTacToeView` : `cells` (9 × `'X'|'O'|null`), `mySymbol` (`null` = spectateur), `myTurn`, `xName`/`oName` (nom de l'ordinateur traduit par le presenter, comme `game.computer`), `outcome` (`Result` win/lose/draw/null, réutiliser l'enum de pierre-feuille-ciseaux si elle convient, sinon un enum propre), `winningLine` (`list<int>`), `myScore`/`theirScore`, `canRematch`, `solo`, `spectator`, `waiting` (aucun adversaire humain présent).
  - Adversaire humain parti, partie non finie : la vue de celui qui reste montre une **grille vide jouable** (le prochain coup démarre une partie contre l'ordinateur) ; la grille stockée n'est pas touchée et réapparaît si l'adversaire revient avant ce coup (le `joined` envoie la vue à jour).
- `isOver()` : partie courante gagnée ou grille pleine.

### Presenter — `App\Presentation\Game\TicTacToe\TicTacToePresenter extends GamePresenter`

- `engine()`, `renderGame()` (vue courante), signaux POST `mark!(room, cell)` et `rematch!(room)` avec rate limit, `IllegalMove` → toast d'avertissement, Post/Redirect/Get sans JS, `rooms->join()` après un coup (rafraîchit `joinedAt`), comme `handlePlay` de pierre-feuille-ciseaux.
- **Point d'accroche générique** dans `GamePresenter::actionGame()` : `protected function arrived(string $room, string $playerId): void {}` appelé après `rooms->join()` réussi et **avant** `notifyJoined()` (la vue envoyée à celui qui attend doit déjà montrer la nouvelle partie). Le morpion le surcharge : `gamePlay->play(rematch)`, `IllegalMove` ignorée (rien à recommencer).
- **Diffusion** : après un coup, une publication privée par présence autre que le joueur (`Messenger::toPlayer()`, topic `player/<id>`, déjà écouté par le layout), chacune avec **sa** vue (adversaire et spectateurs). Le joueur lui-même reçoit le redraw du snippet. Le `joined` et le `left` génériques restent tels quels (vue de l'adversaire).
- Templates sous `app/Presentation/Game/TicTacToe/` : `@layout.latte`, `default.latte` (lobby), `game.latte`, `template/_board.latte`, `template/{joined,left,played,waitingRooms}.stream.latte`, `TicTacToeTemplate`.
- Page de jeu : même structure que pierre-feuille-ciseaux (lien d'invitation, notifications push, retour au lobby, `data-leave-url`), une seule carte avec la grille :

```
   Alice (X)   2 – 1   Bob (O)
  ┌───┬───┬───┐
  │ X │   │ O │      cases libres = boutons quand c'est mon tour
  ├───┼───┼───┤      ligne gagnante en surbrillance
  │   │ X │   │
  ├───┼───┼───┤
  │ O │   │ X │
  └───┴───┴───┘
     Tu as gagné !   [ Revanche ]
```

  Cases libres = `<button>` dans un formulaire POST (marche sans JS, accessible : libellé « Case ligne 2, colonne 3 »), désactivées hors de mon tour et pour un spectateur.

### Câblage

- Route `[<locale>/]tic-tac-toe[/<room>]/<action>` → `TicTacToe:default` dans le `withModule('Game')` de `RouterFactory`.
- `config/services.neon` : le moteur (avec son `Randomizer`). Lien depuis l'accueil (`Home/default.latte`), page dans le sitemap (`SeoPresenter::Pages`).

### Traductions

- `i18n/game.*.neon` garde le générique des salles : attente, invitation, lobby, arrivée/départ, notification, salle disparue, retour au lobby, ordinateur, toi, etc.
- Nouveaux domaines `i18n/rps.{fr,en,cs}.neon` (titres, mains, règles, `beats`/`beatenBy`, résultats de manche, `notYet`, `moveIn`…) et `i18n/tictactoe.{fr,en,cs}.neon`. Templates et presenter de pierre-feuille-ciseaux mis à jour.
- Choix : `game.*` reste le générique plutôt que `app.*` comme l'annonçait le plan moteur, car `app.*` existe déjà pour le site entier (copie, push) ; moins de renommages.

### Tests

- `TicTacToeEngineTest` : alternance et tour, case prise, victoire sur les 8 lignes, grille pleine, revanche (O de la partie précédente commence), arrivée pendant le solo, adversaire parti, spectateur refusé, score entre humains seulement, bot : prend un coup gagnant / bloque une défaite (hasard neutralisé), 1 coup sur 4 aléatoire (`Randomizer` à graine fixe).
- `TicTacToePresenterTest` (client de test existant) : solo (coup + réponse de l'ordinateur dans le snippet), arrivée d'un humain → `joined` avec grille vide, coup → une publication `player/<id>` par autre présence, revanche, spectateur.
- Pierre-feuille-ciseaux : la suite existante reste verte après le découpage des traductions.

## Laissé au constructeur

- Noms exacts des classes de valeur et des clés de traduction, mise en page fine de la grille (daisyUI), emoji ou lettres pour X/O.
- Réutiliser `Result` de pierre-feuille-ciseaux ou créer un enum commun : selon ce qui reste propre.
- Ordre des commits (proposition : traductions d'abord, puis moteur, presenter, câblage).
