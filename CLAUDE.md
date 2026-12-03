# CLAUDE.md

This file provides guidance to Claude Code (claude.ai/code) when working with code in this repository.

## Project context

RestoCode is a Laravel 13 site (PHP ^8.3, MySQL, Tailwind 4 + Vite 8) for a university "Portales y Comercio Electrónico" exam: a public site (home, services, blog) plus an admin panel that manages blog posts. [AGENTS.md](AGENTS.md) is the authoritative guide, written in Spanish, and overrides framework defaults. Read it, and the `docs/` files it lists (RULES.md, CONSIGNA_FINAL.md and the Final section of ROADMAP.md; PAGO.md when touching Mercado Pago), before changing code.

- Work follows the ROADMAP step by step. Steps 1–28 are done (2do parcial). Step 29 is not implemented unless the user asks for it explicitly. The final exam is in the "Final exam" section below.
- Do not add features the exam does not require, even if the instructor's reference project has them (age verification, booking mails, Bootstrap).
- `proyecto-docente/` is the instructor's reference project. It is gitignored, must not be modified or shipped, and only its active (non-commented) syntax is copied.

## Final exam: follow proyecto-docente, invent nothing

The final exam ([docs/CONSIGNA_FINAL.md](docs/CONSIGNA_FINAL.md)) is built with the same syntax and workflow as the instructor's active code in `proyecto-docente/`. Do not invent new patterns, helpers, packages, folder structures or naming styles that the reference does not use.

The patterns the 1st and 2nd parciales restricted are allowed in the final, because the instructor's code uses them: `attach`, `sync` and `detach` in controllers, and `with`, `orderBy` and `paginate`. The restrictions listed in [AGENTS.md](AGENTS.md) and [docs/RULES.md](docs/RULES.md) apply only to the parciales, not to the final.

- Before writing any final feature, read the matching file in `proyecto-docente/` and copy its active (non-commented) syntax. Adapt only the domain names: `movies` → `services` or `posts`, `Movie` → `Service` or `Post`, `movie_id` → `id` (see the "Equivalencia" in [AGENTS.md](AGENTS.md)).
- Patterns to reuse, with their reference files:
  - Routes (`routes/web.php`): one `Route::get` or `Route::post` per call with `->name()`. GET shows the form or the confirmation, POST processes it. Each protected route carries `->middleware('auth')`. Ids use `->whereNumber()`. Route model binding is used as in `MoviesController@show` and `delete`.
  - Middleware aliases (`bootstrap/app.php`): `$middleware->alias([...])` and `$middleware->redirectGuestsTo(...)`. Middleware shape: `app/Http/Middleware/EnsureIsOver18YearsOld.php` (`handle(Request $request, Closure $next)`, `$request->route(...)`, `return $next($request)`). Copy the structure only, never its age-verification logic.
  - Auth: `AuthController` (`showForm`, `processForm`, `processLogout`), `Auth::attempt`, `$request->session()->invalidate()` and `regenerateToken()` on logout.
  - Controllers: inline `$request->validate([...], [...])` with Spanish messages in the second argument. Save with `Model::create($data)` and `$fillable`. Flash with `->with('feedback.message', ...)`. Uploads with `$request->file(...)->store('folder', 'public')`, and removal with `Storage::exists` and `Storage::delete`.
  - Relations: `belongsTo` and `belongsToMany` with explicit pivot table and keys, as in `Movie::genres()`. Pivot writes in controllers are the docente pattern and are used in the final: `attach` on create, `sync` on update, `detach` before delete, as in `MoviesController@store`, `update` and `destroy`. Read lists with `with([...])` and `paginate` as in `MoviesController@index`, and sort with `orderBy('name')` as in `MoviesController@create`.
  - Deletion: GET confirmation, POST `destroy`, with `DB::transaction` (or manual `beginTransaction`/`commit`/`rollBack`) around the pivot detach and the delete, as in `MoviesController@destroy`.
  - Models: `$fillable` on every model. `Attribute::make` accessors for transformations, as in `Movie::price()`.
  - Seeders: `DB::table('...')->insert([...])` with `Hash::make()` for passwords, called from `DatabaseSeeder` with `$this->call([...])`.
