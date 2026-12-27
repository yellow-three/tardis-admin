# Example BREAD Definition

A BREAD definition is a JSON file, `storage/tardis/bread/{slug}.json` (directory configurable with `tardis.bread.path`). The BREAD screens (`/admin/{slug}`, `/create`, `/{id}`, `/{id}/edit`) are rendered from it. Slugs may contain letters, digits, `-` and `_` only.

## Generate from a model

```bash
php artisan tardis:make:bread "App\Models\Post"
```

This writes `storage/tardis/bread/posts.json` with the fields detected from the model's `$fillable` list; a column that is `NOT NULL` in the schema becomes `required`. Pass a second argument to choose the slug: `tardis:make:bread "App\Models\Post" articles`.

You can also build and edit definitions in the browser at `/admin/bread` (BREAD builder). Every save keeps a timestamped backup and the manage screen can restore one.

## Or write it by hand

`storage/tardis/bread/posts.json`:

```json
{
    "slug": "posts",
    "model": "App\\Models\\Post",
    "name": "Post",
    "name_plural": "Posts",
    "order_column": "created_at",
    "order_direction": "desc",
    "search_key": "title",
    "fields": [
        {
            "name": "title",
            "type": "text",
            "label": "Title",
            "browse": true, "read": true, "edit": true, "add": true,
            "validation": ["required", "string", "max:255"]
        },
        {
            "name": "slug",
            "type": "slug",
            "label": "Slug",
            "browse": true, "read": true, "edit": true, "add": true,
            "validation": ["required", "max:255", "unique:posts,slug"]
        },
        {
            "name": "content",
            "type": "textarea",
            "label": "Content",
            "browse": false, "read": true, "edit": true, "add": true,
            "validation": ["required"]
        },
        {
            "name": "published_at",
            "type": "datetime",
            "label": "Published At",
            "browse": true, "read": true, "edit": true, "add": true,
            "validation": ["nullable", "date"]
        }
    ]
}
```

Notes:

- `fields[].type` must be a type registered in `FormfieldManager`: the built-in `text`, `number`, `select`, `toggle`, `date`, `datetime`, `time`, `textarea`, `password`, `file`, `image`, `checkbox`, `radio`, `slider`, `slug`, `tags`, `markdown`, `code_editor`, `belongs_to`, `has_one`, `belongs_to_many`, `has_many`, plus anything a host registers with `registerType()`. Any other value is rejected when the definition is loaded or saved.
- Optional definition keys: `components` (`{"browse": "acme::pages.post-list"}` replaces a page's Livewire component), `policy` (ability word, default the slug) and `scope` (model scope applied to listings and every record lookup).
- Slugs reserved for built-in screens (`settings`, `users`, `bread`, `media`, `database`, `plugins`, `login`, …) cannot be used.
- `validation` is a list of Laravel rules. A field without `required` is treated as nullable, so its other rules only apply when it has a value. Rules containing `|` (for example `regex:/^(a|b)$/`) are safe in the list form.
- `validation_messages` maps a rule name (`required`, `max`, `unique`, …) to a custom message: a plain string, a locale map, or a translation key. Laravel placeholders like `:max` and `:attribute` still work.

  ```json
  {
    "name": "title",
    "type": "text",
    "validation": ["required", "max:120"],
    "validation_messages": {
      "required": "Every post needs a title.",
      "max": { "en": "Keep the title under :max characters.", "tr": "Başlık :max karakteri geçmesin." }
    }
  }
  ```
- `element_validation` is a list of rules for each item of a list value (`simple_array`, `tags`, `select_multiple`): `"element_validation": ["email"]`.
- `select`, `select_multiple` and `radio` take their choices from `options` (`value => label`). If the BREAD's model defines a public `{camelName}List()` method, it is called on a model instance and its return value replaces `options`: an array `value => label`, a list of values (each value is both key and label) or a `Collection`. Field `post_status` looks for `postStatusList()`. Labels may be translation keys or locale maps. The form, the validation (`in`), the list/read labels, the JSON API and the CSV all use that one list; a method that throws or returns something unusable logs a warning and leaves the static `options` in place. A field without the method behaves exactly as before.

  ```php
  // app/Models/Post.php
  public function statusList(): array
  {
      return [
          'draft' => 'Draft',
          'published' => 'Published',
      ];
  }
  ```
- `has_many` is edited as rows on the form: list the related model's columns under `fields` (`text`, `number`, `textarea` or `select`), for example `"fields": [{"name": "author", "label": "Author"}, {"name": "rating", "type": "number"}]`. The BREAD builder fills them in when you add the relation to the form; edit the list to leave some out. Only those columns are shown and written. Removing a stored row asks first, and deletes its record when the form is saved. Without `fields` the form shows a note and leaves the related records alone.
- `repeater` and `has_many` check each row: give an entry in `fields` its own `validation` (or `validation_add` / `validation_edit`), for example `{"name": "url", "validation": ["required", "url"]}`. A blank `repeater` row is dropped when saving, so `required` only counts in a row where another sub-field is filled; in `has_many` it counts in every row.
- `image` takes the file field's keys (`disk`, `directory`, `mimes`, `max_size`) plus `resize` (`{"width": 1600, "height": null}`, fitted, never enlarged), `quality` (1–100, default 90) and `thumbnails` (`[{"name": "small", "width": 300, "height": 300, "crop": true}]`, stored next to the image as `photo-small.jpg`). Processing uses PHP's GD extension; without it the original is stored and no thumbnails are made.
- `coordinates` stores one `"lat,lng"` column and is edited as two number inputs. When `tardis.maps.tiles` is set, an optional Leaflet map appears under them: click it to write both inputs, or type valid latitude/longitude values to move the marker. It is off while `tardis.maps.tiles` is null (the default, so no external request), the package serves Leaflet itself, `tardis.maps.attribution` / `center` / `zoom` configure the rest, and a field opts out with `"map": false`.

- `order_column` sorts the list; with it set, the list offers an **Order** page (`/admin/{slug}/order`, needs `edit {slug}`) where records are dragged into order and saved as positions 1, 2, 3… in that column. `order_display_column` names the column shown for each record there (default: `search_key`).
- Field `help` (or Voyager's `description`) is shown under the control, `placeholder` inside it, and `default` fills the create form. `timestamp` is accepted as a type name and becomes `datetime`.
- `browse` / `read` / `edit` / `add` choose where a field appears; each defaults to `true`.
- `strip_tags` and `display_length` shape only the list cell: `"strip_tags": true` shows the value without HTML tags (entities decoded, whitespace collapsed) and `"display_length": 80` clips it to at most 80 characters with a `…`, for example `{"name": "body", "type": "rich_text", "strip_tags": true, "display_length": 80}`. A clipped cell keeps the full text in its hover `title`; the read page, the CSV/XLSX export and the API keep the full stored value, and an invalid `display_length` (0, negative, not a number) is ignored.
- Relation fields use `relation` (the Eloquent relation name), `model` (the related model) and `label_column` (the column shown for a related record, default `name`); `translatable: true` stores a locale map (see `tardis.locales`). Only text-like types (`text`, `textarea`, `rich_text`, `markdown`, `slug`, `code_editor`, `select`, `radio`, `tags`, `select_multiple`, `simple_array`) can be translatable; for every other type (numbers, dates, `checkbox`/`toggle`, `password`, `hidden`, `color`, `coordinates`, `slider`, uploads, media, relations, `repeater`) the key is ignored — the field behaves as plain — and `tardis:doctor` reports it.
  - `belongs_to` is named after the foreign key column (`category_id`) and stores the picked record's key; with `relation` set, the listing shows the related label without an extra query per row.
  - `has_one` is named after the relation (`profile`); picking a record sets its foreign key to this record and unlinks the one linked before, so that foreign key column must be nullable.
  - Every picker lists only what the related BREAD would show (its `scope` and the user's `browse` permission), and a submitted key outside that list is not stored.
  - The BREAD builder's *Relationships* tab adds a detected relationship to the form; the definition no longer keeps a separate `relationships` list.

## Reading definitions

```php
use Tardis\Bread\BreadManager;

app(BreadManager::class)->find('posts'); // ?BreadDefinition
app(BreadManager::class)->all();         // Collection of BreadDefinition
```

## Legacy PHP definitions

`config/bread/{slug}.php` files from earlier versions are no longer read at runtime. Convert them with `php artisan tardis:bread:import-legacy` (see the README).

## Permissions

Each page asks the enabled `AuthorizationPlugin` for `"{action} {slug}"` — `browse posts`, `read posts`, `add posts`, `edit posts`, `delete posts`. With no authorization plugin enabled every logged-in user is allowed; see README → Authentication and authorization.
