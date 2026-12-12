# Release Notes for Content Translate

## 1.0.0 - 2026-12-12

Initial release.

### Translating
- A globe button next to every translatable field's label translates that field in one click.
- Each field's action menu has "Translate from {site}" for every other site the entry exists in, next to Craft's own "Copy value from site".
- A "Translate from {site}" button in the entry header translates every supported field at once. With several source sites it becomes a menu.
- Buttons name the source site's language when the site name doesn't, e.g. "Translate from Café Wu (Dutch)".
- "Translate all" only fills fields that are empty, still identical to the source, or still written in the source language. Translations you edited by hand are left alone.
- Fields you mark as "Don't translate" in the settings (names of people, ships, products or brands) get no button and are skipped by "Translate all".
- Translations land in the editor as unsaved changes. Nothing is saved until you press Save.
- Translating the title updates the slug while it is still automatic. Hand-written slugs and slugs shared by all sites are never changed.
- Links to other pages, in text and in Link fields, point at the same page on the target site after translating, when that page exists there.

### Supported fields
- Entry titles, Plain Text and CKEditor, with headings, links, lists and other formatting kept.
- CKEditor nested entries: the text around them is translated in one piece and each nested entry gets a translated copy in the target site.
- Matrix in blocks view, including fields nested inside blocks.
- Content Block fields.
- Link fields: the label, title text and ARIA label. The link stays as it is on the target site; an empty link is copied from the source site.
- Matrix in cards and index view: "Translate all" saves the translated entries into the owner's unsaved changes, and each card's action menu can translate just that card.

### DeepL and languages
- Uses your own DeepL API key, free or pro (detected automatically). Environment variables are supported.
- Each site's DeepL language comes from its Craft language, with a per-site override in the settings. Overrides also apply when the site is the source.
- The settings page tests the key and shows this month's DeepL usage.
- Long pages are sent to DeepL in several smaller requests, so they stay within DeepL's size limits.
- Without a key, a test translator marks text with the target language, for trying the workflow.

### Control panel
- The plugin's buttons and messages follow each user's control panel language: English, Dutch, German and French.
- Requires edit rights on the target site and access to the source site. No extra permissions to manage.