- Do not copy from the reference: `AgeVerificationController` and its views, `MoviesReservationController`, `MovieReserved` mail, Bootstrap, pagination views, `dd()`, `echo`, commented-out code, and long course comments.
- Do not read or modify `proyecto-docente/.env`. The folder is read-only reference material.
- Where the reference has no pattern for something the final requires (for example the Mercado Pago purchase flow, the user profile or the dashboard), stop and ask the user what to build. Do not invent a new pattern. The open items are in the Final section of [docs/ROADMAP.md](docs/ROADMAP.md).

## Commands

```powershell
composer install
pnpm install
php artisan migrate:fresh --seed   # rebuild DB with seed data; admin: admin@restocode.com / restocode
php artisan storage:link           # local only; needed so uploaded post images show
php artisan serve                  # app on http://localhost:8000
pnpm dev                           # Vite dev server (run alongside serve); composer dev wraps `php artisan dev`
pnpm build                         # produces public/build/, which is gitignored but must be in the submission zip
composer test                      # clears config, then runs php artisan test
php artisan test --filter=ExampleTest              # run a single test by name
php artisan test tests/Feature/ExampleTest.php     # run a single test file
vendor/bin/pint                    # Laravel Pint (code style); no composer script for it
```

Tests run against in-memory SQLite (see `phpunit.xml`), not MySQL. Only the default `ExampleTest` exists.

`.env.example` still has `DB_DATABASE=dw3_kuringhian_garcia`, which violates the exam rule: the database name must be `apellido_nombre` or `apellido1_apellido2`, with no prefix.

## Architecture (big picture)

Request path: `routes/web.php` → controller → Eloquent model → Blade view. Routes are declared one per `Route` call with `->name()`. Links use `route()`, not hand-built URLs.

- **Public controllers:** `HomeController` (home), `ServicesController` (`/servicios`), `PostsController` (`/blog`). `HomeController` and `ServicesController` pass `Service::all()` and the view filters inactive services with `@if ($service->is_active)`. The home is the only place that orders and limits: `Post::orderBy('published_at', 'desc')->limit(3)->get()`. Everywhere else uses `all()`, `find`, or `findOrFail`.
- **Admin:** `AdminPostsController` implements the CRUD over `Post`. GET shows the form or the delete confirmation, and POST processes it. Every `admin.posts.*` route carries `->middleware('auth')` individually.
- **Auth:** `AuthController` is a custom login, not Breeze or Laravel's auth controllers. It uses `Auth::attempt`, calls `session()->regenerate()` on success, and handles `/admin/login` and `/admin/logout`. `bootstrap/app.php` sets `$middleware->redirectGuestsTo(...)` so guests land on `auth.login.form`.
- **Views:** two Blade layouts. `components/layouts/main` serves the public site and login. `components/layouts/admin` serves the panel. Both load assets with `@vite(['resources/css/app.css', 'resources/js/app.js'])`. Lucide icons render only if they are registered in `resources/js/app.js`.
- **Flash feedback:** controllers set `feedback.message` (and `feedback.type` = `danger` for errors) in the session. The layouts display it once.
- **Validation:** inline `$request->validate()` in each controller with Spanish messages. The returned array is the only data that gets saved. There are no Form Requests.
- **Uploads:** `posts.image` is a nullable path on the `public` disk under `posts/`. Update and destroy delete the old file via `Storage::disk('public')`. Views build URLs with `asset('storage/' . $image)`, not `Storage::url()`.
- **Data:** migrations cover `users` (Laravel default), `services` (price stored in cents, exposed via a `Attribute::make` accessor on `Service::price()`), and `posts`. The image column comes from a separate `Schema::table` migration. `DatabaseSeeder` calls `UserSeeder`, `ServiceSeeder`, `PostSeeder` in that order. The seeders insert with `DB::table()` and `now()`. Active services are seeded first because the home numbers rows with `$loop->iteration`.

## Conventions the framework defaults do not follow

- Forms use GET to show and POST to process. No PUT or DELETE. Every POST form includes `@csrf`.
- No HTML5 validation attributes (`required`, `min`, `max`). Forms with `type="email"` also get `novalidate`.
- Print database data with `{{ }}`, never `{!! !!}`.
- Code identifiers are in English, and UI text and validation messages are in Spanish.
- Don't commit, push, or touch git config unless the user asks. Never commit `.env`.
