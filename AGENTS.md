# lvbb-lite

A Laravel 13 bulletin board. Small: five models, five controllers, Blade views with inline CSS. No
starter kit, no Node build step, no Tailwind.

## Non-negotiables

- **Postgres only.** `config/database.php` defines exactly one connection (`pgsql`) and throws at
  boot without a `DATABASE_URL`. Never reintroduce SQLite, and never add a `DB_CONNECTION` switch.
- **This database holds live board data.** Never run `migrate:fresh`, `migrate:reset`, or
  `db:wipe`. Since 2026-10-21 the connection points at a Neon project carrying only this app's
  tables — `board:import-django` reports the legacy tables missing and `ImportDjangoDataTest` skips
  itself. The 14 tables stay listed under `dont_drop` as a backstop for any database where they do
  coexist, including a local cluster set up per README §1b, which starts with only these tables too.
- **Tests roll back, they do not migrate.** `tests/TestCase.php` uses `DatabaseTransactions`.
  Do not switch it to `RefreshDatabase`.
- **Feature tests must survive a populated database.** They run against the live board, so never assert
  an absolute count, a "nothing here yet" message, or a URL with a host in it — a test request's host
  is `http://localhost` while the running server's is not. Assert the *change* a request made, render
  a partial directly to check its wording, and build HTML needles from `route(...)`. A paged list over a
  whole table is the sharpest case: `/admin/comments` holds every reply the board has, so the test stamps
  its own rows `now()->subYears(200)` — older than anything the board can hold, which makes page one
  theirs without counting anyone else's. A reply dated `now()` is the opposite case and the worse trap:
  on an oldest-first list it lands on the **last** page, so a needle for it passes only while the board
  happens to hold ten replies or fewer — one such test here went green for weeks and broke the moment
  real replies pushed it off page one.
- **Keep `PDO::ATTR_EMULATE_PREPARES => true`** in the pgsql connection. Neon's pooled endpoint is
  PgBouncer in transaction mode; with native prepared statements the second statement inside a
  transaction fails with `SQLSTATE[25P02]` and migrations break.
- **`DATABASE_URL` lives in `.env`, and `.env.local` must not exist.** Laravel loads
  `.env.{APP_ENV}` *instead of* `.env`, and `artisan serve` inherits `APP_ENV=local`, so a
  `.env.local` hides `APP_KEY` and every request 500s.
- **`sslmode` and `channel_binding` default to `require`** in `config/database.php`, and the URL's
  query string is the only thing that overrides them. A local cluster with `ssl = off` therefore
  needs `?sslmode=disable&channel_binding=disable` written out, or the connection dies on the
  authentication exchange and reads as a broken server. See README §1b.
- **`users.avatar` is `NOT NULL` and holds only two shapes** — one of the four preset basenames in
  `User::AVATAR_PRESETS`, or `uploads/{id}.{jpeg,png,webp}`. Anything else must be rejected at the
  form; `User::AVATAR_UPLOAD` is what gates deletion, so a stored value can never name a preset, a
  traversal path, or another user's file. Every insert needs the column (factory, seeder, importer).
- **Avatar tests must `Storage::fake('avatars')`.** That disk is rooted at `public/avatars`, the
  docroot, so a test that skips the fake writes real files into the served folder.
- **The footer counts come from the layout composer.** `View::composer('layouts.app', BoardCounts::class)`
  in `AppServiceProvider::boot()` is what puts the `users · comments · topics` panel above the credit
  line on every page; a new view extends the layout and gets it for free. Do not pass the numbers from
  controllers, and do not cache them. A class-based composer is called as **`compose()`**, not
  `handle()` — get that wrong and every page in the layout 500s.

## Layout that differs from a stock skeleton

- `app/Database/Connectors/PostgresConnector.php` — adds `channel_binding` to the DSN; bound as
  `db.connector.pgsql` in `AppServiceProvider::register()`.
- `app/Hashing/DjangoHasher.php` + `config/hashing.php` — the `django` hash driver, registered as the
  default: it verifies `pbkdf2_sha256$iterations$salt$base64` strings on a row that arrived from the
  old board, reports them as rehashable, and lets the Eloquent `hashed` cast pass them through
  instead of double-hashing them. First successful login upgrades the row to bcrypt.
- `app/Console/Commands/ImportDjangoData.php` (`php artisan board:import-django`) — copies users,
  sections, posts and comments out of the old board's tables (`auth_user`, `board_section`,
  `board_post`, `board_comment`), keeping primary keys and carrying each post's `section_id`;
  idempotent. `copyRows()` takes a `$computed` map for columns that schema does not have
  (`users.avatar`).
