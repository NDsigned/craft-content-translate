<p align="center"><img src="./src/icon.svg" width="100" height="100" alt="Content Translate icon"></p>

<h1 align="center">Content Translate for Craft CMS</h1>

Translate your content right where you write it. Content Translate adds a **Translate** button to every translatable
field in the entry editor, and a **Translate all** button for the whole entry. The translation fills in the fields of
the site you are editing, as unsaved changes, so you read it, tweak it and press Save. No copying and pasting between
Craft and a translation website.

## Features

- **One click per field.** A globe button next to the field label translates that field from your primary site.
  The field's action menu offers every other site as a source too.
- **Translate the whole entry.** One button in the editor header fills every translatable field at once, including
  fields inside Matrix blocks, cards and Content Blocks. Fields you already translated are left alone, so you can safely
  run it again after adding new content. Old leftovers still in the source language are picked up too.
- **Links follow along.** Links to other pages, in text and in Link fields, point at the target site's version of the page.
- **Names stay names.** Mark fields such as ship, product or brand names as "Don't translate" and they're skipped.
- **Review before you publish.** Nothing is saved until you press Save. Translations show up as Craft's normal unsaved
  changes, ready to review, edit or discard.
- **Keeps your formatting.** Headings, bold, links and lists in CKEditor survive translation, and CKEditor's nested
  entries are translated along with the text around them.
- **Slugs follow the title.** Translating the title updates the slug too, unless you wrote a slug by hand.
- **Uses your site languages.** Each site translates into the language set on the site. Override it per site when
  needed, for example US instead of British English.
- **Your own DeepL key.** Translations go straight from your server to DeepL, on your own account. DeepL's free API
  plan includes a monthly character allowance that covers most sites.
- **Speaks your language.** The plugin's own buttons and messages follow each user's control panel language
  (English, Dutch, German and French).

## Supported fields

| Field | Per field | Translate all |
|---|---|---|
| Entry title | Yes | Yes |
| Plain Text | Yes | Yes |
| CKEditor, including nested entries | Yes | Yes |
| Matrix (blocks view) | Fields inside each block | Yes |
| Matrix (cards and index view) | In the card's side panel | Yes |
| Content Block | Fields inside the block | Yes |
| Link | Label, title text and ARIA label | Yes |

Fields that aren't translated per site (Translation Method "Not translatable") never get a Translate button, because
changing them would change every site.

## Requirements

- Craft CMS 5.9 or later
- PHP 8.2 or later
- Two or more sites with different languages
- A DeepL API key, free or paid ([get one at deepl.com](https://www.deepl.com/pro-api))

## Installation

From the Plugin Store in your control panel, search for "Content Translate" and click Install. Or with Composer:

```bash
composer require ndsigned/craft-content-translate
php craft plugin/install content-translate
```

## Setup

1. Add your DeepL key to your `.env` file:

   ```
   DEEPL_API_KEY=your-key-here
   ```

2. Go to **Settings → Plugins → Content Translate** and enter `$DEEPL_API_KEY` in the key field. Click **Test key**
   to check the connection and see this month's usage.
3. Check the **Languages** table. Each site should show the DeepL language you expect.
4. Optionally tick fields under **Don't translate**, such as names of people, ships, products or brands.

Without a key the plugin uses a test translator that only adds the language code in front of the text, so you can try
the workflow before signing up with DeepL.

## Using it

1. Write your entry in your primary site and save it.
2. Switch to another site in the editor.
3. Click the globe next to a field, or **Translate from …** in the header to translate everything.
4. Review the result and press **Save**.

## Permissions

Anyone who can edit an entry in a site, and has access to the site they translate from, can translate it. The plugin
adds no permissions of its own.

## Support

Report bugs in [GitHub issues](https://github.com/NDsigned/craft-content-translate/issues), or email [niels@ndsigned.com](mailto:niels@ndsigned.com).

---

Content Translate is made by NDsigned. It is a commercial plugin, licensed under the [Craft License](LICENSE.md).
