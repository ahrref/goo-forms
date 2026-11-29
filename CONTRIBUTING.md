# Contributing to Goo Forms

Thank you for helping to improve Goo Forms.

## Before you start

- **Bugs and ideas:** open an issue first, so the approach can be agreed before you write code.
- **Security issues:** do not open a public issue. Follow [SECURITY.md](SECURITY.md).

## Setting up

```bash
git clone https://github.com/ahrref/goo-forms.git
cd goo-forms
npm ci && npm run build
composer install
```

Place the folder in `wp-content/plugins/` of a local WordPress site (6.6+, PHP 8.1+) and activate the plugin.

## Making a change

1. Create a branch from `main`.
2. Keep the change focused: one fix or feature per pull request.
3. Add or update tests for what you changed.
4. Run the checks locally:

```bash
php tests/run.php
bash tests/run.sh
vendor/bin/phpcs
vendor/bin/phpstan analyse
npx wp-scripts lint-js src
npm run build
```

5. Commit the rebuilt `build/` files together with any change under `src/`.
6. Open a pull request that explains what changed and why.

## Rules the code follows

- Every dashboard action checks a capability and a nonce.
- All SQL goes through `$wpdb->prepare()`.
- Sanitise on input, escape on output.
- Never use `unserialize()` on stored data; use JSON.
- Anything a visitor submits is untrusted, including values of hidden fields and choice fields.
- No new outside connections and no usage tracking.
- All user-facing strings are translatable (text domain `goo-forms`); add the Arabic translation to `languages/goo-forms-ar.l10n.php`.
- Prefix every global with `goo_` / `Goo_` / `GOO_FORMS_`.

## Releases

Maintainers bump the version in `goo-forms.php`, `package.json` and `CHANGELOG.md`. When that reaches `main` and CI passes, the release is published automatically.

## License

By contributing you agree that your contribution is licensed under the GPL-2.0-or-later.