- `app/Services/AvatarResizer.php` — hand-rolled GD, no image package: centre-crop to a square,
  resample to 100x100, re-encode as the source type. `imagealphablending(false)` plus
  `imagesavealpha(true)` on the destination is what keeps PNG transparency.
- `app/Services/AvatarStore.php` — writes through `Storage::disk('avatars')` (`config/filesystems.php`,
  rooted at `public/avatars`, no `storage:link`) and removes the file the row stopped pointing at.
  Handles must stay disk-relative: Flysystem prefixes an absolute path onto the disk root.
- `app/Validation/PasswordSimilarity.php` — the similarity rule `PasswordRequest` needs, arithmetic
  and all: each of `username` and `email` split on non-word characters plus the whole value, a piece
  the password dwarfs ignored, the rest rejected at a common-character frequency of 0.7 or more. Do
  not simplify it to `str_contains` — that rejects passwords the form is meant to accept.
- `app/Http/Requests/PasswordRequest.php` — three checks and nothing more: `min:8`, `ctype_digit`
  and the similarity rule, with hand-written messages. A blocklist of known-leaked passwords is
  deliberately absent (Laravel ships none, and none is to be added here); the page hint says no
  more than what the form enforces.
- `resources/views/` carries the board's own wording. Keep error strings exactly as they stand
  ("This username is already taken.", "Wrong username or password.") — the tests assert the field
  names, not the text, so a reworded message breaks nothing but the voice.

## Behaviour to preserve

- `Post::canBeManagedBy()` is the only permission rule. Failing it **redirects** to the post
  instead of returning 403; `/admin` does return 403 to non-staff (`staff` middleware alias).
- Login lookup is case-sensitive, signup username check is case-insensitive, e-mails are not
  unique. All three are deliberate — leave them.
- Route paths and names live in `routes/web.php`: `/post/new` is declared before
  `/post/{post}`, and comments POST to the post's own URL. `POST /profile` and
  `POST /profile/password` stay separate — one URL for both would mean reading which button was
  pressed, and that is how a rejected password ends up painting errors over the avatar picker.
- `PostController::show` **returns** `posts/missing` with status 404 instead of `findOrFail`.
  `APP_DEBUG=true` makes Laravel answer a `NotFoundHttpException` with its own technical page, which is
  the page the board is trying not to show, and a 200 would be a lie to `curl`. Keep the `(int)` cast:
  it saturates a 20-digit id at `PHP_INT_MAX`, so oversized ids stay missing posts rather than
  Postgres out-of-range errors. `/user/{username}` is the opposite case on purpose — `firstOrFail()`,
  because there is no missing-member template.
- **Thanks are one row per writer and post.** `thanks` carries a unique `(post_id, user_id)` pair;
  `POST /post/{post}/thank` (`post_thank_store`, behind `auth`) toggles that row and redirects back
  to the thread with `page` when it was supplied. The count is `Post::thanks()` loaded with
  `withCount('thanks')`, and the public `/user/{username}` total is `User::thanksReceived()`
  (`hasManyThrough(Thank, Post, 'author_id', 'post_id')`) — visible to guests and staff alike. A
  guest POST goes to `/login`, a logged-in GET is a `405`, and deleting a post or author cascades
  its thanks. `board_thank` is in `dont_drop` alongside the other Django tables.
- **Post sections are staff-managed and collapsible on the index.** `sections` holds `name`
  (`varchar(150)`) and unsigned `position`, with `Section` having no timestamps; `posts.section_id`
  is nullable with `nullOnDelete()`, so deleting a section leaves its posts uncategorized. Staff
  create, rename, move and delete sections at `/admin/sections` inside the `/admin` group's
  `['auth', 'staff']` middleware (`AdminController@storeSection`, `renameSection`, `moveSection`,
  `destroySection`; route names `admin_sections*`). Names validate as `required|string|max:150`;
  `moveSection` locks rows ordered by `(position, id)` in a transaction, swaps one neighbour and
  rewrites positions `1..n`, with end moves as no-ops. `PostRequest` accepts nullable
  `section_id` existing in `sections,id`, and `Post::section()` is the `belongsTo`; any signed-in
  writer can file their own post, but only staff alter sections. `PostController::index` keeps
  `posts` and adds `sectionGroups` (ordered, including empty sections) plus `unsectioned`;
  `posts/index.blade.php` renders native `<details class="post-section">` groups with Expand all /
  Collapse all buttons and `localStorage` key `lvbb.sections.collapsed`, and
  `posts/_summary.blade.php` is the shared post card. `DatabaseSeeder` creates `Literature reviews`
  (position 1) and `Other stuff` (position 2), skipping names that already exist; `board_section` is
  in `dont_drop` beside the other Django tables.
