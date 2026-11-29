# Goo Forms

[![CI](https://github.com/ahrref/goo-forms/actions/workflows/ci.yml/badge.svg)](https://github.com/ahrref/goo-forms/actions/workflows/ci.yml)
![WordPress 6.6+](https://img.shields.io/badge/WordPress-6.6%2B-21759b)
![PHP 8.1+](https://img.shields.io/badge/PHP-8.1%2B-777bb4)
![License: GPL v2 or later](https://img.shields.io/badge/License-GPL%20v2%2B-blue)

A security-first form builder for WordPress. Build forms with a drag-and-drop editor, show or hide fields with conditional logic, collect and manage entries, send email notifications, and export your data — with no external services and no tracking.

Goo Forms is an independent project written from scratch. It stores everything in its own tables, in plain JSON, and re-validates every submission on the server.

## Features

**Form builder**
- Drag-and-drop builder (React) with live field settings
- 13 field types: single line text, paragraph, email, phone, number, drop-down, radio buttons, checkboxes, date, file upload, hidden, text block, page break
- Multi-page forms with a progress indicator
- Conditional logic on fields, the submit button, notifications and confirmations
- Shortcode `[goo_form id="1"]` and a **Goo Form** editor block

**Entries**
- Entry list with search, read / unread, stars, spam and trash
- Export to CSV and Excel (`.xlsx`)
- Uploaded files are downloadable only by authorised users

**Notifications and confirmations**
- Multiple notifications per form, with fixed recipients or rule-based routing
- Merge tags: `{all_fields}` `{field:ID}` `{form_title}` `{form_id}` `{entry_id}` `{date}` `{site_name}` `{admin_email}`
- Confirmations: message, page on the site, or redirect — each optionally conditional

**Restrictions and privacy**
- Entry limits (total or per day / week / month / year), scheduling, logged-in users only
- Optional "do not store IP address", per-form retention policy
- Integrates with the WordPress personal data export and erase tools

**For developers**
- REST API with capability-based permissions
- Hooks and filters, and a one-class API for custom field types
- English and Arabic included, full RTL support, translation-ready

## Security by design

| Area | Approach |
|---|---|
| Storage | JSON only — PHP `unserialize()` is never used |
| Form definitions | Rebuilt from an allow-list on every save and load; unknown keys and field types are dropped |
| Database | Prepared statements only |
| Output | Escaped at the point of output; the builder renders user input as text, never as HTML |
| Submissions | Conditional logic and validation are repeated on the server; choice fields accept only their own choices |
| CSRF and replay | Nonce for logged-in users and dashboard actions; a signed, single-use token for every submission; Post/Redirect/Get |
| Uploads | Fixed safe list of extensions, real content type must match, random file names, protected folder, permission-checked downloads |
| Email | Site's own sender address; the visitor's address is only ever a Reply-To; single-line header values |
| Export | Formula-like cells are neutralised (CSV injection) |
| Abuse | Per-visitor rate limit, honeypot, minimum fill time |

See [SECURITY.md](SECURITY.md) for details, known limits and how to report a vulnerability.

## Requirements

- WordPress 6.6 or later
- PHP 8.1 or later

## Installation

1. Download `goo-forms.zip` from the [latest release](https://github.com/ahrref/goo-forms/releases/latest).
2. In WordPress, go to **Plugins → Add New → Upload Plugin**, upload the file and activate it.
3. Go to **Goo Forms → New form**, build your form and save it.
4. Add it to a page with the shortcode `[goo_form id="1"]` or the **Goo Form** block.

## Development

```bash
git clone https://github.com/ahrref/goo-forms.git
cd goo-forms
npm ci
npm run build      # builds the form builder and the editor block into build/
npm run start      # rebuilds on change
```

Link or copy the folder into `wp-content/plugins/` of a local WordPress site and activate the plugin.

### Tests and checks

```bash
php tests/run.php            # the plugin's own rules, no WordPress needed
bash tests/run.sh            # throw-away WordPress (SQLite): database, REST, real HTTP submissions, uploads, uninstall
composer install
vendor/bin/phpcs             # WordPress Coding Standards
vendor/bin/phpstan analyse   # static analysis
npx wp-scripts lint-js src   # JavaScript lint
```

Every push runs all of the above plus a secret scan in GitHub Actions.

### Project layout

```
goo-forms.php              Plugin bootstrap
includes/                  Core: forms, entries, logic, submission, notifications, REST, export, privacy
includes/fields/types/     One class per field type
admin/                     Dashboard screens
src/                       Form builder and editor block (React)
assets/                    Front-end and dashboard CSS / JS
languages/                 Translations
tests/                     Stand-alone and WordPress integration tests
```

## Extending

### Custom field types

A field type is one class that extends `Goo_Field`:

```php
add_action( 'goo_forms_register_fields', function () {
	Goo_Fields::register( new My_Rating_Field() );
} );
```

### Hooks

| Hook | Type | Purpose |
|---|---|---|
| `goo_forms_register_fields` | action | Register custom field types |
| `goo_forms_validation` | filter | Add or change validation errors |
| `goo_forms_is_spam` | filter | Decide whether a submission is spam |
| `goo_forms_after_submission` | action | Run code after an entry is saved |
| `goo_forms_notification` | filter | Change or cancel an email before it is sent |
| `goo_forms_export_max_rows` | filter | Maximum rows per export |
| `goo_forms_json_field_types` | filter | Field types whose value is stored as JSON |

### REST API

Namespace `goo-forms/v1`. Authentication is WordPress's own (cookie and nonce in the dashboard, Application Passwords for external clients).

| Route | Methods | Capability |
|---|---|---|
| `/forms` | `GET`, `POST` | `goo_edit_forms` (`GET` also allows `goo_view_entries`) |
| `/forms/{id}` | `GET`, `PUT`, `PATCH`, `DELETE` | `goo_edit_forms` |
| `/forms/{id}/duplicate` | `POST` | `goo_edit_forms` |
| `/forms/{id}/entries` | `GET` | `goo_view_entries` |
| `/entries/{id}` | `GET` · `PUT`, `PATCH`, `DELETE` | `goo_view_entries` · `goo_edit_entries` |
| `/field-types` | `GET` | `goo_edit_forms` |
| `/token/{id}` | `GET` | Public — returns a fresh form token for cached pages, no data |

### Capabilities

`goo_edit_forms` · `goo_view_entries` · `goo_edit_entries` · `goo_export_entries` · `goo_manage_settings` — granted to administrators on activation.

## Updates

The plugin makes no outside connection and has no licence or activation step. Update it by installing the newer `goo-forms.zip` from the [releases page](https://github.com/ahrref/goo-forms/releases).

## Roadmap

- Compound fields (name, address)
- Signature field
- Email attachments
- Save and continue later
- WooCommerce integration
- Importers from other form plugins

## Contributing

Contributions are welcome. Please read [CONTRIBUTING.md](CONTRIBUTING.md) before opening a pull request, and report security issues privately as described in [SECURITY.md](SECURITY.md).

## License

Goo Forms is free software, released under the [GNU General Public License v2.0 or later](LICENSE.txt).

Copyright © 2026 mero Tec solution service company.
