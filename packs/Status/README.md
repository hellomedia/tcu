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
| `/_check/opcache` | enabled, settings, not full, hit rate (after 10 minutes; always shown on the page), preload | yes |
| `/_check/database` | connection (blocking), connection slots < 80%, PostGIS, writes to every doctrine queue | yes |
| `/_check/messenger/consumer` | a test message is handled by a worker within 10 s | yes |
| `/_check/crons` | every job of `cron_jobs` succeeded at its last run, recently enough (see "Cron jobs") | yes, with `cron_jobs` |
| `/_check/{group}` | a project's own group (see "Project checks") | if useful |
| `/_check/messenger/email` (role) | queues a real test email (`pack_status.test_email`), in the project's email layout with `template` | no, by hand |
| `/_check/messenger/error` (role) | queues a message that fails (retries, failed queue, Sentry) | no, by hand |
| `/_check/sentry` (role) | logs an error and throws, to see both reach Sentry | no, by hand |
| `/_check/oom` (role) | memory exhaustion, once its loop is uncommented | no, by hand |

200 (`@PackStatus/ok.html.twig`) when everything works; 500 (`@PackStatus/failing.html.twig`) listing every issue;
404 for a group without checks. The page is public: it shows the texts we wrote, while exception messages and server
paths (`Check\Issue`) only go to the logs and Sentry, with the `CheckFailedException` (one Sentry issue per group,
through a fingerprint). The exception is thrown, and `CheckFailedListener` renders the page once Sentry's listener and
Symfony's logger have seen it: it works with both Sentry setups, its own handler or Monolog.
Any other error on a `/_check/*` url (404 and the like excepted) gets the same page, with a generic text: the database can
be down before the check runs. `/_check/crons`
renders its 500 without throwing: a job can stay in trouble for a day, each ping would be a Sentry event.

**Manual checks** (marked "role") need `ROLE_MANUAL_CHECKS` (`#[IsGranted]` on their controllers): each visit sends
an email or uses Sentry quota. No role implies it: give it to a user, or add it to a role in the project's
`role_hierarchy`. They answer on every host, but only let you in on one where you can log in: with a
public site without accounts (guabao), use the controlroom's host. SecurityBundle is required, the container
does not compile without it (`#[IsGranted]` would be silently ignored).

## Per-project features

| Feature | How it is enabled |
|---|---|
| Database checks | doctrine/dbal installed |
| PostGIS | detected: runs wherever the `postgis` extension is declared in the database (`pg_extension`). That row survives the library being removed from the server, which is the failure this check exists for |
| Queue writes | detected: every doctrine transport of the messenger config (none when dev runs `sync://`). ATTN: they must use the default connection (`doctrine://default`), the check's rolled-back transaction relies on it |
| Messenger (consumer check, test email/error, `pack:status:test-email`) | messenger + doctrine ORM + mailer installed; `messenger_transport` and `test_email` then required |
| Cron jobs | `cron_jobs` lists them; needs doctrine/dbal on PostgreSQL. Without it, `/_check/crons` is a 404 |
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
       opcache_min_hit_rate: 95                   # default; lower for a site with few visitors, 0 to never check it
       opcache_preload: ''                        # default; or '/config/preload.php'
       cron_jobs: { 'app:stats:refresh': 26 }     # optional: the jobs of cron/crontab, see "Cron jobs"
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
   With doctrine ORM: the same goes for the `cron_run` table (`CronRun`), even without `cron_jobs`:
   the entity is mapped with the bundle.
7. Smoke test: exclude the paths that fail by design outside prod
   (`_check/(messenger/consumer|opcache|php|sentry)`), keep `/_check/database`.
8. Manual checks: give `ROLE_MANUAL_CHECKS` to your user (see "Endpoints").
9. Uptime monitor: `/_check/php`, `/_check/opcache`, `/_check/database`,
   `/_check/messenger/consumer`, `/_check/crons` with `cron_jobs` (and any project group).

## Cron jobs

Ported from hellokot (2026-12-24), where four nights of failures went unnoticed in unread emails.

```yaml
pack_status:
    cron_jobs: # mirrors cron/crontab: change both together
        app:stats:refresh: 26 # hours allowed without a success
```

The key is the command's own name, never an alias. The hours are the job's longest normal interval
plus a margin: 2 for an hourly job, 26 daily, 768 (32 days) monthly.

- `Cron\CronRunRecorder` listens to the console events and saves each run's outcome in `cron_run` (one row per
  command, no history). A run with the command's own options or arguments is not recorded: it is not
  the job the cron does.
- `Cron\CronHealthChecker` reports a job whose last run **failed** (exception or non-zero exit code) or that is
  **late**: memory limit, cron daemon stopped, line missing from the server's crontab. A job never
  seen before gets one full interval to run before it counts as late.
- **Night hold**: an issue that appears between 22:00 and 08:00 (Brussels) answers 200 until 08:00.
  `/_check/crons?hold=0` turns that off.
- The errors are on the controlroom's Status > Crons page (`StatusController::crons`, link it from the
  dashboard), never on the public check.
- **Clearing an alert**: fix the cause, run the same command by hand; a success clears it.
- Not seen: a command that skips a bad item and still exits with 0.

Each track has its own database, so its own runs: list live's jobs (`cron/crontab`) under `when@prod`, staging's
(`cron/crontab.staging`) under `when@staging`. A track without a crontab must not list any: every job
would end up late. How the crontabs are installed: Deploy pack README, "Cron jobs".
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
its group depends on implements `BlockingCheckInterface`: when it fails, the group stops there. One with a
measure worth reading even when all is well implements `InfoCheckInterface`: its texts show on the page, 200 or 500
(public: nothing to hide in there).
A check never throws: it catches and returns its issue (one that throws anyway shows as "... crashed").
The page is public: return a plain string when there is nothing to hide, otherwise
`new Issue('invoices cannot be rendered', $exception)`, whose exception only goes to the logs and Sentry.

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
