# Developing Content Translate

## Sandbox

The plugin is developed inside a local DDEV Craft site, linked as a Composer path repository:

```bash
ddev composer config repositories.content-translate '{"type":"path","url":"plugins/content-translate","options":{"symlink":true}}'
ddev composer require ndsigned/craft-content-translate:@dev -w
ddev craft plugin/install content-translate
```

`dev/m261211_000000_seed_sandbox.php` is the content migration that creates the test setup
(Dutch primary site, English site, a News section with text, CKEditor and Matrix fields, one Dutch entry). `dev/m261211_000001_cards_matrix.php` adds a Matrix field in cards view, and
`dev/m261212_000000_ckeditor_entries.php` a CKEditor field with a nested entry.

`dev/templates/` holds sandbox front-end templates: `news/_entry.twig` (set as the News section's template) and
`compare.twig` at `/compare`, which shows every field live per site side by side, flags untranslated values, and
lists unsaved changes (provisional drafts) still waiting in the control panel.

Copy it into the site's `migrations/` folder and run `ddev craft migrate/up --track=content`.
It needs `craftcms/ckeditor` installed.

## How it works

`TranslateController` follows Craft's own `elements/copy-values-from-site` action: it loads the element
(or the user's provisional draft), translates the source-site value, sets it on the element in memory and
returns the re-rendered field HTML. The element editor swaps the field in and autosaves it as unsaved changes.

## Translations

The plugin's own labels and messages follow the control panel language of each user. Source strings are English;
other languages live in `src/translations/<language>/content-translate.php` (Dutch, German and French so far). The unit suite fails when a
message is missing from a translation file, is no longer used, or loses a placeholder.

## Tests

Unit tests, code style and static analysis run in the plugin folder, with its own dev dependencies:

```bash
composer install
composer test        # unit tests (no Craft install or database needed)
composer phpstan     # static analysis
composer check-cs    # code style (composer fix-cs to fix)
```

Integration tests run inside a Craft project that has the plugin installed and the `dev/` seed migrations applied
(the sandbox). They use the test translator, create their own entries and delete them afterwards. From the project
root:

```bash
vendor/bin/phpunit -c plugins/content-translate/tests/integration/phpunit.xml
```

In DDEV: `ddev exec vendor/bin/phpunit -c plugins/content-translate/tests/integration/phpunit.xml`.
GitHub Actions runs all of it on every push (`.github/workflows/ci.yml`), building a fresh Craft project with MySQL
for the integration tests.
