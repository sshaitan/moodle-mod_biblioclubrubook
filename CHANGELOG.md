# Changelog

## 2026-11-25 - v1.12

- Build readable Moodle AMD sources with the standard Grunt pipeline and ship
  the matching source maps (#7). Use the Moodle Modal API and escaped Mustache
  templates for the book picker (#11). The picker no longer bundles Vue or Vuex.
- Scope book search to the course and require the activity creation capability
  before authenticating with Biblioclub. Validate AJAX parameters and responses
  through Moodle's external API (#8).
- Apply Moodle PHP conventions, restore upstream attribution, complete GPL
  notices and use English in implementation comments (#6, #9, #10, #16).
- Validate library reader and cover URLs, escape publication labels and clean
  saved bibliography in the activity context (#13, #14).
- Render the reader page using Moodle templates and load its behaviour with AMD.
  Use ordinary course links and retain a manual link for blocked popups. Serve
  styles locally and keep layout rules in the plugin stylesheet (#11, #12, #17).
- Use Moodle-managed sessions and cap every library request at 20 seconds in
  total and 5 seconds to connect (#15, #19).
- Share the block's SHA-512 organisation signature implementation and require
  `block_biblioclub_ru` v0.0.8 or later (#18).
- Keep book exports linked to the Moodle activity and retain the cover setting
  when duplicating, backing up or restoring a book.
- Check structure, PHP syntax, Moodle PHP standards, Grunt, JavaScript and
  PHPUnit in GitHub Actions.

## 2026-10-12 - v1.11

- Fix the Moodle Plugins Directory `moodle-plugin-ci validate` failure: add the
  required English `biblioclubrubook:addinstance` capability description.
- Supply English and Russian names for both declared capabilities (`addinstance`
  and `view`); add a regression test covering every capability in both languages.
- Add a read-only GitHub Actions structure-validation job using the pinned
  Moodle Plugin CI 4.5.11 validator and Moodle 5.2.2 checkout, without a database
  or external EBS credentials. No automatic directory submission is performed.
- No changes to book/authentication logic, database schema or block dependency.

## 2026-10-12 - v1.10

- Addressed Moodle review #2: replace direct cURL calls with Moodle's HTTP client;
  preserve TLS verification, external cookies, fingerprint and stable User-Agent.
- Correctly encode JSON form payloads (including ampersands and plus signs);
  handle malformed API responses and failed authentication without type errors.
- Addressed Moodle review #3: declare external authentication, search and reading metadata.
- Addressed Moodle review #4: move the prefixed fallback redirect helper to locallib.php.
- Addressed Moodle review #5: namespace and autoload the API class; remove global BASE_URL.
- Added offline HTTP/authentication and privacy regression tests.
- Fixed a further Moodle 5.2 regression: the book picker no longer has a hard
  dependency on the removed core/modal_factory. Use ModalCancel.create() on modern
  Moodle with a lazy legacy fallback; rebuilt both shipped AMD bundles.
- Verified book search, selection and saving through the actual Moodle form;
  added two offline modal compatibility cases.
- Require Moodle 3.5.3 and block_biblioclub_ru v0.0.7 (2026101200).
- Disabled automatic Moodle Plugins Directory submission on tag push.
- Review #1 remains pending approval of the dependent block in the Moodle Plugins Directory.

## 2026-09-14

- Added support for the redesigned Biblioclub `uinfo` fingerprint session.
- Replaced the obsolete `PHPSESSID` extraction and cookie forwarding logic.
- Restored signed organisation login, book search, access checks, metadata
  loading, and viewer-link generation against `biblioclub.ru`.
- Enabled TLS certificate verification for Biblioclub API requests.
- Verified installation and end-to-end API calls on Moodle 5.2.2 with PHP 8.4.
