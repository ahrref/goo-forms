# Security

Report a vulnerability privately to the repository owner (GitHub → Security → Report a vulnerability). Please do not open a public issue.

## Design

- **Storage**: form definitions and multi-value answers are JSON. PHP `unserialize()` is never used.
- **Form definition**: rebuilt from an allow-list on every save and every load; unknown keys and field types are dropped.
- **SQL**: prepared statements only; table names are fixed.
- **Output**: every value is escaped where it is printed; the builder renders text, never HTML, from user input.
- **Submissions**: conditional logic and validation are repeated on the server; choice fields accept only their own choices.
- **CSRF**: nonce for logged-in visitors and for every dashboard action; a signed, one-time token for every submission.
- **Uploads**: fixed safe list of extensions (nothing executable or scriptable), real content type must match, random file names, protected folder, downloads only through a permission check — a path is never taken from the request.
- **Email**: site's own sender address; visitor address only as Reply-To; validated addresses; single-line header values; submitted values HTML-escaped in the body.
- **Export**: formula-like cells are neutralised (CSV injection).
- **Abuse**: rate limit per visitor and form (keyed hash, the IP is not stored for this), honeypot, speed check.
- **Privacy**: optional no-IP storage, retention policy, WordPress export/erase tools.
- **No outside connections**, no usage data, no licence checks.

## Known limits

- The upload folder is protected by `.htaccess` / `web.config`. On nginx these files are ignored: add a `location` rule that denies `/wp-content/uploads/goo-forms/`. Files still have unguessable names and non-executable types.
- `tests/run.php` checks the plugin's own rules with stand-ins for WordPress functions; `tests/run.sh` repeats the important ones inside a real WordPress. The builder screen itself (browser UI) has no automated test.
