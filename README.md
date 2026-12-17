# Game Tebak Kalimat (Laravel Based)
<p align="center">
    <img align="center" width="360" height="208" alt="game-icon" src="public/images/game-icon.png" />
</p>

This is a Laravel based Words Puzzle Game (Game Tebak Kalimat), in Indonesian language. Well, to be honest it's kinda mixed, but mostly it's in Indonesian and hardcoded. Oh, and it's session based, so no need to use any DB, migration, or all that. The sentence/words pack is stored as .json too.

The initial inspiration for this was [Magic the Noah](https://www.youtube.com/@MagicTheNoah)'s [Video](https://www.youtube.com/watch?v=5jKrwKQWXQ0). BUT, this version doesn't have all the bullshit rule and it's pretty much normal. I did plan to add Shop and Item system, where players could earn golds to buy items that may double their points, go twice in a row, skip someone's turn, etc., but yeaaaa, those are too hard to implement (at least by someone with my knowledge). So yeah.

## How The Game Workds
This game works pretty much similar to how Magic the Noah's version, there will be one game master (basically the one who controls it), and others could join (either in real life or maybe through Discord call). Game Master then asks the current turn player whether they wanna guess a letter or guess the whole sentence. Once a guess is done, it's automatically moved to the next player's turn (or round if the sentence is correctly guessed).

## The Game Rules
The players can either guess a letter or the whole sentence.
- If guessing a letter
  - If guessed correctly, the reward is 25 + (100 / amount of guessed letter revealed). So, for example, if a player guessed letter 'A' and there were 5 'A' revealed, then the score would be 25 + (100 / 5) = 45. Copies already opened by the Reveal item don't count.
  - If guessed incorrectly, immediate -25
  - I honestly don't knnow if it's balanced or not. I tried to make it so that common letters are worth less than rare letters. But this depends on the sentence itself. I probably should've made sentence-based scoring. Probably will implement in the future.
- If guessing the whole sentence
  - If guessed correctly, the reward is 100 + (20 * remaining unrevealed letters). So if the sentence was "GAME TEBAK KALIMAT" and at the time, it's "\_A\_E \_EBAK KA\_\_MA\_", and a player guessed the whole sentence correctly, they would get 100 + (20 * 6) = 220
  - If guessed incorrectly, the punishment is -20 * remaining unrevealed letters. By using the sentence above, then it would take away 120 of current's player score.

## How to Install and Play
Welp, just like any other Laravel web app.
1. Clone this project to your local machine
2. Make sure you have minimum PHP 8.3 and Composer
3. Run `Composer Install`
4. Then run `php artisan key:generate`
5. Don't forget to make the .env files from the .env.example. Make sure to change SESSION_DRIVER to `file`, SESSION_LIFETIME to `300`, and CACHE_STORE to `file`
6. After that, you can run `php artisan serve` and then access `localhost:8000` on your browser to play

### PHP extensions for player-made packs

Players with an account can make their own word packs ("Unggah Pack Kata!" in the main menu). The images they upload are resized to 512 px and saved as JPG on the server, which needs two PHP extensions:

- `gd`: resizes and converts the images. Without it, packs can still be made, but image upload is turned off.
- `exif`: turns phone photos the right way up.

Both come with PHP. On Windows, open your `php.ini` (`php --ini` shows where it is), remove the `;` in front of `extension=gd` and `extension=exif`, then restart `php artisan serve`. On Linux, install the `php-gd` package (exif is usually built in).

If every page fails with `Cannot instantiate interface RecursiveIterator` after turning on `gd` (seen once in a test setup on Windows with PHP 8.5.7; a normal `php.ini` with OPcache on works fine), set `opcache.enable=0` in `php.ini`. The game is small enough to run fine without OPcache.

### Hiding unverified packs

Every pack a player saves is "Belum Diverifikasi" until an admin checks it. By default every host can still pick these packs (fine when playing with friends). If strangers use your server, set `GAME_HIDE_UNVERIFIED_PACKS=true` in `.env`. Then an unverified pack can only be picked by the player who made it. Packs without `"verified": true` (including hand-written ones) count as unverified too.

### Admin Panel

To make an account an admin, open its file in `storage/app/private/users/<id>.json` and change `"role": "user"` to `"role": "admin"`. The account dropdown (top right) then shows **Admin Panel** (`/admin`):

- **Packs**: every pack file, including hand-written and broken ones. Open a pack to check all its words, descriptions, links, images and hints, then:
  - **Verifikasi** / **Batalkan Verifikasi**;
  - **Sembunyikan** with a reason: nobody can pick the pack in the lobby anymore. Its maker sees the reason in "Pack Kataku" and can fix the pack, but it stays hidden until an admin shows it again (**Tampilkan Lagi**, or **Verifikasi & Tampilkan**);
  - **Hapus**: deletes the pack file and its images from disk.

  Verifying or hiding a hand-written pack rewrites its JSON file with 4-space indentation; only the status fields change.
- **Users**: every account. There's no "forgot password" feature, so an admin can set a new password for a player here (all of that player's devices get logged out).

