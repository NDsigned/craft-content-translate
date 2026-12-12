# Quick Translate (working title)

Craft CMS 5 plugin: translate entry content from another site with one click, the way Webflow does it.
Translations fill the fields of the site you are editing as unsaved changes, so you review them and press Save.

Status: proof of concept. Not for production use.

## Requirements

- Craft CMS 5.9 or later, PHP 8.2+
- A multi-site install with sites in different languages
- A DeepL API key (free or pro). Without a key, a test translator prefixes text with the target language code.

## What it does

- **Per field:** a globe button next to the field label translates it with one click (from the primary site, or the
  first other site). The field's "…" menu lists "Translate from {site}" for every source site. Always overwrites that field.
- **Translate all:** a "Translate from {site}" button in the entry header translates every supported field,
  including fields inside Matrix blocks and Matrix cards. Fields whose value already differs from the source are left alone.
- Supported: entry titles, Plain Text, CKEditor (including nested entries), Matrix in blocks, cards and index view.
- CKEditor nested entries: the text around them is translated in one piece; each nested entry is copied into the
  target site and translated, the same way Craft's own "Copy value from site" copies them. The copies are saved
  right away but only used once the entry is saved; Craft trashes unused copies on the next save.
- Matrix cards can't travel with the entry's form, so "Translate all" saves translated cards into the entry's
  unsaved changes (its provisional draft), the same way Craft does when a card is edited in its side panel. The live
  cards change only when the entry is saved. Inside a card only the card's own fields are translated, not Matrix
  fields nested in it.
- Languages come from each site's Language setting and are mapped to DeepL codes (e.g. `en` → `EN-GB`).

## Settings

Settings → Plugins → Quick Translate: one field for the DeepL key. Use an environment variable, e.g. `$DEEPL_API_KEY`.

## Development

The plugin is developed inside a local DDEV Craft site, linked as a Composer path repository:

```bash
ddev composer config repositories.quick-translate '{"type":"path","url":"plugins/quick-translate","options":{"symlink":true}}'
ddev composer require local/quick-translate:@dev -w
ddev craft plugin/install quick-translate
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
other languages live in `src/translations/<language>/quick-translate.php` (Dutch, German and French so far). The unit suite fails when a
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
vendor/bin/phpunit -c plugins/quick-translate/tests/integration/phpunit.xml
```

In DDEV: `ddev exec vendor/bin/phpunit -c plugins/quick-translate/tests/integration/phpunit.xml`.
GitHub Actions runs all of it on every push (`.github/workflows/ci.yml`), building a fresh Craft project with MySQL
for the integration tests.
