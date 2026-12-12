# Release Notes for Content Translate

## Unreleased

- Error messages shown in the editor only contain plugin messages; unexpected errors show a general message and are written to the log.
- The settings page's Test key button only sends values that look like a DeepL key.
- The plugin's labels and messages follow each user's control panel language, with Dutch, German and French translations.
- CKEditor fields with nested entries are translated: the surrounding text in one piece, and each nested entry as a translated copy in the target site.
- Settings screen: a Test button that checks the DeepL key and shows this month's usage (also shown when the page opens), and a Languages table with each site's automatic DeepL language and an optional override.
- Language overrides also set the source language (e.g. an `EN-US` site reads its text as `EN`).
- Nested entries (Matrix cards) get "Translate all from {site}" in their action menu: in their side panel it translates the card there; on the owner's page it translates just that card into the owner's unsaved changes.
- Translating the title also updates the slug, as long as the slug is still automatic (empty, the source site's slug, or made from the previous title). Hand-written slugs are kept, and slugs shared by all sites are never touched.
- Globe button next to each translatable field's label: one click translates that field from the first source site (primary site first).
- Field action menu item "Translate from {site}" on translatable Title, Plain Text and CKEditor fields, including fields inside Matrix blocks.
- "Translate from {site}" button in the element editor header that translates every supported field at once, skipping fields that were already translated.
- Matrix fields in blocks view are translated recursively.
- "Translate all" also translates Matrix fields in cards and index view, saving the translated cards into the entry's unsaved changes.
- DeepL provider (free and pro keys detected automatically); a test translator is used when no key is set.
- Translations land in the editor as unsaved changes; nothing is saved until the user saves.

### Fixed

- Field action menus no longer pile up in the page after a field is translated.