Every account can change its display name and password under **Pengaturan** in the same dropdown.

### Toko (shop)

When the host leaves **Toko** on (lobby, "Pengaturan Lainnya"), players can spend their points on items (also on their own turn, unless the host turns off "Belanja saat giliran sendiri"), then use them from the **Item** tab on the right side of the game screen. The host also picks how many items a player may hold (default 3).

Items include point boosters (Safety Net, Double Point and its cheap knockoff), Half Point to sabotage another player, and turn-order items: Reverse (flip the turn direction), Block (skip the next player), Shuffle (reshuffle the order) and Targeted Block (skip any player's next turn). Reverse, Block and Shuffle can only be used on your own turn, one per turn. There are also two special items for your own turn: Reveal (opens a few random letters, no points, you keep your turn) and Steal (spin a wheel that every player watches, and steal that many points from another player; it ends your turn). The Steal wheel's slices and chances are in `steal_wheel` in `config/shop.php`.

Every item's name, description, price and icon is in `config/shop.php`, so prices are easy to tune. Item icons are in `public/images/item-icons/` (one SVG per item, named after the item); replace a file to change its icon. If you use `php artisan config:cache`, run it again after editing `config/shop.php`.

## Another Credits Section
Here are the credits section for what other components I used to make this game :
1. [Laravel 13](https://github.com/laravel/laravel)
2. [Bootstrap 5.3](https://getbootstrap.com/docs/5.3/)
3. [Jquery](https://jquery.com/)
4. [SweetAlert2](https://sweetalert2.github.io/)
5. [OpenMoji](https://openmoji.org/)
6. [Wikipedia](https://wikipedia.org/)

## Words list format

Word packs live in `storage/app/words-list/*.json`. The file name (without `.json`) is the pack id.

```json
{
    "name": "Nama Pack",
    "words": {
        "8c1f4e2a-5b6d-4c3e-9f10-2a3b4c5d6e7f": {
            "word": "STARDEW VALLEY",
            "hints": ["Hint pertama (paling samar)", "Hint kedua"],
            "desc": "Game <b>simulasi bertani</b> buatan ConcernedApe. <a href='https://en.wikipedia.org/wiki/Stardew_Valley'>Wikipedia</a>",
            "image": "images/words-images/nama-pack/8c1f4e2a-5b6d-4c3e-9f10-2a3b4c5d6e7f.jpg"
        }
    }
}
```

- Each key in `words` is a unique id for that sentence (a UUID, or any unique string). JSON silently keeps only the last entry when a key is repeated, so make sure ids stay unique.
- `hints` are revealed in order, one per click on **Show Hint**. Each reveal costs the current player `GAME_HINT_PENALTY` points (default 5). Hints stay locked until `GAME_HINT_UNLOCKS_AFTER_TURN` turns of the round have passed (default 5), and only 1 hint can be opened per turn (each one is recorded in the round's `hintLog`). Both live in `config/game.php`. Leave `hints` as `[]` for no hints.
- If you use `php artisan config:cache`, run it again after changing `config/game.php` or these `.env` values.
- `desc` and `image` are optional. They're shown in the **Ringkasan Permainan** section of the game over screen, so players can read up on words they didn't know.
  - `desc` is text with a few simple tags: `<b>`/`<strong>`, `<i>`/`<em>`, `<u>`, `<s>`/`<del>`, `<br>`, combined however you like. Links are written as `<a href='https://...'>teks</a>`; single quotes avoid escaping `\"` in JSON. Only `http`/`https` links work, and they open in a new tab. Any other tag is shown as plain text. A new line (`\n`) becomes a line break.
  - `image` is a path inside `public/`, under `images/words-images/` (suggested: `images/words-images/<pack id>/<word id>.jpg`). Allowed types: jpg, jpeg, jfif, png, webp, gif, svg. Paths outside that folder, or files that don't exist, are ignored.
- The old format (`"words": ["KALIMAT", ...]`) still loads, with no hints.
- Packs with invalid JSON or no valid sentences are skipped and logged in `storage/logs`.
