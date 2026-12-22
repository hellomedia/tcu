# Status pack

Monitoring endpoints (`/_check/*`, pinged by the uptime monitor, reported to Sentry) and the
controlroom status pages (OPcache and realpath cache charts, phpinfo).

Shared by Nicolas's Symfony projects (kotmarket, brochure, guabao, manifest, tcu; not hellokot,
which keeps its own `App\Controller\Check`). **The pack is identical in every project**: what
differs per project lives in the project's `config/packages/pack_status.yaml` and its own checks in
`src/`, never in `packs/Status/`. Reference copy and sync rules: see "Sharing" below.

## Endpoints

| URL | What | Uptime monitor |
|---|---|---|
| `/_check/php` | php.ini values, extensions, realpath cache room, HEIC decoding | yes |
| `/_check/opcache` | enabled, settings, not full, hit rate > 95, preload | yes |
| `/_check/database` | connection (blocking), connection slots < 80%, PostGIS, writes to every doctrine queue | yes |
| `/_check/messenger/consumer` | a test message is handled by a worker within 10 s | yes |
| `/_check/{group}` | a project's own group (see "Project checks") | if useful |
| `/_check/messenger/email` | queues a real test email (`pack_status.test_email`), in the project's email layout with `template` | no, by hand |
| `/_check/messenger/error` | queues a message that fails (retries, failed queue, Sentry) | no, by hand |
| `/_check/sentry` | logs an error and throws, to see both reach Sentry | no, by hand |
| `/_check/oom` | memory exhaustion, once its loop is uncommented | no, by hand |

200 (`@PackStatus/ok.html.twig`) when everything works; 500 `CheckFailedException` listing every issue
(one Sentry issue per group, through a fingerprint); 404 for a group without checks.

## Per-project features

| Feature | How it is enabled |
|---|---|
| Database checks | doctrine/dbal installed |
| PostGIS | detected: runs wherever the `postgis` extension is declared in the database (`pg_extension`). That row survives the library being removed from the server, which is the failure this check exists for |
| Queue writes | detected: every doctrine transport of the messenger config (none when dev runs `sync://`). ATTN: they must use the default connection (`doctrine://default`), the check's rolled-back transaction relies on it |
| Messenger (consumer check, test email/error, `pack:status:test-email`) | messenger + doctrine ORM + mailer installed; `messenger_transport` and `test_email` then required |
| HEIC | `heic: true` (upload forms accept HEIC, converted by imagick) |
| Controlroom pages | EasyAdmin and the Chart pack (`Pack\Chart`) installed; link them from the dashboard |
| Anything else | a project check, see below |

## Install in a project

The pack is a bundle (`PackStatusBundle`): it registers its services, its templates (`@PackStatus`) and,
with doctrine's `auto_mapping`, its entity. https://symfony.com/doc/current/bundles/configuration.html

**Naming**: everything the pack shares a namespace with carries the `pack_` prefix, as every pack
should: bundle `PackStatusBundle`, config key `pack_status`, templates `@PackStatus`, parameters and
tag `pack_status.*`, commands `pack:status:*`. Unprefixed, a Security pack would collide with
Symfony's SecurityBundle (`security:` config, `@Security` templates, `security:*` commands), and
two bundles with the same config key override each other silently. Route names (`php_check`,
`database_check`...) predate the rule and stay, for the uptime monitor and existing links.

1. Copy `packs/Status/` from the reference copy (`~/projects/claude-shared/packs/Status`, mounted
   at `/home/node/shared/packs/Status` in the Claude containers). `composer.json` must autoload
   `"Pack\\": "packs/"`.
2. `config/bundles.php`: `Pack\Status\PackStatusBundle::class => ['all' => true],`
3. `config/services.yaml`: if the project loads `packs/` as a resource, exclude the pack (the
   bundle registers it, with its own defaults):
   ```yaml
   Pack\:
       resource: '../packs/'
       exclude:
           - '../packs/Status/'
   ```
4. `config/routes.yaml` (no locale prefix):
   ```yaml
   status:
       resource: '../packs/Status/config/routes.php'
   ```
5. `config/packages/pack_status.yaml`, validated (`bin/console config:dump-reference pack_status` lists every
   key; a typo fails with "Did you mean...?"). Kotmarket's is a commented example.
   ```yaml
   pack_status:
       php_ini: { upload_max_filesize: 50M, memory_limit: 256M, date.timezone: Europe/Brussels, realpath_cache_size: 4M, realpath_cache_ttl: 600 }
       php_extensions: [ctype, intl, pdo_pgsql]   # names as `php -m` prints them
       heic: false                                # default
       opcache_ini: { opcache.memory_consumption: 256, opcache.validate_timestamps: false }
       opcache_preload: ''                        # default; or '/config/preload.php'
       # required with messenger:
       messenger_transport: async                 # the transport the test messages go through
       test_email: { from: 'postmaster@example.com', to: 'dev@example.com' }
       # optional in test_email, `template: 'email/test.html.twig'`: the project's own HTML template, so the test
       # email also shows its layout. Default: the pack's plain text
   ```
   The template is rendered in the worker, with `content` (the subject) as only variable: it cannot use what the
   project's own mailer adds to its emails (`siteName`...).
6. With messenger: a migration creates the `test_message_log` table (`TestMessageLog`; without
   doctrine `auto_mapping`, map the bundle: `mappings: { PackStatusBundle: ~ }`).
7. Smoke test: exclude the paths that fail by design outside prod
   (`_check/(messenger/consumer|opcache|php|sentry)`), keep `/_check/database`.
8. Uptime monitor: `/_check/php`, `/_check/opcache`, `/_check/database`,
   `/_check/messenger/consumer` (and any project group).

## Project checks

A class in the project's `src/` implementing `Pack\Status\Check\CheckInterface` is picked up on its
own (autoconfigured tag), no config:

```php
namespace App\Check;

use Pack\Status\Check\CheckInterface;

final class PdfRendererCheck implements CheckInterface
{
    public static function getGroup(): string
    {
        return 'php'; // joins /_check/php; a new name opens /_check/<name>
    }

    public function run(): array
    {
        return is_executable('/usr/local/bin/wkhtmltopdf') ? [] : ['wkhtmltopdf not installed, invoices cannot be rendered'];
    }
}
```

Checks run in tag priority order (`#[AsTaggedItem(priority: 100)]` runs first). One the rest of
its group depends on implements `BlockingCheckInterface`: when it fails, the group stops there.
A check never throws: it catches and returns its issue, so one failure does not hide the others.

## Sharing

The reference copy is `~/projects/claude-shared/packs/Status` (host), mounted at
`/home/node/shared/packs/Status` in every Claude container except hellokot's. Each project commits
its own copy of `packs/Status/` (deploys and the php containers do not see the shared folder).

- **Before changing the pack** in a project: `diff -ru /home/node/shared/packs/Status packs/Status`.
  Bring the project up to date with the reference first.
- **Project-specific?** Then it does not go in the pack: a parameter in `pack_status.yaml` if the pack
  already has the knob, otherwise a check in `src/`. A new knob or a fix useful everywhere goes in
  the pack.
- **After changing the pack**: copy it to the reference (`rm -rf /home/node/shared/packs/Status &&
  cp -a packs/Status /home/node/shared/packs/`; no rsync in the containers), add a line to `CHANGELOG.md` (date, project, what, whether the
  other projects need a config change), commit in the project.
- **Updating a project from the reference**: read `CHANGELOG.md` since the project's last sync,
  copy, adapt `pack_status.yaml` if a new parameter appeared, run the checks.
