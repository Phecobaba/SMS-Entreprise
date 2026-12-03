# Oakfield release steps

Use these steps from the cPanel Terminal after a release has been pushed to
GitHub. Do not upload `.env`, a database file, logs, browser profiles or QA
artifacts.

## This release

This release contains R2.5, R2.5b, R2.5c and R2.6. It includes one additive
migration:

- `2026_12_03_000100_create_staff_imports.php` creates the tenant-scoped,
  short-lived staging records used by the Admin-only bulk staff `.xlsx`
  preview and atomic apply flow. It does not alter existing staff accounts.

Back up the production database, then run the migration command in step 6.

## Update the server

1. Back up the production database in cPanel before any release that lists a
   migration.
2. Open cPanel Terminal and enter the project folder:

   ```bash
   cd /home/wealjtfh/oakfield.wokes.org.ng
   ```

3. Pull the existing branch:

   ```bash
   git pull --ff-only origin main
   ```

4. Install locked production PHP dependencies:

   ```bash
   /opt/alt/php82/usr/bin/php /usr/local/bin/composer install --no-dev --optimize-autoloader
   ```

   If that Composer path is unavailable, use the server's working `composer`
   command with the same arguments.
5. `public/build` is ignored by Git. Upload the matching local `public/build`
   folder so that `public/build/manifest.json` and every hashed asset are from
   this release.
6. Only when a release section above lists migrations, run:

   ```bash
   /opt/alt/php82/usr/bin/php artisan migrate --force
   ```

7. Clear Laravel caches before generating the comparison manifest:

   ```bash
   /opt/alt/php82/usr/bin/php artisan optimize:clear
   ```

## Prove the server files match

From the project folder, generate the server manifest:

```bash
/opt/alt/php82/usr/bin/php tools/release-manifest.php
```

Download `release-manifest.txt` through cPanel File Manager. On the local
computer, place it somewhere outside the project and compare it with the local
manifest:

```powershell
php tools/compare-manifests.php release-manifest.txt C:\path\to\server-release-manifest.txt
```

The final line must be `IDENTICAL`. If it is `DIFFERENT`, do not assume the
deployment is complete: use the listed paths to replace missing or stale
files, regenerate the server manifest and compare again.

After the manifests are identical, rebuild Laravel's production caches:

```bash
/opt/alt/php82/usr/bin/php artisan optimize
```

The manifest contains file paths and SHA-256 hashes only. It does not read
`.env`, storage, databases, logs, uploaded files, dependencies, tests or docs.