- **Every comment list is ten to a page, oldest first.** `Comment::PER_PAGE` is the number and
  `Comment::paginateWithin()` is the only way to ask for a page of it: it clamps the requested page into
  the range that exists *before* running the query, because `?page=99` on a three-reply thread otherwise
  answers an empty list under "No comments yet." plus a label reading "page 99 of 2". `Post::comments()`
  orders by `created_at` **and `id`** — a comment has no `updated_at`, so a same-instant pair would
  otherwise drift across a page boundary; `/admin/comments` reads `oldest('created_at')` for the same
  reason. `partials/pager.blade.php` is hand-rolled and is handed a `$link` closure rather than
  `->links()`, which renders a Tailwind view this board has no CSS for and builds absolute addresses from
  the request's host. Its four ends are `«` first, `‹ previous`, `next ›`, `»` last, and the one with
  nowhere to go prints as a `pager-off` word rather than a link back to the page already on screen —
  `«` on page 1 and `»` on the last. `admin/post.blade.php` counts with `$comments->total()` — `$post->comments->count()`
  there reports the ten rows on the page. `storeComment` redirects to `Comment::lastPage(...)` so the
  writer lands on the reply they just made, and leaves `page` out of the URL while one page is all there
  is. Nothing else is paged: `/` and `/admin` still answer the whole board at once.
- The e-mail line on a member page renders from `$request->user()?->is_staff` and nothing else. Avatars
  link there from the index and from a thread; that is the only place a board reader can reach a
  profile that is not their own.
- `GET /members` is the staff roll-call, gated by `['auth', 'staff']`: a guest goes to the login page
  and a logged-in writer gets 403. `User::withLastActivity()` is the only place that computes
  `COALESCE(GREATEST(MAX, MAX), MAX(users.created_at))` — the join date sits in the `COALESCE`, not
  inside `GREATEST`, or an account created after its own posts is placed by its signup and activity
  stops deciding the order. `select('users.*')` next to `groupBy('users.id')` is what lets the
  non-keyed columns through Postgres. The scope serves `/members` and `/admin/users` from one
  definition, and it prints: `last_activity` is declared a `datetime` in `casts()`, because it is an
  alias and never a column, and `->format()` on the raw string is a fatal call-on-a-member-function.
  Only a staff footer links the page; the partial prints the plain figure for everyone else.
- `POST /members/{member}/role` (`member_role_store`; no GET twin, like `password_store`) is the only
  route in this app that writes another user's row, and it moves `is_staff` alone — through
  `forceFill`, since the attribute stays outside `#[Fillable]` and `fill()` would drop the click.
  `abort_if` on the actor's own id keeps an admin from switching themselves off, and the template
  draws no button there either. Both ids get an `(int)` cast: emulated prepares hand back Postgres
  ids as strings while a factory-inserted model carries an int, so a bare `===` would offer the admin
  their own button. Route and method parameter are both named `$member` — a mismatch leaves implicit
  binding an empty model and the `save()` becomes an INSERT. The write stays out of the `admin`
  prefix: `/admin/users` must keep the no-form, no-button, no-anchor shape its tests assert.
- A password change writes through `forceFill` so the `hashed` cast runs and the result is bcrypt, and
  needs nothing to keep the visitor signed in: Laravel's session holds the user's id, not a digest of
  the hash. Do not add a session-refresh step, and do not merge the two `/profile` POSTs.
- An avatar is mandatory but never forced twice: signup requires a preset pick, `/profile` accepts an
  empty submission and keeps whatever is stored, because the whitelist only names presets and an
  uploaded avatar would otherwise be impossible to keep.
- `User::presetForId()` (`id % 4` over the four presets) is used by the backfill in
  `2026_10_22_000000_add_avatar_to_users_table`, whose SQL spells the same rotation, and by
  `ImportDjangoData`. Change one and the other two have to move with it.

## Commands

```bash
php artisan serve --host=127.0.0.1 --port=7112   # dev server (0.0.0.0 to answer on every interface)
php artisan test                                 # 127 feature tests, against the configured database
vendor/bin/pint                                  # fix style (pint --test to check)
php artisan migrate                              # apply the migrations to Neon or to a local cluster
```

Requires PHP 8.3+ with `pdo_pgsql` (`php -m | grep pgsql`) and `gd` for the avatar resize
(`php -m | grep -i gd`).
