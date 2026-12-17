# Tebak Kalimat (Guess the Phrase)

A Laravel 13 (PHP 8.3+) party game in Indonesian, a bit like hangman. Players take turns guessing a letter or the whole phrase, and can buy hints.

**It was turned into real multiplayer (polling, no database) in four phases, all done.**
- Phase 1: game state lives in JSON room files instead of the session.
- Phase 2: each player joins from their own browser with a room code, name and avatar. The host picks the packs and presses Start, and the lobby updates by polling.
- Phase 3: the game screen polls, only the current player can act, the browser only gets a masked word, and the breaks between turns and rounds are timed by the server.
- Phase 4: presence (who is online), host handover when the host goes offline, skipping offline players, kicking mid-game, ending the game early, and the green/yellow turn glow.

The plan and decisions are in Claude's memory (`deferred-features`): no database ever (it must run on any PC with only PHP + Composer), no cron, polling with a configurable interval, server-timed breaks between rounds, the room code in the URL.

To play from other devices, run `php artisan serve --host=0.0.0.0` and open the PC's LAN IP. The lobby's invite link uses whatever address the host's browser used, so a host on `127.0.0.1` gets a link only that PC can open.

UI text and code comments are in **Indonesian**. Keep new UI strings and comments in Indonesian too.

## Run it

```powershell
composer install
php artisan serve
```

