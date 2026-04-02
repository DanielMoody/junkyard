# Junkyard

 **DESTRUCTIVE DEVELOPMENT TOOL — READ BEFORE USE**

Junkyard is a Drupal development module for generating large amounts of disposable content and cleaning it up afterward.

It is designed for **local development and testing environments only**.

---
## Requires
`composer require fakerphp/faker`

## What it does

Junkyard provides two Drush commands:

### Generate content


`drush junkyard:generate node article 10`

Creates content entities (e.g. nodes) with:

- Randomized text (via Faker)
- Populated body fields
- Attached image files (real files written to disk)
- Basic field population across common field types
- Clean up generated content

`drush junkyard:cleanup`

Deletes:

- Generated content entities(via faker) (identified by marker text)
- Referenced media entities (if applicable)
- Referenced file entities
- Physical files from disk


The junkyard:cleanup command will:

- Permanently delete content
- Permanently delete file entities
- Permanently delete files from disk

This command:

- DOES NOT check file usage
- DOES NOT verify whether files are shared
- DOES NOT distinguish between "safe" and "unsafe" deletions

If your site contains real content that references the same files. Cleanup may delete files still in use.

## Assumptions

- All generated content is disposable
- Generated files are not reused outside generated content
- Cleanup is allowed to remove everything it touches

If these assumptions are not true, data loss is possible.

## Intended use

This module is intended for:

- Local development environments
- Disposable test environments
- Content stress testing (Views, layouts, theming)
- Rapid generation of realistic-ish content

Not even remotely intended for:
- Production environments
- Shared staging environments with real content
- Non-technical users
- Situations where file integrity must be preserved

How it works (high-level)
Generation:
- Iterates over field definitions
- Populates fields based on type
- Creates real files for image fields (public://junkyard)
- Attaches files using Drupal’s field API
Cleanup:
- Identifies content using a marker string (JUNK GENERATED)
- Traverses entity fields
- Collects referenced file and media IDs
- Deletes entities
- Deletes files from both the database and filesystem


