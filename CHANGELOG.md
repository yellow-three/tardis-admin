# Changelog

All notable changes to this package. The format follows [Keep a Changelog](https://keepachangelog.com/en/1.1.0/) and versions follow [Semantic Versioning](https://semver.org/); before 1.0, a minor version may break things, and [UPGRADE.md](UPGRADE.md) lists what to change. The detailed, phase-by-phase notes are in [RELEASE_NOTES.md](RELEASE_NOTES.md).

## [Unreleased]

## [1.1.0] - 2026-12-27

Nothing was removed and there is no new migration. Some settings and rules that were ignored before now apply: read [UPGRADE.md](UPGRADE.md#from-10-to-11) before upgrading.

### Added
- `has_many` fields have a row editor on the create and edit forms: add, change and remove related records, with the columns listed under the field's `fields`. The BREAD builder lists the fillable columns of the related model by itself, and offers to add them to a field saved without them. Removing a stored record asks first. Until now the form showed only a placeholder text.
- The sign-in page links to the password reset page, which no link led to.
- `FieldValidationRules::attributes()` returns human-readable field labels so validation messages name the field instead of `form.name`.
- `auth.two-factor` now requires every panel user to set up two-factor authentication before using the panel (it never turns the feature off).
- An optional Leaflet map picker under `coordinates` fields, off by default: set `tardis.maps.tiles` (and optionally `attribution`, `center`, `zoom`) to show it, click the map or type in the inputs to keep them in sync, and opt a field out with `"map": false`. Leaflet is served by the package itself, so no external request is made until a tile URL is configured (R77).
- The media edit screen crops raster images interactively: drag a rectangle, move it or resize it from a corner, pick a free, 1:1, 4:3 or 16:9 ratio, and either save the crop as a new file or replace the original (which needs the delete ability). GIF is left out because GD would drop its animation (R75).
- Front-end `image()` / `thumbnail()` helpers (and prefixed `tardis_image()` / `tardis_thumbnail()`) that resolve a stored image path to its disk URL, return a default for empty values, pass absolute/root-relative URLs through, and fall back to the original when a named thumbnail file is missing (R74).
- A `select`, `select_multiple` or `radio` field takes its options from the BREAD model's public `{camelName}List()` method when one exists (Voyager's `statusList()`), replacing the static `options` with an array, a list of values or a `Collection`; the method is resolved once per request, so the form, validation, list/read labels, JSON API and CSV all agree, a field without the method is unchanged, and a throwing or unusable method logs a warning and keeps the static options (R73).
- A formfield type can declare it cannot be translatable (`Formfield::supportsTranslation()`, static): every built-in type whose value is not text (numbers, dates, booleans, uploads, media, relations, `repeater`, …) refuses, so a definition marking such a field `translatable: true` has the key ignored everywhere (form, saving, validation keys, list, API) and reported by `tardis:doctor` and the BREAD builder's review step; a host-registered type inherits the default (allowed) (R72).
- A BREAD field (and a repeater/has_many sub-field) can declare per-rule `validation_messages` (plain string, locale map or translation key) so validation errors show a custom text instead of Laravel's default (R60).
- Two optional field keys clip a long BREAD list cell per field: `strip_tags` (bool) shows the value without HTML tags, entities decoded and whitespace collapsed, and `display_length` (positive int) clips it to that many characters with an ellipsis, the full text staying in the cell's hover `title`. Only the list reads them; the read page, the CSV/XLSX export and the API keep the full value, and the builder's field options drawer edits both (R71).
- The media library passes its listing through enabled `FilterMedia` plugins, so the browser and every media picker can hide, reorder or reshape the files they show (R59).
- BREAD list, read, edit and add screens pass their fields through the new `FilterLayouts` contract (`filterLayout(array $fields, string $slug, string $screen)`); a plugin can reorder entries or remove them, but it cannot add a field or change a field's name or type (R59).
- The Plugins screen shows each plugin's declared dependencies with a visible enabled, disabled or missing status, and `PluginManager::getPluginInfo()` returns them as `['name' => …, 'status' => …]` so code does not have to work it out (R59).
- Rules for the rows of `repeater` and `has_many` fields: each entry in `fields` takes its own `validation`, `validation_add` or `validation_edit`. The panel form and the JSON API apply them, and the form shows the row number next to the error. Rules already written there were ignored until now (R70).
- The menu builder re-orders sidebar items by dragging them by a handle, and places an item under another one by dropping it there, one level deep. A parent list and the arrow buttons do the same without dragging. The choice is stored as `parent` in `storage/tardis/menus.json` (R58).
- The role permission editor lists dashboard widgets under each permission (including widgets hidden by the layout), shows widgets tied to unknown permissions, and notes widgets visible to every role (R61).
- The BREAD builder offers every registered field type (including `image` and plugin types under an Other group), edits choice options, validation rules and extra field settings in the field options drawer, and can open that drawer from step 2.

### Changed
- Fewer database queries per panel request (table checks read once per request, the Users page no longer queries per row, BREAD list reads its computed fields once) and the reserved-slug warning is logged once a day instead of on every request.
- BREAD list relation labels and CSV/XLSX exports resolve related records once per page or chunk instead of once per row (one query per relation, per related class for a morphTo), respecting the related BREAD's browse ability, scope, owner restriction and soft deletes; `tardis:doctor` and the System page read the table list once per report.

### Deprecated
- `Tardis\Formfields\DynamicInput` (and its old name `Tardis\Classes\DynamicInput`) is deprecated: nothing in Tardis uses it, and it is removed in 2.0 with no replacement; constructing it logs a deprecation (R76).

### Security
- Excel export and import are tested with `openspout/openspout` ^5.16.1 (PHP 8.4+), the first release that fixes a memory exhaustion by crafted `.xlsx` files ([GHSA-84qc-g7hh-cwgg](https://github.com/openspout/openspout/security/advisories/GHSA-84qc-g7hh-cwgg)). Applications with 4.x installed should upgrade it, or set `tardis.bread.xlsx` to `false` on PHP 8.3, which has no fixed release.

### Fixed
- Saving a record no longer deletes `has_many` children that someone else added while the form was open; the form reports the conflict. The edit form sends the browser only the key and the declared columns of the children.
- Text typed quickly into `repeater` and `simple_array` rows is no longer lost to a late server answer.
- The sidebar follows changes in the menu builder without a page reload.
- Each panel page has one `<h1>`; the title in the top bar is no longer a second one.
- The password reset form says when the two passwords differ.
- BREAD list pages scroll again: a closed import dialog kept the class that locks page scrolling.
- One menu link with an unknown icon name no longer breaks every panel page. The menu builder refuses such a name, and a stored one shows the default icon.
- Renaming a media file to a name that is taken no longer replaces the other file; renaming and creating a folder show an error instead.
- The header's light/dark button works and shows its icon again.
- Uploading a file type that is not allowed says why, instead of staying on "Uploading". The media info panel follows a rename, closes when its file is deleted, and lies over the list on phones. The list view has buttons for info, rename and delete in place of a menu that was cut off.
- Media, image and file settings open the media library; their browse button did nothing.
- List pages have page numbers and buttons that follow the panel theme (the text was unreadable on dark themes).
- The add permission and add role dialogs show what is wrong with the input, have labels and submit with Enter. The delete button is no longer offered for core permissions, which cannot be deleted.
- Escape closes every dialog. In the crop confirmation it keeps the selection.
- A failed sign-in clears the password and answers in the panel's language.
- Settings: "Copy to clipboard" works, an error names the setting and appears beside it, and Ctrl+S no longer saves settings from other pages after leaving the screen.
- Record form tabs no longer show two active tabs; the System screen shows its "Run checks" button; the activity log shows user names; the theme editor checks the theme name before saving.
- User and profile form errors name the field ("email", not "user form.email"), icon-only buttons have accessible names, and the last English dialog texts are translated.
- The site menu and create table screens fit a phone.
- Cropping a phone photo cut another area than the one selected, or refused it as outside the image: GD ignores the EXIF orientation browsers follow. Crops, thumbnails and resized uploads now come out upright, without needing the `exif` extension.
- The media library links a file to its edit (and crop) screen, which no link led to; the "Tags" box there, which never saved anything, is gone.
- The crop selection follows the image when the window changes size.
- Saving, cropping and deleting on the media edit screen show a message and are written to the activity log.
- The media library, the media edit screen and the media picker field no longer show buttons for actions the user has no permission for (they ended in a 403).
- Image processing no longer raises `imagedestroy()` deprecations on PHP 8.5.
- Requests that arrive together on a fresh install no longer fail with "mkdir(): File exists" while the storage folders are created.
- The BREAD builder shows Browse/Read/Edit/Add ticked for a field whose definition leaves them out; they were on but looked off. Menu dividers are a thin line again and the hidden skip link no longer shows its edge.
- Folder names in the media library's grid are readable on light themes, and the search boxes of Media and Settings show their icon.
- The once-per-request table check looks only at the connection's own database; on a MySQL server shared with another Tardis application it took that application's tables for its own and the panel failed when a migration had not run yet. It also respects the connection's table prefix.
- BREAD field detection now reads casts and database column types (integers, decimals, booleans, enums with options, dates/times, text areas, JSON, enums and BackedEnum casts) and derives required fields from the schema; `tardis:make:bread` shares the rule and no longer maps `image` to `file`. Relationship discovery no longer runs zero-argument model methods with side effects.
- `tardis:make:bread` and builder detection pick the first label column as search key, mark it searchable and enable soft delete for models using SoftDeletes.
- The BREAD list honours the builder's Browse layout map: `visible: false` hides columns (also from eager loads and exports), fields added later use their own browse flag, hidden-ability fields stay hidden and field order applies.
- The BREAD builder's `field_order` and edit tabs are applied: list columns and create/edit forms follow the order, and edit tabs render on both forms in a shared Alpine component with all panels in the DOM and validation errors opening their tab.
- BREAD list and read pages show readable values: option labels for select/radio, translated Yes/No for toggles, app-timezone dates and times, lazy image thumbnails and safe colour swatches; CSV exports still import back unchanged.
- The BREAD read page shows related labels for belongs_to_many, has_many and has_one fields, respecting the related BREAD's scope and browse ability.
- Relation fields added in the builder appear in the read layout, belongs_to fields drop the automatic foreign-key label, and has_many label lookup also tries author, subject and code.
- Hardcoded English labels in the BREAD builder now use the language files.
- BREAD list actions now follow BreadAuthorization with the record passed to per-record policies: New is hidden without `add`, Edit and inline editing without `edit`, View without `read`, and the read page stops offering history restore without edit (no extra query per row).
- The BREAD column filter sits on its own line under the header label with a usable minimum width instead of covering the next column title.
- Remaining English fallbacks in views (BREAD list description, theme preview, media/database types, settings toggle) now come from `lang/` in every locale, and the hardcoded-text test also catches string literals after `??`.
- BREAD list, create, edit and view tabs and top bars show the resource's resolved name (for example Products, Create Product, Edit Product, Product) instead of the generic BREAD/Create/Edit/View titles.
- The settings header actions wrap on a 390px phone and the BREAD builder's slug hint wraps instead of making the page wider.
- Ctrl+S on the settings page shows the success toast only when the save succeeded and otherwise shows the validation error.
- Chart widgets skip crowded x-axis labels when their estimated text width exceeds the step, always keeping the newest label; hover titles still include every label.
- The database editor shows a `timestamp` column as timestamp, maps char/enum/small and medium ints/uuid/tinyint(1) appropriately, keeps untouched saves unchanged and preserves the type when only renaming or changing nullability of an exact type.
- `tardis:doctor` reports an unconfigured `auth:<guard>` in `tardis.api.middleware` when the API is enabled, telling you to install Sanctum or change the middleware list.
- Global search reports exceptions from a broken BREAD to the log while still showing the other results.
- Checking one `belongs_to_many` option on a create form no longer ticks every option or stores id 1; checkbox groups start as lists on create and edit, and a boolean submitted for a relation is ignored.
- Date, datetime and time fields show stored date/timestamp values in their edit controls and normalise create defaults, preserving the value's timezone and non-zero seconds.
- Date-time and time inputs accept a value with seconds, and an inline number input accepts decimals; the browser refused to submit them before.
- A `unique:table,column` rule on an edit form, inline edit, API update or CSV update ignores the record being edited by its key name only when the rule targets the BREAD model's own table; trailing where parameters are kept and an explicit ignore is left untouched.
- A validation rule that requires a parameter but has none no longer crashes saves: a bare `unique` is completed for the BREAD model's table and column, other bare parameter rules are dropped from normal, row and element rules, and `tardis:doctor` warns about them.
- Leaving blank a NOT NULL column with a database default now uses the default on create, reports the missing column instead of hitting SQL on update, and inline edit shows that report as an error toast.
- Validation error messages use each field's resolved label for plain, translatable, element and row sub-fields on create, edit, inline edit, API and CSV.
- A field's `required: true` key now adds the required rule and label star even with an empty validation list, unless an explicit `nullable` wins; toggle/checkbox booleans and password edit keep their exemptions.
- Tags on a column cast to array/json/collection (including encrypted and array-object/collection casts) are stored as a trimmed, unique list without blanks, while the edit form shows both list and string values as comma-separated text.
- The colour field no longer binds an empty value to the browser colour input, so the console warning is gone and an untouched control does not submit a colour.
- The order page no longer renumbers the primary key, timestamps or foreign keys: an unusable order column disables the Order page and its button while the list keeps sorting by it (the builder and the Voyager import keep the configured order column), `tardis:make:bread` uses a real position column or none, and `tardis:doctor` warns about a definition whose order column cannot be ordered by.
- Deleting a record that other records still reference through a restricting foreign key shows a translated message (JSON API: 409) instead of a raw SQL error; a bulk delete still removes nothing when one record is refused.
- Translated values are stored as readable UTF-8 JSON instead of `\u00fc` escapes, so searching a list for Turkish text finds the record; values saved with the old escapes still read, edit and save without being marked changed.
- Settings → auth values were saved but not used; sign-in/sign-out redirects (same-site paths only) and the minimum password length (never below 8) now follow them.
- Settings → admin and media values were saved but not used; the panel title, sidebar brand, icon size and the media upload limits, disk and folder now follow them once changed from the shipped preset (media values can only narrow `config/tardis.php`, so the preset's `svg` is never allowed).
- The Roles page edit button had a broken `wire:click` expression, so the edit dialog never opened and role permissions could not be changed from the panel (broken since 1.0.0); a new test checks every view's Livewire/Alpine expressions for unbalanced brackets.
- Moving between panel pages with `wire:navigate` re-ran the core script, so the theme's system-preference listener and the toast listener piled up (a toast could show several times); the core script now runs once per full page load (R62).
- File assets that a formfield type declares (such as the Leaflet files of a `coordinates` map) now resolve through the `tardis.assets` hash route even in a request where no field was rendered; an unknown hash still returns 404.
- A sidebar item with children of its own still links to its own page: it is listed again as the first entry of its group. Before, the group heading had no link, so the page could only be reached by its address.
- Children the menu builder hides no longer show in the sidebar.

### Documentation
- A guide for hosts that publish Tardis' views and need their own Tailwind classes: a separate small stylesheet built in the host's Vite setup and loaded through `tardis.assets.css`, without a second daisyUI build (R63).

## [1.0.1] - 2026-12-03

### Fixed
- `tardis:import:voyager` maps `multiple_images` to `media_picker` and `multiple_checkbox` to `select_multiple`, imports `markdown_editor` settings as textareas, and reports the array casts those JSON-backed columns need.
- The BREAD list and detail screens no longer crash on a value that is a list (`select_multiple`, `media_picker`, `simple_array`, `repeater`); it is shown as comma-separated text.
- Deprecation notices, docblocks and `UPGRADE.md` said the pre-0.2 class, command and config names would be removed in 0.3. They shipped in 1.0, so they keep working until 2.0 and the notices now say so (#90).

## [1.0.0] - 2026-11-26

First stable release. Everything since 0.1.0:

### Added
- Relation fields `belongs_to` and `has_one`; the builder's Relationships tab adds a detected relation to the form.
- `image` field type with resizing and thumbnails; media screen thumbnails.
- Site menus with `menu()`, `setting()` and `<x-tardis::site-menu>` for the host's pages.
- User accounts on the Users screen and a profile page.
- Order page for BREADs with an order column; help text, placeholder and default in the builder.
- `tardis:import:voyager` to import a Voyager 1.x installation.
- `tardis:install --demo` / `tardis:demo` sample content.
- `tardis:doctor` and the builder warn about fields whose column is gone.
- Customization and Voyager migration guides.
- PHPStan (Larastan) in CI, and test runs on MySQL and PostgreSQL.
- CSV and, with the optional `openspout/openspout` package, Excel (.xlsx) export and import on BREAD lists; "select all matching" for bulk actions (R46).
- Record history with undo, and a warning when someone else saved the record while it was being edited (R47).
- Own-records-only BREADs (`owner_column`) and fields behind an ability (R48).
- TOTP two-factor sign-in, a session list with "sign out other sessions", and signing in as another user (R49).
- A full audit log of administrator changes with retention and `tardis:activity:prune` (R50).
- A database state store (`TARDIS_STATE_DRIVER=database`) and `tardis:state:copy` (R51).
- The Database screen writes migration files for its schema changes (R52).
- A JSON API generated from the BREAD definitions (`TARDIS_API=true`) (R53).
- A command palette (Ctrl+K), a notification centre with a `tardis` notification channel, a chart widget contract, German, French, Spanish and Arabic with right-to-left layout (R54).
- Saved list views, inline editing, a duplicate action, media usage tracking and SVG cleaning on upload (R55).
- The sign-in pages follow the visitor's language and carry a language switcher.

### Changed
- Classes moved to their domain folders (`Tardis\TardisManager`, `Tardis\Menu\MenuManager`, …), generator commands renamed to `tardis:make:*`, builder routes renamed to `tardis.builder.*`; old class and command names keep working until 0.3.
- One config root (`tardis.media.*`, `tardis.icons.*`); the activity log table is `tardis_activity_logs`.
- Livewire components live in `resources/views/livewire/`; `tardis-views` publishes only overridable views.

### Fixed
- Security and robustness fixes of phases 9 and 10, the theme engine of phase 10b and the service provider of phase 10c; see RELEASE_NOTES.md.
- A field hidden by its ability can no longer be searched, column-searched or sorted on, in the panel or the JSON API.
- Livewire updates on the sign-in pages keep the chosen language.
- The user foreign key upgrade migration drops SQLite keys by columns, keeping rows and columns intact.
- JSON API requests without an `Accept` header stay JSON (401 instead of a redirect or a missing login route).
- The import dialog says "Import CSV or Excel" and explains `.xlsx` when Excel support is available.
- SVG cleaning checks unprefixed attribute names and removes external `<use>`, `<image>` and `<feImage>` references.

### Security
- Two-factor sign-in could be skipped when a custom authentication plugin used its own guard.
- A media file name containing a quote could run script on the media screen (stored XSS); values in Livewire/Alpine expressions are now passed with `@js()`.
- A user with only "manage bread" could expose another model (for example the user model) under a policy key they already held.
- Named filters, `belongs_to_many` writes, `has_many` child rows and relation labels in lists and exports now respect field abilities, the related BREAD's restrictions and the declared child fields.
- The owner restriction no longer switches off for a panel user that is not an Eloquent model.
- The media picker checks "browse media" in every action; SVG uploads lose `<style>` and `xml:base`; XLSX cells are always text; password reset links use `app.url` instead of the request's Host header; an unknown BREAD icon no longer breaks every panel page.
- Panel pages, Livewire updates and the JSON API send `X-Frame-Options`, `Content-Security-Policy: frame-ancestors 'self'`, `X-Content-Type-Options` and `Referrer-Policy` (configurable in `tardis.security.headers`).
- The language switch no longer redirects to another site through the `Referer` header; notification and menu links refuse `/\host` and other tricks when stored and when shown.
- The activity log replaces passwords, tokens, secrets and recovery codes with `[redacted]`, whatever the model declares (extend the list with `tardis.activity_log.redact`).
- Generated model files accept only PHP identifiers for table, column, namespace and class names, and `tardis:make:model --path` must stay inside the application.
- A user manager who is not a super administrator can no longer read or change a super administrator's roles, edit the super-admin role or delete the core permissions.

## [0.1.0]

First pre-release. See RELEASE_NOTES.md.