- **Never run `php artisan migrate`, `db:seed` or similar without asking the user first.** The game doesn't need any tables, and it must stay that way (see State below).
- Read the real `.env`, not `.env.example`, before saying how anything is configured. The real one uses `SESSION_DRIVER=file`, `CACHE_STORE=file`, `LOG_CHANNEL=daily` (logs go to `storage/logs/laravel-YYYY-MM-DD.log`) and `SESSION_LIFETIME=300`.
- **The user doesn't keep a config cache.** They run `php artisan config:clear`, so Laravel reads `config/` directly. If `bootstrap/cache/config.php` exists, it's stale: settings missing from it read as null. `MainService` has no fallback defaults (the user's choice), so a stale cache makes hints cost 0 and unlock from turn 1. When a config change "doesn't apply", check for that file first.
- There are no real tests (only Laravel's example tests). To verify changes, run `php artisan serve`, then drive the flow with `curl` (with a cookie jar) and/or the browser pane.
- **PHP extensions `gd` and `exif`** are needed for images in player-made packs (see Player-made packs below). The user turned both on in their php.ini (2026-12-05), with OPcache still on, and plain `php artisan serve` works. Don't edit their php.ini.
- **Don't load `gd` with `php -d extension=gd`, `PHP_INI_SCAN_DIR` or a copied ini (`-c`):** on this PHP (8.5.7 ZTS, Windows) that made every request in the built-in web server fail with `Cannot instantiate interface RecursiveIterator` while OPcache was on. Loading it from the real php.ini is fine. The README mentions `opcache.enable=0` only as a fallback.

## Branches

The game code is on `main_local`. `main` only has the README. Work branches are merged into `main_local` with a normal `git merge`: `main_local` already has merge commits, so `--ff-only` fails.

## State: rooms are JSON files (`app/Services/RoomStore.php`)

No database. Each game is a **room** with a 6-character code (`RoomStore::CODE_PATTERN`, `[A-HJ-NP-Z2-9]{6}`, no 0/O/1/I):

```
storage/app/private/rooms/<CODE>/state.json   ← the whole room (pretty-printed JSON)
storage/app/private/rooms/<CODE>/.lock        ← only for flock()
storage/app/private/rooms/<CODE>/presence/<player id>  ← empty; its mtime = when that player was last seen
storage/app/private/rooms/.last-cleanup       ← stamp for the lazy cleanup
```

- **Never read or write `state.json` directly.** Use `RoomStore::read($code)` (shared lock) or `RoomStore::mutate($code, function (array &$room) { … })` (exclusive lock). `mutate()` writes only if `$room` changed: it bumps `version`, sets `updatedAt`, writes `state.json.tmp` and renames it over `state.json`, so the file is never half-written. It returns the callback's return value. Controllers build their response **inside** the callback, so a whole action happens under one lock. It throws `App\Exceptions\RoomNotFoundException`, which renders as JSON 404 or a redirect to the main menu, if the room is gone. Readers take the lock too, because on Windows a locked file can't be read or replaced underneath someone else.
- **Who may open a room: its players.**
  - "Buat Room" (`MainController::start_new_game`: room name, your name, avatar) and "Gabung Room" (`join_room`: code, name, avatar) each give the browser a random token.
  - The token's sha256 hash goes on that player's entry as `tokenHash`, and the browser gets the encrypted cookie `tk_room` = `{code, token}` (`app/Services/RoomCookie.php`, 7 days).
  - `RoomAccess` middleware finds the player whose `tokenHash` matches, on every `game/{roomCode}/…` route.
  - The creator is the first player and the host (`hostPlayerId`).
- **One browser = one player in one room.** Creating or joining is refused while the cookie's room still exists, the browser is a player there, and its game isn't finished (`mustLeaveFirst()`). A finished room is simply left behind. To play two players on one PC, use a second browser or a private window.
- **Joining:**
  - only before Start;
  - only while the room isn't full: "Buat Room" picks `maxPlayers` from `RoomPlayers::MAX_PLAYERS_OPTIONS` (2, 4, 6, 8, 12, 16, 20, 24; default 8, including the host). `RoomPlayers::isFull()` compares `activeCount()` (players without `leftAt`) with `maxPlayers()`; rooms without the field count as 24;
  - names are unique per room, case-insensitive, `[\w\- ]`, max 20;
  - avatars are unique per room;
  - all checked inside `mutate()`.

  The join form calls `room-preview/{code}` (throttled, like `join-room`) to show the room name, `playerCount`/`maxPlayers` (or "sudah penuh" when `full`) and grey out taken avatars; its "Gabung!" button is disabled for full or started rooms. The lobby shows "Daftar Pemain (n/max)". The lobby's invite link is `/?join=CODE`, which opens that form with the code filled in. Its "QR Code" button (every player sees it) shows that same link as a QR code in a SweetAlert, built in the browser by `qrcode-generator` from jsDelivr, the same CDN as Bootstrap. A scanning phone still picks its own name and avatar in the join form. The popup warns when the link's host is localhost.
- **Leaving** (`leave_room()`, "Keluar Room" in the lobby, room details and main menu):
  - in the lobby, the player is removed;
  - mid-game, they stay in `playersList` (their score and turn order are still used) but lose `tokenHash` and get `leftAt`. `nextTurnOrder()` skips them, and if it was their turn, the turn passes at once (a `left` entry goes in `turnLog`);
  - after game over, the room isn't touched.

  If the host leaves, `hostPlayerId` passes to the earliest-joined player still in the room, online players first. If nobody is left, the room is deleted (after `mutate()` returns, because `delete()` takes the same lock).
- **Presence (who is online):**
  - `RoomAccess` calls `RoomStore::touchPresence()` on every room request (page loads and polls), which touches `presence/<player id>`. That's a separate file with no lock, so an "unchanged" poll still writes nothing to `state.json`.
  - `RoomStore::lastSeen()` reads the mtimes. `RoomPlayers::onlineIds()` = players without `leftAt` seen within `RoomPlayers::offlineAfterSeconds()`: `game.player_offline_after_seconds` (30), but at least 10 s and always longer than a hidden tab's poll (5× the interval + 5 s).
  - Online status doesn't change `version`, so every poll answer (also `unchanged`) carries `online` (player ids).
  - **Host handover:** when the host is offline (or gone) and someone else is online, `handOverHostIfOffline()` moves `hostPlayerId` to the earliest-joined online player and adds a `host_changed` event. It runs from the lobby poll and the game screen poll. The old host stays a normal player when they come back.
  - **Skipping offline players:** when the current player is offline outside a break, `skipOfflinePlayers()` passes the turn (no penalty), logs `skipped` in `turnLog` and adds a `skipped` event, repeating until an online player has the turn. They get their turns again once they're back online.
- **Host-only, checked on the server:**
  - start;
  - kick (`kick_player()`, not yourself, not after game over): in the lobby the player is removed; mid-game it's like leaving (`removeFromGame($room, $id, 'kicked')`: `leftAt`, `kicked: true`, a `kicked` turnLog entry and event);
  - end the game early (`end_game()`): sets `endTime` and starts a 3 s `game_ended` break (with the unfinished round's answer), then every screen goes to game over;
  - delete room.

  The lobby only shows the pack settings, Start and its kick buttons to the host. The "Detail Room" modal (in the layout, any room page) shows each player's online status and, for the current host (`youAreHost` from `room_details()`, not the page's `$currentRoom`, because the host can change), kick buttons and "Akhiri Game" / "Hapus Room".
- **Kicked players** get "Kamu dikeluarkan dari room ini oleh host." (`RoomAccess::KICKED`): kicking stores the player's `tokenHash` in `kickedTokenHashes`. `RoomAccess` only forgets the `tk_room` cookie on page loads, not on AJAX: a rejected poll reloads the page, and that request still needs the cookie to show the right message.
- **Never send `tokenHash` to a browser.** Every player list leaving the server goes through `RoomPlayers::listForBrowser()` / `forBrowser()`. That removes `tokenHash`, adds `isHost`, and builds `profilePicPath` with `asset()` for the current request. The path isn't stored, because the host's `127.0.0.1` URL wouldn't load on a phone that opened the LAN IP.
- **The session holds no game data anymore**, only CSRF and flash messages. The main menu drops the old `gameSessions` / `current_game` / `emojiDeck` keys.
- Rooms from phase 1 (`schema` 1, `ownerTokenHash`) can't be opened anymore; their cookie is forgotten and the lazy cleanup deletes them.
- **Lazy cleanup, no cron:** `CleanupAbandonedRooms` (terminable middleware on the `web` group, non-AJAX GET only) calls `RoomStore::cleanupIfDue()` after the response is sent. It runs at most once every `game.room_cleanup_every_minutes` (10) and deletes rooms whose `state.json` hasn't changed for `game.room_idle_hours` (24).
- `storage/app/private/` is git-ignored. Room files contain every answer (`loadedWordsList`, `currentWord`), so they must never be web-reachable. The web root must be `public/`.

Room keys (the same as the old session game, so the game logic didn't change):

- Room:
  - `schema` (2), `code`, `roomName` (display only, any characters, max 40, always escaped), `maxPlayers`, `version`, `updatedAt`, `hostPlayerId`
  - `sessionCreatedAt`, `startTime`, `endTime`
  - `playersList`: `[id => {id, name, profilePicID, score, order, tokenHash, joinedAt, leftAt?, kicked?, items, spent, effects}]`, in join order (`RoomPlayers` builds entries). `order` is `null` until Start. `items` / `spent` / `effects` are added at Start (Toko, see below).
  - `kickedTokenHashes`: token hashes of kicked players, only for `RoomAccess`'s message. Never sent to a browser (`screenState()` strips it).
  - `loadedWordsList`: shuffled word entries for the game, `{id, packId, word, hints, hintPenalties}`. `desc` and `image` are deliberately left out to keep the room file small; the game over summary looks them up in the pack files.
  - `roundsAmount`, `currentRound`
  - `turnTimeLimit`: seconds per turn set in the lobby (0 = no limit)
  - `shuffleEachRound`: the lobby's "Acak Urutan Tiap Ronde" checkbox (missing in older games = off)
  - `shopEnabled`, `maxItems`, `shopBuyOwnTurn`: Toko settings from Start (missing = shop off / buying only outside your own turn, so older games are unchanged)
  - `turnDirection`: `-1` while the Reverse item has reversed the turn order; missing or `1` = normal
  - `lobbySettings`: `{packs, rounds, turnTimeLimit, shuffleEachRound, shopEnabled, maxItems, shopBuyOwnTurn}` (missing `shopEnabled` / `shopBuyOwnTurn` = on, the lobby defaults; `turnTimeLimit` is clamped to 300), what the host picked in the lobby (see the lobby in the code map). Only for display and for a new host to continue from; Start uses its own form values and overwrites this with them.
  - `roundsData`: `[roundNumber => round]`
  - `eventSeq`, `events`: the last 30 events (`addEvent()`), `{id, type, at, …}`, where `type` is `letter|sentence|hint|left|kicked|skipped|host_changed|item_used|game_start|round_end|timeout|steal|kw_spin|game_ended`. `letter` / `sentence` / `round_end` carry `modifiers` (item effects on that guess). Any event (and break) can carry `blocked` (turns skipped by a block just before it). A screen sends `?event=<last id>` and gets only the newer ones, so each notice shows once per screen.
  - `break`: the latest server-timed break, `{eventId, type, until, durationMs, …}` (see the code map)
- Each round:
  - `roundNumber`, `packId`, `wordId`, `currentWord` (a plain string). Word ids are only unique *within* a pack, so `packId` is needed to find the entry again.
  - `turnLog`: `[{turn, playerId, type: letter|sentence|hint|timeout|left|kicked|skipped|blocked|item|steal, value, correct, points}]`, one entry per action, added through `appendTurnLog()`. It's used for the game over summary. Rounds from before this field existed don't have it.
  - `hints` (texts only), `hintPenalties` (each hint's own price from the pack, `null` = `hint_penalty`; missing in rooms started before it existed), `hintsRevealed`, `hintLog`: `[{turn, playerId, penalty}]`
  - `availableLetters`, `guessedLetters`
  - `revealedPositions` (indexes in `currentWord`, spaces counted, opened by the Reveal item) and `revealedLetters` (letters whose every copy was opened by Reveal; they're also in `guessedLetters`, so the keyboard greys them and the round-end check works). Missing = `[]`.
  - `currentPlayerTurn` (a player's `order`), `turnCount` (the current turn number within the round, starting at 1)
  - `turnStartedAt` (epoch milliseconds; reset whenever the turn passes; in the future while a break runs, because the clock starts when the break ends), `timeoutLog`: `[{turn, playerId, penalty}]`. `null` only appears in rooms started before phase 3; `startTurnClockIfPaused()` starts their clock.
  - `isAnswered`, `roundWinner`

JSON turns numeric array keys into object keys and back: `roundsData` keys come back as ints, and `availableLetters` keeps its gaps after `unset()`. This was already the case with the old JSON session, so the code doesn't depend on sequential keys.

## Accounts: users are JSON files too (`app/Services/UserStore.php`)

Accounts are optional; guests can still create and join rooms. They exist for player data and for player-made packs (see Player-made packs below). There is **no password reset** (the user's choice: "just a game").

```
storage/app/private/users/<id>.json          ← one account (pretty-printed; safe to edit by hand, e.g. "role": "admin")
storage/app/private/users/locks/<id>.lock    ← only for flock()
storage/app/private/users/usernames/<key>    ← contains the account id; key = lowercase username
```

- **Three different names:**
  - `id`: random `u_` + 10 characters, never changes, never shown. It's the file name and what other data points to (`userId` on room players, later the owner/author of packs).
  - `username`: chosen by the user, for logging in. `[A-Za-z0-9_]`, 3–20 characters, case-insensitive (stored as typed, looked up by the lowercase key). `UserStore::RESERVED_USERNAMES` can't be registered.
  - `displayName`: shown in games. It uses the same rules as player names, so it can fill "Nama Kamu" directly.
- **Uniqueness without a database:** `create()` writes the account file, then claims `usernames/<key>` with `fopen(…, 'x')`, which fails if the file already exists. If the claim loses, the account file is deleted again. So two simultaneous registrations of the same name can't both succeed (tested with 8 parallel processes).
- Use `UserStore::find()`, `findByUsername()`, `create()` and `mutate()`, never the files directly (the same locking and tmp+rename writes as `RoomStore`). `mutate()` never changes `id` or `username`; renaming would need a new claim.
- **Admin:** `"role": "admin"` in the account file, set by hand (there's no UI for roles). Admins get the Admin Panel (see below).
- **Settings** (`/settings`, `AccountController`, "Pengaturan" in the account dropdown): change the display name (same rules as register) and the password (needs the current one). Username can't change. `UserStore::setPassword()` stores the new hash, clears `rememberToken` and sets `passwordChangedAt`, so:
  - **`LogoutOnPasswordChange`** (web group, placed before `auth` with `prependToPriorityList`) keeps an HMAC of the password hash in the session; when the account's hash changes, that session is logged out *silently* and the request continues as a guest. It doesn't throw like Laravel's `AuthenticateSession`, so a player in a room isn't thrown off the game page; `auth` pages then ask to log in;
  - the device that changed its own password stays logged in (`Auth::login()` again, with "ingat saya" if it had the cookie, and `LogoutOnPasswordChange::remember()`); every other session and remember cookie stops working.
  - Password limits are `UserStore::PASSWORD_MIN` / `PASSWORD_MAX` (8 / 72), shared by register, settings and the admin reset.
- **Laravel auth:** `config/auth.php` uses the `json-users` driver, registered in `AppServiceProvider`. It's `app/Auth/JsonUserProvider.php`, which returns `app/Auth/JsonUser.php` (not Eloquent; `App\Models\User` is the unused skeleton model). `Auth::user()`, `Auth::attempt()` and "remember me" work as usual; the remember token is stored in the account file.
- **`AuthController`:**
  - `register` logs in right away, with remember on;
  - `login` is limited to 5 failed attempts per minute per username + IP (`RateLimiter`), with a generic "Username atau password salah.";
  - `logout` invalidates the session (the `tk_room` cookie is separate, so the player stays in their room). It goes back to the page it came from (same-site `Referer` only), so logging out in the lobby or mid-game doesn't leave that page; only from the main menu does it show the "sudah keluar" popup;
  - `username_suggestions` (`UserStore::suggestUsernames()`: `budi_r`, `budi_rahmadi`, `budirahmadi`, `b_rahmadi`, `rahmadi_b`, then patterns with random digits; only free names; `?acak=1` shuffles) and `username_check`.

  The forms are the "Masuk" and "Daftar" modals in the main menu (`_form` = `login` / `register` reopens the right modal after an error; passwords are never flashed back).
- **Header (layout, top right):**
  - Guests see a "Masuk" button only on the main menu, because the login and register modals live there. Logging in mid-game wouldn't link the room player anyway, since `userId` is set on create/join.
  - Logged-in users see a default profile picture plus their display name on every page. It opens a dropdown with the name, `@username`, the Admin badge, "Admin Panel" (admins only), "Pengaturan" and "Keluar"; future account features go there.
  - Below `md` (phones), only the icon shows.
- **Pages that need an account** use the `auth` middleware. Guests are sent to `/?login=pack` (or `?login=1`) by `redirectGuestsTo()` in `bootstrap/app.php`, which opens the login modal with a reason; `login` and `register` then use `redirect()->intended()`, so the player lands on the page they wanted. Logout returns to the previous page only when it's a room page (`/game/…`).
- **Rate limits:** the account routes use the named limiters `auth-forms` (20/min) and `username-tools` (60/min) from `AppServiceProvider`; the pack routes use `pack-uploads` (120/min), `pack-previews` (120/min) and `pack-saves` (30/min), keyed by account. Plain `throttle:N,1` shares **one counter per IP across every route that uses it** (`join-room` and `room-preview` too), so new throttled routes should use a named limiter with their own key.
- **Rooms:** a logged-in player's entry gets `userId` (`RoomPlayers::make(..., Auth::id())`, `null` for guests). `forBrowser()` strips it, like `tokenHash`. Nothing reads it yet; it's there for future stats.
- `storage/app/private/` is git-ignored, so accounts (with password hashes) never reach git.

## Code map

- `routes/web.php`:
  - menu routes: `/`, `start-new-game`, `join-room`, `room-preview/{code}`, and `continue` (back to the cookie's room). `join-room` and `room-preview` are throttled to 30 per minute;
  - account routes: `register`, `login`, `logout`, `username-suggestions`, `username-check`, and `settings/…` (`account.*`, behind `auth`; the POSTs use the `auth-forms` limiter) (see Accounts above);
  - `admin/…` (`admin.*`, behind `auth` + `admin` = `EnsureAdmin`): see Admin Panel below;
  - `manage-pack/…` (route names `manage-pack.*`, behind `auth`): see Player-made packs below;
  - the `game/{roomCode}/…` group (route names `game.*`, `roomCode` constrained to `RoomStore::CODE_PATTERN`) behind the `roomAccess` middleware.
  - `app/Http/Middleware/RoomAccess.php`: the room must exist and the `tk_room` cookie's token must match one of its players. Otherwise it redirects to the main menu with a message (403/404 JSON for AJAX) and, on page loads only, forgets a cookie that points at this room. On success it touches the player's presence file and puts `room` and `playerId` on `$request->attributes` and shares `$currentRoom` (`code`, `name`, `playerId`, `isHost`) with every view. Views build room URLs as `route('game.…', ['roomCode' => $currentRoom['code']])`.
  - `app/Http/Middleware/CleanupAbandonedRooms.php`: see the lazy cleanup above. Both are registered in `bootstrap/app.php`.
- `app/Http/Controllers/MainController.php`: main menu (with the remembered room, if it still exists and this browser is still a player there), create room, join room, room preview, continue.
- `app/Services/RoomPlayers.php`:
  - the create/join validation rules shared by both forms;
  - `make()` builds a player entry; `findByToken()`;
  - `nameTaken()`, `avatarTaken()`, `takenAvatars()`;
  - `nextHost($room, $exceptId, $onlineIds)` (online players first);
  - `offlineAfterSeconds()`, `onlineIds()` (see Presence above);
  - `listForBrowser()` / `forBrowser()`.
- `app/Http/Controllers/GameController.php`: lobby, lobby state, kick, start, rounds, guesses, hints, end game (`end_game()`, host only), game over, room details (`room_details()`, only display fields plus online status), delete (`delete_room()`, host only) and leave (`leave_room()`).
  - `playerId($request)` is this browser's player. `isHost($request, $room)` takes the room as an argument, because inside `mutate()` you must check the fresh copy (the host may have just changed).
  - `lobby_state()` is what the lobby polls, every `game.poll_interval_ms`; it slows down 5× while the tab is hidden. With `?since=<version>` it answers just `{unchanged: true, online}` when nothing changed. It first hands the host over if the host is offline. The lobby JS:
    - re-renders the player list, and updates the "Offline" badges from `online` on every answer;
    - shows the selected packs (`settings` in the answer: pack display data without words, `availableWords`, rounds, timer, shuffle) to every player;
    - goes to the game screen when `started`;
    - reloads when `youAreHost` changes, to show or hide the host controls;
    - reloads on 403/404, so the middleware sends the browser to the main menu with the message.
  - **Lobby pack picker:**
    - The lobby shows the selected packs to everyone (icon, name, word count, author, description). Non-hosts also see the rounds, timer and shuffle as badges.
    - The host's "Pilih Pack" button opens a full-screen modal (`#packBrowserModal`, pushed to the layout's `modals` stack) with every pack as a card, including "Terverifikasi" / "Belum Diverifikasi". The page gets `allPacks` (`WordsList::summaries()`, host only), and search and the "Terverifikasi saja" switch filter it in the browser (case- and accent-insensitive). There's no server search.
    - Every change by the host (picking a pack, rounds, timer, shuffle) is saved with `update_lobby_settings()` (`POST lobby-settings`, host only, before Start, debounced in JS) into `lobbySettings`, which bumps `version`, so the other lobbies update on their next poll. Unknown pack ids are dropped. It uses `Validator::make()` and returns 422 JSON itself, because `bootstrap/app.php` renders validation errors as JSON only under `api/*`.
    - Start still posts the host's form (the selected packs go in as hidden `wordsList[]` inputs just before submit) and validates it as before. The page fills the form from `lobbySettings`, or from the old input after a failed Start.
    - **"Pengaturan Lainnya" is a modal** (`#moreSettingsModal`, `modal-xl modal-dialog-centered modal-dialog-scrollable`, pushed to `modals` for every player), laid out like a game's Options screen: section bars (Giliran, Toko), one option per full-width row with the label on the left and the control on the right (stacked below `sm`). Sub-options (`.option-row-sub`, `data-parent-option="toko"`) are indented and dimmed (`.option-row-disabled`) while their parent is off. Timer: a range slider (0–300) plus a number box, kept in sync, typed values clamped on `change`. The inputs sit outside `<form id="startGameForm">` and join it with `form="startGameForm"`; the submit handler re-enables disabled Toko sub-options so a failed Start refills them. Non-hosts get the same modal read-only (inputs `disabled`, no `name`), filled by `fillSettingsModal()` on every poll. Both see the settings as badges (`renderSettingsSummary()`) next to the button.
    - **Never send words to the lobby.** `summaries()` and `uniqueWordCount()` exist so the lobby gets pack info and counts without any answers. The old `get-words-list` route, which sent every pack with all its words to any player, was removed.
  - Read-only endpoints use `roomSnapshot($request)` (the copy `RoomAccess` read). Every endpoint that changes anything wraps its whole body in `RoomStore::mutate()`. Private helpers (`appendTurnLog`, `applyTurnTimeoutIfExpired`, `startTurnClockIfPaused`, `make_new_rounds`) take `array &$room` and change it directly; `shuffle_player_order()` takes and returns a players list.
  - `gameAlreadyStarted($room)` guards the endpoints: players can't be changed after Start, and the game screen and guesses are refused before it.
  - `new_round_data()` builds a round; `make_new_rounds()` advances rounds and sets `endTime` once. With `shuffleEachRound` on, it reshuffles every player's `order` (via `shuffle_player_order($avoidFirstId)`) and starts the new round at order 0. It returns `true` when it just did that, which `finishRound()` puts in the `round_end` break as `orderShuffled`. Only the latest round's `currentPlayerTurn` is ever read, and every log stores `playerId`, so old rounds don't break when `order` changes.
  - **Game screen polling:** the game screen polls `game_screen_data()` every `game.poll_interval_ms` (5× slower while the tab is hidden), with `?since=<version>&event=<last event id>`.
    - When the version matches and `needsUpdate()` is false (no timeout due, host online, current player online), it answers just `{version, unchanged: true, online}`, without a write lock.
    - Otherwise it runs `mutate()` (applies a due timeout, hands the host over, skips offline players, then `make_new_rounds()`) and returns `screenState()`.
    - So **any player's poll applies a timeout or a skip**; there's no timeout endpoint.
  - `screenState()` is everything a screen gets:
    - `you`, `is_my_turn`, `current_player_id/name`, `next_player_id` (`upcomingPlayerId()`: the next online player after the current one), `online`, `you_are_host`, `game_over`, `break`, the newer `events`, `last_event_id`, and the game data;
    - it strips `loadedWordsList`, `events`, `eventSeq`, `break`, `kickedTokenHashes`, unrevealed `hints` and every player's `tokenHash` (via `RoomPlayers::listForBrowser()`);
    - an unanswered round's `currentWord` is replaced by `maskedWord()` (`_` for every hidden character), and its `wordId`/`packId` are removed, so the answer never reaches a browser before the round ends.
  - **Only the current player can act.** Both guess handlers and `show_hint()` call `actionRefusal()` first. It refuses when the game hasn't started or is finished, the round is already answered, a break is running (409), or it's not your turn (403, "Sekarang giliran X, bukan giliranmu."). The JS only enables the controls on your turn, outside a break.
  - **Turns:**
    - `currentTurnPlayer()` matches `order` strictly;
    - `nextTurnOrder($room, $fromOrder)` returns the next `order` of a player without `leftAt`, in the room's `turnDirection` (`-1` = from the start, always forward). It doesn't skip offline players; `skipOfflinePlayers()` does that afterwards, with a log entry and an event;
    - `removeFromGame()` is the shared mid-game leave/kick;
    - `passTurn()` is the single place the turn passes. It sets the next player, bumps `turnCount`, resets `turnStartedAt` and skips blocked players (`consumeBlocksAtTurnStart()`, see Toko).

    **Any new code that passes the turn must use `passTurn()`**, or the next player inherits the old clock and blocks are ignored; code that sets a turn some other way (like a new round) must call `consumeBlocksAtTurnStart()` and then add an event. **Any new action must also call `appendTurnLog()`** (or it won't show in the summary) **and `addEvent()`** (or the other screens won't show a notice).
  - **Scores change only through `addScore()`.** Points from a guess go through `ItemEffects::applyGuessPoints()` first (item effects), and **every new way a turn ends** (like the timeout) must call `ItemEffects::consumeTurnEffects()`, or a waiting effect carries over to the wrong turn. See Toko below.
  - **Server-timed breaks:**
    - `startBreak()` adds an event, stores `break` with `until`, and sets the current round's `turnStartedAt = until`. So the next clock starts when the break ends, no matter when each screen closes its popup. `activeBreak()` returns the break with `remainingMs` while it runs.
    - Every screen shows the same popup for the remaining time, once per `eventId`, then refreshes. The popup has no button, no outside click or Esc, and no hide animation: SweetAlert's hide animation kept it on screen for seconds after the break ended.
    - The breaks: `game_start` (3 s, "Bersiap!"); `round_end` (4 s: the answer, who got it, the points, the next player, and "Urutan pemain diacak!" when `orderShuffled`; after the last round the screen goes to game over); `timeout` (2.5 s); `steal` (6.5 s, the Steal wheel, see Toko); `kw_spin` (5.5 s, the "Double Point" KW wheel after a correct letter, see Toko; a round-ending KW guess makes `round_end` 5.5 s longer instead); and `game_ended` (3 s, host ended the game early, then game over). The lengths are the `*_BREAK_MS` constants in `GameController`.
    - Other actions (`letter`, `sentence`, `hint`, `left`, `kicked`, `skipped`, `host_changed`) are only events, shown as a toast on the other players' screens (`host_changed` also on the new host's own screen).
  - **Turn glow** (game screen JS `updateTurnGlow()`, CSS `.turn-glow-now` / `.turn-glow-next` on `.main-content-area`): a soft inset `box-shadow`, green (`--bs-success-rgb`) while it's your turn, yellow (`--bs-warning-rgb`) when you're `next_player_id` outside a break, or when your turn starts after the current break. The turn banner uses the same colours. An inset shadow on the scroll container stays on its edges while the content scrolls.
  - `applyTurnTimeoutIfExpired()` is the only place a timeout happens. It runs at the start of `game_screen_data()`, both guess handlers and `show_hint()`. It applies at most one timeout per call and does nothing before the time is up, so calling it repeatedly is safe. When an action's own request applies a due timeout, that action answers `{state: 'timeout'}` instead.
  - `finishRound()` ends a round (a correct sentence or the last letter): it marks the round answered, calls `make_new_rounds()` and starts the `round_end` break.
  - `game_over_screen()` builds the summary with `buildGameSummary()`. It loads `WordsList::all()` once and calls `WordsList::wordInfo()` for each round's `desc`/`image`. If there's no `packId` (older games), it falls back to matching the word text.
- `app/Services/WordsList.php`: loads and normalises word packs (see below).
- `app/Services/Emoji.php`: OpenMoji avatars from `public/profile-pics-openmoji/`. The create and join forms both use `game-views/partials/avatar-picker.blade.php`, an inline grid (no modal on top of the form's modal). Its JS lives in `main-menu.blade.php`: pick, "Acak" (random among the enabled options), and `setTakenAvatars()`. The default avatar is a random one from the server.
- `app/Services/MainService.php`: helpers.
  - `returnAllLettersAsArray()` returns the guessable characters, A–Z and 0–9. Each round copies it into `availableLetters`.
  - `hintPenalty()`, `hintUnlocksAfterTurn()` and `turnTimeoutPenalty()` read config with no fallback; the defaults live only in `config/game.php`.
- `config/game.php`: `hint_penalty` (`GAME_HINT_PENALTY`, default 5), `hint_unlocks_after_turn` (`GAME_HINT_UNLOCKS_AFTER_TURN`, default 5), `turn_timeout_penalty` (`GAME_TURN_TIMEOUT_PENALTY`, default 35), `room_idle_hours` (`GAME_ROOM_IDLE_HOURS`, default 24), `room_cleanup_every_minutes` (`GAME_ROOM_CLEANUP_EVERY_MINUTES`, default 10) `poll_interval_ms` (`GAME_POLL_INTERVAL_MS`, default 1000, at least 250) and `player_offline_after_seconds` (`GAME_PLAYER_OFFLINE_AFTER_SECONDS`, default 30; see Presence) and `hide_unverified_packs` (`GAME_HIDE_UNVERIFIED_PACKS`, default false; see Player-made packs).
- Views in `resources/views/`: `layouts/main-layout.blade.php`, with the header (logo, page title, room name, account), the footer ("Game Rules" on the left, "Credits" on the right, and the `footer-area` section in between, unused so far), the rules and credits modals, and `@inject('mainService', …)`. Plus `game-views/{main-menu,lobby,game-screen,game-over-screen}.blade.php`. The front end is Bootstrap 5.3, jQuery 4 and SweetAlert2. Tailwind/Vite are installed but not used.

## Game rules (keep the rules modal in sync)

- **Letter guess** (a letter A–Z or a digit 0–9; the game screen keyboard has a number row above QWERTY):
  - correct: +25 + round(100 / copies of the character still hidden), so copies opened by Reveal don't count;
  - wrong: −25;
  - the turn always passes to the next player.
- **Sentence guess:**
  - correct: +100 + 20 × letters still hidden, and the round ends;
  - wrong: −20 × letters still hidden, and the turn passes.
- "Hidden" always means `hiddenPositions($round)`: not a space, not in `guessedLetters`, not in `revealedPositions`. `maskedWord()` and both scoring rules use it, so any new reveal-like feature only needs to update those round keys.
- **Revealing the last letter** also ends the round. Whoever does it wins the round.
- **Hints:**
  - revealed in order from a word's `hints`, and they cost the current player `hint_penalty` points, unless the pack gives that hint its own price (`hintPenaltyFor()`; 0 = free). The hint button shows the next hint's price ("gratis" when 0);
  - the player keeps their turn;
  - locked while `turnCount <= hint_unlocks_after_turn`;
  - at most **one hint per turn**, checked with `hintLog`.

  Each rule is enforced in `show_hint()` on the server. The button state in JS only reflects it.
- **Turn time limit** (optional, set under "Pengaturan Lainnya" in the lobby, 0–300 s = `GameController::TURN_TIME_LIMIT_MAX`, 0 = off):
  - the clock keeps running during the hint and sentence prompts, but not during the breaks (game start, between rounds, after a timeout);
  - when it runs out, the current player loses `turn_timeout_penalty` points and the turn passes, which counts as a turn for the hint lock. Every screen closes any open popup or modal and shows the 2.5 s timeout break ("Waktumu habis! -N poin!" for that player); the next player's clock starts when it ends;
  - a guess or hint that arrives after the time is up is refused;
  - the bar in JS counts down from the server's `remaining_ms` (so the PC's clock doesn't matter), but the server decides when time is up.
- **Turn order:** shuffled once at Start. Without "Acak Urutan Tiap Ronde", it stays fixed and each new round starts with the player after whoever ended the last round. With it, the order is reshuffled every new round (`shuffle_player_order($players, [$winner, $previousFirst])`): the round's winner never goes first (same as without shuffle), and the previous round's first player doesn't either when another player can (with 2 players the winner rule wins). The first seat is always a player who hasn't left. The 4 s round-end break then also says "Urutan pemain diacak!" (never after the last round), and the turn direction resets to normal. Players who left mid-game are skipped. Shop items can reverse the direction, reshuffle the order or block turns (see Toko).
- **Leaving, kicked and offline players:** players who left or were kicked never get a turn again. Offline players (no poll for `offlineAfterSeconds()`) are skipped with no penalty until they're back. With a turn time limit shorter than that, a player who goes offline mid-turn gets the timeout penalty first.
- **Host:** if the host goes offline, another online player becomes host. The host can kick players and end the game early from "Detail Room"; ending early goes to the game over screen with the current scores, and the unfinished round shows as "Tidak terjawab".
- **Turn glow:** the white area glows green on your turn and yellow when you're next.
- **Toko:** see the Toko section; the rules modal has a short version (without the KW wheel's odds).
- **Leaderboard ties** are sorted by name (A–Z, case-insensitive), not by `order`, since `order` can change every round.
- **Rounds:** at least 2 players, 1–16 rounds, capped at the number of words available.

## Player-made packs (`/manage-pack`)

Logged-in players make their own packs from "Unggah Pack Kata!" in the main menu: `ManagePackController` with `manage-pack/index.blade.php` ("Pack Kataku": their packs, Edit, Hapus, "Buat Baru!") and `manage-pack/form.blade.php` (create and edit). Admins have no extra rights here; they review packs in the Admin Panel.

- **Storage:** a normal pack file in `storage/app/words-list/<pack id>.json`, so it's immediately pickable in the lobby (see `hide_unverified_packs` below). Its images are in `public/images/pack-icons/<pack id>/` and `public/images/words-images/<pack id>/`, with random file names (so a replaced image isn't served from the browser cache). All are git-ignored like the other packs.
- **Pack id:** `UserPacks::newId()` = slug of the name + 6 random characters (`UserPacks::ID_PATTERN`), fixed at creation. **Word ids are kept across edits** (the form sends each row's id; unknown or duplicate ids get a new UUID), because rooms and the game over summary store `packId` + `wordId`.
- **Ownership:** every route re-reads the pack and checks `authorId === Auth::id()` (`UserPacks::findOwned()`); hand-written packs have no `authorId`, so nobody can edit them here. Create, update and delete run under a per-account lock (`UserPacks::withUserLock()`, `storage/app/private/pack-locks/`), so the 16-pack limit can't be beaten with parallel requests.
- **The form posts JSON, not a normal form**, and images are uploaded one at a time as soon as they're picked. A normal multipart form would break on bigger packs because of PHP's `max_file_uploads` (20), `post_max_size` (8 MB) and `max_input_vars` (1000) on the user's PHP, and would lose every picked file on a validation error.
  - `upload-image`: `PackImages::stage()` checks the file (real image via `getimagesize`, JPG/PNG/WEBP/GIF, max 16 MP, size limit = min(10 MB, php.ini limits)), fixes EXIF rotation, shrinks it to 512 px max, flattens transparency on white, re-encodes as JPG (metadata stripped) and keeps it in `storage/app/private/pack-uploads/<account id>/<token>.jpg`. The browser gets the token and a data-URL preview. The browser also shrinks images to 1024 px before uploading, so big phone photos fit the PHP upload limit.
  - Saving sends `{"action": "keep" | "upload" | "none", "token"}` per image. `PackImages::publish()` moves used uploads into `public/`; after the pack JSON is written, `PackImages::deleteUnused()` deletes the pack's images that are no longer referenced.
  - **Uploads that are never saved:** a replaced or removed image is discarded right away (`discard-image`, best effort); the JS ignores the result of an older upload when the image was changed again meanwhile. Leftovers are deleted after 24 h by `PackImages::cleanupIfDue()` (from the `CleanupAbandonedRooms` middleware, at most every 30 min), and each account keeps at most 300 uploads (oldest deleted first). An expired token makes the save fail with "pilih ulang gambarnya" on that row.
  - If the session expired while the form was open, the JS gets a fresh CSRF token from `manage-pack/csrf-token` ("remember me" logs the player back in) and retries once. It warns before leaving the page with unsaved changes.
- **Validation** (`PackSubmission::validate()`, errors keyed by form position like `words.3.word` or `words.0.hints.1.penalty`, shown on that row):
  - name (max 64) and description (max 320) required; tags max 8, each max 18, letters/digits/space/-/_;
  - 5–200 words; word `[A-Z0-9 ]`, max 48 characters, each part max 16, unique in the pack;
  - word description max 2048, and `descriptionProblem()` rejects tags other than `b strong i em u s del br a`, attributes on them, links that aren't exactly `<a href='http(s)://…'>`, more than 24 links, `javascript:`/`data:` anywhere, `@` before the host (`https://google.com@evil.com`), IP hosts, `localhost`/`.local`, and punycode (`xn--`) hosts. Display is safe anyway (`formatDescription()` escapes everything else); this catches the obvious cases for the admin;
  - max 5 hints, each max 200 characters, not containing the whole answer as words, price an integer 0–1000 or empty (= `hint_penalty`).
- **Description preview:** each word's description has an Edit / Pratinjau toggle. Pratinjau posts the text to `preview-description`, which returns `PackSubmission::previewDescription()`: the HTML from `WordsList::formatDescription()` (exactly what the game over summary shows) and the same problem message a save would give. Clicking the preview (but not a link in it) goes back to editing; a description error from a save also switches that row back to Edit.
- **Hidden packs (rejected by an admin):** "Pack Kataku" shows them with a red border, "Disembunyikan" and the admin's reason, and the form shows the reason at the top. The maker may edit and save; `build()` keeps `hidden`, `hiddenReason` and `hiddenAt`, so the pack stays hidden until an admin shows it again.
- `PackSubmission::build()` rebuilds the JSON from the validated data: `author` (display name at save time), `authorId`, `verified: false`, `iconColor`/`iconBackground` (random from `WordsList::ICON_BACKGROUNDS` at creation, never changed after), `createdAt`/`updatedAt`. Hints without their own price are stored as plain strings.
- **`hide_unverified_packs`** (config, default false): when on, `WordsList::isHiddenFrom()` also hides unverified packs from every host except their maker (`Auth::id()` of the host's browser). Applied to the lobby's pack list, `update_lobby_settings()` and `start_game()`. It also hides hand-written packs without `"verified": true`.

## Admin Panel (`/admin`)

Only for `"role": "admin"` accounts (`EnsureAdmin` sends others to the main menu with a message). `/admin` goes to `/admin/packs`. Layout: `admin/layout.blade.php` extends the main layout through its `full-content` section (the main layout's content area without the centred inner wrapper; the page manages its own scrolling) and adds a YouTube-style side menu: full width with labels from `lg`, collapsible to an icon rail with ☰ (remembered in `localStorage` `adminNavMini`), always the icon rail on `md`, and an offcanvas opened by ☰ on phones. Menu items: Packs, Users, Main Menu.

- **Packs** (`AdminPackController`, `AdminPacks` service): every `*.json` in `words-list/`, including hand-written packs and broken files (`broken` = why the game skips it). Filters (Semua / Belum Diverifikasi / Terverifikasi / Disembunyikan / Rusak) and search run in the browser and are kept in the URL (`?status=`, `?q=`). The detail page (`/admin/packs/{packId}`, `packId` matches `UserPacks::FILE_ID_PATTERN`) shows everything unspoilered: icon, name, description, tags, maker, every word with its image, hints with prices, the description as the game shows it plus a plain list of its link URLs, and how many entries the game skips.
  - Actions (POST, redirect back with a flash): `verify` (also un-hides), `unverify`, `hide` (reason required; also sets `verified: false`; "Ubah Alasan" re-saves the reason), `unhide`, `delete` (the JSON file, `images/words-images/<id>/`, `images/pack-icons/<id>/` and `images/pack-icons/<id>.*`; no message to the maker). Broken files can only be deleted.
  - `AdminPacks::update()` re-reads the file with `json_decode` **without** assoc (objects stay objects, so old-format lists and `{}` keep their shape), changes only the status fields and writes it with `UserPacks::writeJson()` (4-space pretty print). It runs under `UserPacks::withLock(UserPacks::lockKeyFor($rawPack))`: the maker's account lock for player packs (the same lock as their own saves), `MANUAL_LOCK` for hand-written ones.
  - "Sudah diubah pembuat" shows when a hidden pack's `updatedAt` is after `hiddenAt`.
- **Users** (`AdminUserController`): every account (`UserStore::all()`), with created / last login dates and pack count (links to the pack list filtered by `@username`). "Ganti Password" sets a new password for a non-admin account through `UserStore::setPassword()`, which logs out all its devices. Admins can't reset other admins; their own password is changed in Pengaturan.

## Toko (shop during games)

All 3 phases are built: the shop foundation, four point items, four turn-order items (Reverse, Block, Targeted Block, Shuffle), and the special items Reveal and Steal. The decisions are in Claude's memory (`deferred-features` → Shop).

- **Settings:** the host's "Pengaturan Lainnya" in the lobby has "Toko" (default on) with the sub-options "Maks item" (`config/shop.php` `max_items_options`, default 3) and "Belanja saat giliran sendiri" (form field `beliSaatGiliran`, default on). Start stores them as `shopEnabled` / `maxItems` / `shopBuyOwnTurn` and calls `ItemEffects::initPlayers()` (`items: {}`, `spent: 0`, `effects: {buff: null, half: null, block: null}` on every player). Both checkboxes have a hidden `0` input before them, because an unchecked box sends nothing.
- **Catalog:** `config/shop.php` holds every item's name, group, icon, price, `use` (`any` / `own_turn`) and `target` (`self` / `other`), plus the group order. `ShopItems` reads it; only keys in `ItemEffects::SUPPORTED` are used, because the effects are code. Prices: a number, or `['percent' => n, 'min' => m]` of the buyer's score (`ShopItems::price()`, rounded up), for phases 2–3. Icons live in `public/images/item-icons/` (for now copies of OpenMoji avatars; the user will replace them).
- **Currency is score.** `shop_buy()` (`POST shop/buy`): on your own turn only when `shopBuyOwnTurn` is on (`shopBuyRefusal()`; missing = off for games started before it existed; buying during a break is always allowed), with room in your bag (`maxItems`), and with enough score. The browser sends `expectedPrice`; if the server price is higher, it's refused with the new price (409), otherwise the server price is charged. Buying is silent (no event); `spent` adds up for the "Total Belanja Toko" on the game over screen.
- **`shop_use()`** (`POST shop/use`): any time for `use: any` items, including your own turn. `ItemEffects::apply()` sets the effect or returns an error; on an error the item is **not** used up. Every use is logged (`turnLog` type `item`, with `targetId`) and announced (`item_used` event, a toast on every other screen).
- **Effects** (`effects` on the player they affect), used up when that player's turn **resolves**: a letter or sentence guess (`applyGuessPoints()`) or a timeout (`consumeTurnEffects()`). A skipped turn (offline) doesn't resolve, so the effect waits. Used on your own turn, an effect applies to that turn.
  - `buff` slot, one at a time: `safety_net` (a wrong guess costs 0), `double_point` (correct ×2, wrong unchanged), `double_point_kw` (correct: `ShopItems::spinKwWheel()` picks a slice of `config/shop.php` `kw_wheel`, `{label, factor, weight}`, default ×2 / ×1 / ×2 / ×1 / ×½ = 40/40/20 %; result `double` / `failed` / `halved`, and the modifier also carries `slice`, `sliceLabel`, `factor`. Wrong: always ×2 penalty, no wheel. The card description stays deliberately vague).
  - **The KW wheel is watched by everyone:** `GameController::kwSpin($modifiers)` finds a spun KW modifier. A letter guess that doesn't end the round then starts a `kw_spin` break (`KW_BREAK_MS` 5500) after `passTurn()`, instead of the `letter` event, and answers `state: 'kw_spin'`. A round-ending guess makes `finishRound()` lengthen `round_end` by `KW_BREAK_MS` and add `kwSpin {slice, sliceLabel}`; the popup spins first, then shows the points and the next player. The JS (`kwSpinContent()`, `round_end` in `breakContent()`) uses the shared `spinWheel()` with big upright labels (×2 green, ×1 grey, ×½ red).
  - `half` (`half_point`, target another player who hasn't left): their next correct guess ×0.5; penalties unchanged. One at a time per target.
  - Factors multiply (Double + Half = ×1), `(int) round()`. Hint costs and the timeout penalty are never modified.
  - `turnLog` letter/sentence entries with effects get `basePoints` and `modifiers` (`[{item, result: double|halved|saved|failed|double_penalty|none}]`); timeout entries get `consumed`.
  - `block` (the blocker's id; `ItemEffects::placeBlock()` / `takeBlock()`): one pending block per player ("X sudah akan diblok.", item kept). It is **not** cleared when a turn resolves (`clearEffects()` keeps it); only `clearPlayer()` drops it.
- **Turn-order items** (phase 2, `ShopItems::TURN_ITEMS`, `use: own_turn`): at most one per turn, checked by `turnItemUsedThisTurn()` (a `turnLog` `item` entry with a turn item for this player at the current `turnCount`). `GameController::applyTurnItem()` handles them, because they change room-level turn state:
  - `reverse`: flips room `turnDirection` (`1` / `-1`; missing = 1, see `turnDirection()`). Refused with ≤ 2 active players (`activePlayerCount()`).
  - `block`: blocks `upcomingPlayerId()` (the player the screens show as next: online, in the current direction, not already blocked), and stores that as `targetId`. With 2 players you play twice in a row.
  - `shuffle`: re-runs `shuffle_player_order()` (up to 5 tries for a different order), removes `turnDirection`, and moves `currentPlayerTurn` to the user's new `order`, so they keep the turn. Refused with ≤ 2 active players.
  - `targeted_block` (`use: any`, `target: other`, 25% of score, min 75) goes through `ItemEffects::apply()` like the phase 1 items; it can target the current player (their *next* turn).
- **Special items** (phase 3, both `use: own_turn`, handled in `GameController`; `itemsUsedThisTurn()` lists the item keys this player used at the current `turnCount`, sent as `shop.used_this_turn`):
  - `reveal` (price 50; `applyReveal()`): opens `ShopItems::revealAmount()` = ceil(`reveal_settings.percent` % of the answer's letters), max `reveal_settings.max` (20 %, 4), at random hidden *positions*, no points, the turn stays. One per turn. Refused (item kept) when the hidden count is ≤ that amount, so it can never finish a round. Letters with every copy open move to `guessedLetters` + `revealedLetters` and leave `availableLetters`. The `item` turnLog entry gets `revealed`, the `item_used` event `revealedCount`.
  - `steal` (`target: other`, 20 % of score, min 50; `useSteal()`, before the generic path): refused (item kept) on yourself, a player who left, or a target with ≤ 0 points. `ShopItems::spinStealWheel()` picks a slice of `config/shop.php` `steal_wheel` (each `{label, points}` or `{label, percent}` of the target's score rounded up, plus `weight` = chance and size on the wheel; three 0 slices). The amount is capped at the target's score, moved with `addScore()` both ways, then `consumeTurnEffects()` (Steal resolves the turn, so a waiting Double Point is used up with no effect), a `steal` turnLog entry (`value` = slice label, `points` = stolen, `targetId`, `wheelAmount`, `slice`, `consumed`), `passTurn()`, and the `steal` break (`STEAL_BREAK_MS` 6500) with the slice and names. No `item_used` event: the break is the announcement.
  - The browser only gets the wheel's labels and weights (`catalogForBrowser()['stealWheel']`, and `kwWheel` with factors) to draw it; both wheels pick their slice with `ShopItems::pickWeighted()`. `stealContent()` in the game screen uses the shared `spinWheel()` (CSS `.spin-wheel*`) to spin a `conic-gradient` wheel to the server's slice in the remaining break time minus 2.2 s (max 4 s), then shows the result. The popup's backdrop is 95 % dark (SweetAlert `backdrop` option) so the new scores aren't readable before the wheel stops; no `filter` / `backdrop-filter`.
- **Blocks are used up when the turn arrives:** `consumeBlocksAtTurnStart()` runs at the end of `passTurn()` and after `make_new_rounds()` creates a round. While the current player has a block, it takes the block, logs `turnLog` type `blocked` (with `byPlayerId`, 0 points), bumps `turnCount` (a blocked turn counts as a turn, e.g. for the hint lock) and moves on; buffs and Half Point wait. Offline players' blocks are used up too. What it skipped collects in `$pendingBlocked`, and **`addEvent()` attaches it as `blocked: [{playerId, playerName, byPlayerId, byPlayerName}]` to the next event** (`startBreak()` also copies it into the break data), so toasts and the round_end / timeout popups say "Giliran X dilewati (diblok Y)". There is no separate `blocked` event.
- **Direction:** `nextTurnOrder()` and `upcomingPlayerId()` follow `turnDirection` (`$fromOrder = -1` always goes forward). "Acak Urutan Tiap Ronde" also resets it. `screenState()` sends `turn_direction`, and `shop.turn_item_used` / `shop.active_players` for the drawer.
- **Privacy:** `RoomPlayers::forBrowser()` drops `items` and `spent` and adds `itemCount` (the red badge at 1 o'clock on each avatar in the turn indicator). The browser's own bag comes only in `screenState()`'s `shop` (`my_items`, `my_effects`, `my_score`, `can_buy`, `buy_own_turn`, `max_items`, `enabled`).
- **Leaving / kicked:** `removeFromGame()` calls `ItemEffects::clearPlayer()` (bag and effects on them are dropped; effects they put on others stay).
- **UI:** `game-views/partials/shop-drawer.blade.php`, pushed into the layout's `content-overlay` stack (inside `.main-content-wrapper`, so it sits between header and footer). A right-side drawer, max 32rem wide, on phones up to 2.5rem from the left edge, with bookmark tabs "Toko" and "Item" (count badge) on its left edge. It closes by itself when your turn starts; Esc closes it. The game screen JS (section "Toko") builds the cards with `.text()`; Half Point and Targeted Block show a target list inside the card (already-blocked players disabled for Targeted Block). `useRefusal()` disables "Pakai" on turn items with the reason as its label, and Block's button reads "Blok <next player>". A blocked player gets a black `bi-slash-circle-fill` badge at 11 o'clock on their avatar, and `#turnDirectionBadge` ("Urutan giliran terbalik") shows above the turn indicator while the direction is reversed. Below `md`, `.main-content-area.has-shop-drawer` gets right padding so the tabs don't cover the keyboard.
## Word packs: `storage/app/words-list/*.json`

The file name is the pack id.

**Only `example-words-pack` is in git.** `storage/app/words-list/.gitignore` and `public/images/words-images/.gitignore` ignore every other pack and image folder (the image one uses `/*` + `!/example-words-pack/`, because a bare `*` would also ignore the files inside the re-included folder). The user's real packs exist only on their PC, so a fresh clone or worktree has just the example pack: "Alat Tulis Sekolah (Contoh)", 16 school-stationery words, every image CC0 from Wikimedia Commons.

```json
{
  "name": "Pack Name",
  "description": "Plain text shown in the lobby",
  "author": "Who made it",
  "verified": true,
  "tags": ["search", "words"],
  "icon": "images/pack-icons/<pack id>.png",
  "iconColor": "#FFFFFF",
  "iconBackground": "#198754",
  "words": { "<uuid>": { "word": "STARDEW VALLEY", "hints": ["vaguest", "...", { "text": "most obvious", "penalty": 15 }] } }
}
```

- **Pack fields** (all optional except `name` and `words`), normalised by `WordsList::normalizePackMeta()`:
  - `name`: max 64 characters. `description`: plain text, no HTML (newlines kept), max 320 characters. Shown with `.text()` in the lobby. Both caps come from `PackSubmission::NAME_MAX` / `DESCRIPTION_MAX`, so a saved player pack is never cut when it loads.
  - `author` (max 40); `tags` (max 8, each max 20 when loaded, though the form allows only 18; duplicates dropped; only used for search).
  - `authorId` (player-made packs only): the account id of the maker. The lobby shows that account's current display name, falling back to `author` if the account is gone. `authorId` is never sent to a browser (`summaries()` leaves it out).
  - `createdAt` / `updatedAt` (player-made packs only), shown in "Pack Kataku".
  - `verified`: only a real JSON `true` counts (`"true"` as a string doesn't). Saving a player-made pack always sets it to `false`. Admins set it in the Admin Panel.
  - `hidden` (only real `true`), `hiddenReason` (plain text, max `WordsList::HIDDEN_REASON_MAX` = 500), `hiddenAt`: set by the Admin Panel. A hidden pack can't be picked by anyone, the maker included (`isHiddenFrom()`; also dropped from the lobby's selected packs by `lobbySettingsForBrowser()`, and refused at Start). Games already running keep their words.
  - `icon`: an image under `public/images/pack-icons/` (checked by `imageUrl($path, 'pack-icons')`). Without it, the icon is the first letter or digit of the name, like Google's default profile picture: `iconColor` on `iconBackground`, both strictly `#RRGGBB`. A missing background is picked from the pack id (always the same per pack); a missing text colour is black or white, whichever reads better.
  - `public/images/pack-icons/.gitignore` ignores every icon except `example-words-pack.*`, like the word images.
- **Hints** can be plain text (price `hint_penalty`) or `{"text", "penalty"}` with their own price (an integer 0–1000; anything else falls back to `hint_penalty`). `normalizeEntry()` splits them into `hints` (texts) and `hintPenalties` (prices).
- Packs are sorted by name. `WordsList::all()` is cached per request, because it reads and parses every pack file.

- `word` uses only **A–Z, 0–9 and spaces**, because no other character can be guessed. `WordsList::normalizeEntry()` enforces this with `^[A-Z0-9 ]+$`, *after* uppercasing and collapsing spaces, so lowercase input is fine. Any other entry is skipped and logged. Each part must be ≤ 16 characters, because the game screen wraps rows at 16 columns.
- Digits and spelled-out numbers are different answers: `5 CM` doesn't match a guess of `LIMA CM`. Only use digits where they're really part of the name.
- Hints are written in Indonesian, from vaguest to most obvious, and could contain any part of the answer.
- "Could contain any part of the answer" means, if the word is `PANTAI SOMETHING SOMETHING`, and the hint is `Pantai di daerah something`, then it's allowed. Just, keep it lax. Not the whole asnwer in the hint, but not too strict either.
- **Keys must be unique.** `json_decode` silently keeps only the last of a duplicate key.
- Optional `desc` and `image` fields are shown only in the game over summary.
  - `desc` goes through `WordsList::formatDescription()`. It escapes everything, then restores only `<b> <strong> <i> <em> <u> <s> <del> <br>` and `<a href='http(s)://…'>`, with either quote style and `target="_blank" rel="noopener noreferrer"`. It's the only HTML rendered with `{!! !!}` on that page, so keep it that way.
  - `image` goes through `WordsList::imageUrl()`. It must match `images/words-images/…` with an image extension (jpg, jpeg, jfif, png, webp, gif, svg; `.jfif` is just JPEG, and the user's images use it) and exist under `public/`; otherwise it's ignored. The suggested layout is `public/images/words-images/<pack id>/<word id>.<ext>`.
- The old format (`"words": ["…"]`) still loads, with generated ids and no hints.
- Invalid packs or entries are skipped and logged as warnings instead of causing a 500.
- `popular-actors-pack.json` (95 names) was written by Claude, including its `desc` and `image` fields; its hints were checked against Indonesian Wikipedia. **The user plays this pack and does not want to know its words**, so never name its entries in chat (summarize by count instead). Its photos in `public/images/words-images/popular-actors-pack/` come from Wikimedia Commons (free licences, mostly CC BY-SA) and need credit if the game is ever published; 9 entries have no free photo.

## Conventions and gotchas

- **Validate on the server, not only in JS.** The UI can be stale (Back button, cached pages, two tabs), so every rule needs a server-side check. Return 4xx JSON instead of letting a 500 happen.
- `Collection::firstWhere('order', $x)` compares loosely, so `null == 0` is true. Use strict comparisons for `order`.
- **`"0"` is falsy in PHP.** Since digits are guessable, never check guess input with `if ($letter)` / `if ($sentence)`; use `!== ''`. Use strict `in_array(..., true)`, `array_search(..., true)` and `===` for letters. (In JS, `"0"` is truthy, so `if (letter)` there is fine.)
- **Layout:** the original desktop layout (1920×1080 at 100% zoom) must stay as it is.
  - `.main-content-wrapper` (`position: relative; overflow: hidden`) wraps the content area of every page; panels pushed to the `content-overlay` stack (the shop drawer) are positioned inside it, between header and footer.
  - `.app-shell` is exactly one screen tall (`100vh` / `100dvh`), so the page itself never scrolls. The header and footer never shrink and are always visible. Only `.main-content-area` scrolls (`min-height: 0; overflow-y: auto`) when content doesn't fit. Inside it, `.main-content-inner` is centred with auto margins, so tall content scrolls instead of being clipped at the top. To scroll in JS, use `.main-content-area`, not `window`.
  - The page title is `#header-screen-title` (currently an `<h4>`). Select it by id only; the game screen JS rewrites it with "Round X, Turn Y".
  - The game screen's letter boxes and keys shrink to fit.
  - The bottom row is 2/4/1/5 columns from `md` up, and stacks below that.
  - Don't use `vw-100` or `100vw` widths: they cause sideways scrolling.
- **Never echo `{{ }}` inside a JS template string (`` `...` ``).** Blade escapes HTML, not `${...}`, so a room or pack name like `${...}` would run as code. The layout's error / success popups get their messages with `@json()` and insert them with `.text()`; do the same for any flash text.
- Read `data-*` attributes with `.attr('data-x')`, not `.data('x')`: jQuery's `.data()` turns number-like strings (a username like `007`) into numbers.
- In new JS, put user and pack text into the page with `.text()`, not into HTML strings. Hints already do this. Older code still builds HTML strings with player names, which are limited to `[\w\- ]` by validation.
