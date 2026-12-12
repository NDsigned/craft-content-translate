# Release Notes for Quick Translate

## Unreleased

- Translating the title also updates the slug, as long as the slug is still automatic (empty, the source site's slug, or made from the previous title). Hand-written slugs are kept, and slugs shared by all sites are never touched.
- Globe button next to each translatable field's label: one click translates that field from the first source site (primary site first).
- Field action menu item "Translate from {site}" on translatable Title, Plain Text and CKEditor fields, including fields inside Matrix blocks.
- "Translate from {site}" button in the element editor header that translates every supported field at once, skipping fields that were already translated.
- Matrix fields in blocks view are translated recursively.
- "Translate all" also translates Matrix fields in cards and index view, saving the translated cards into the entry's unsaved changes.
- DeepL provider (free and pro keys detected automatically); a test translator is used when no key is set.
- Translations land in the editor as unsaved changes; nothing is saved until the user saves.
