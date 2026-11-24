# Moodle Plugins Directory review — book module v1.12

`mod_biblioclubrubook` v1.12 has Moodle build number `2026112500`. It requires
`block_biblioclub_ru` v0.0.8 (`2026112500`) or later. Update the block first,
then update the module through Moodle's upgrade procedure. The declared Moodle
minimum is 3.5.3. Runtime verification was performed on Moodle 5.2.2,
PHP 8.4.25 and PostgreSQL 16.

## Changes for this review

- **#6, #9, #10, #16.** Include the complete GPL text, preserve original
  attribution and follow Moodle's PHP coding conventions.
- **#7, #11, #12, #17.** Use Moodle's Modal API and escaped Mustache templates
  in the picker. Build readable AMD sources and maps with Moodle Grunt. Serve
  styles from the plugin stylesheet and keep ordinary links to the reader.
- **#8, #13, #14.** Validate the course context and activity creation capability
  for AJAX search. Check library URLs and API responses and escape publication
  labels. Clean saved bibliography in the activity context.
- **#15, #18, #19.** Store library authentication in the Moodle session, use
  the block's public SHA-512 signer and set per-request connection and total
  time limits.
- Export book links to their Moodle activities. Preserve the saved cover option
  when duplicating, backing up or restoring an activity.

The module stores shared course resources. Its Privacy API describes the
identity, session, search and reading data sent to Biblioclub.

## Verification

- Upgraded v1.11 after the block update. The existing book activity was
  preserved and Moodle refreshed the AJAX search definition and capability.
- The extracted ZIP passes Moodle Plugin CI 4.5.11 `validate`, `phplint`,
  `phpcs --standard=moodle-extra --max-warnings=0` and `grunt` with Node.js 22.
  Grunt reproduces all three committed AMD builds and source maps.
- The two plugin suites pass 75 tests and 313 assertions. The scripts under
  `tests/js` cover modal creation, the page cache, and reader links.
- Chromium verified the same module code on Moodle 5.2.2 against Biblioclub.
  Searching, paging, selecting, saving and opening a book in the library reader
  passed. The manual link and course navigation with JavaScript disabled worked.

See the [build instructions](../README.md#сборка-javascript) for the Grunt commands.

## Suggested resubmission message

> Please review Biblioclub book module v1.12 together with Biblioclub login block
> v0.0.8. The module uses Moodle's AJAX, Modal API and templates for the book
> picker. Official Grunt reproduces the shipped AMD assets. Search checks
> course permissions, and publication output is escaped. We verified the
> upgrade, automated checks and browser flow on Moodle 5.2.2. Please approve the
> required block first, as noted in module issue #1.

The block's Directory approval is tracked in [module issue #1](https://github.com/sshaitan/moodle-mod_biblioclubrubook/issues/1).
