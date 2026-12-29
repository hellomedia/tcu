# Status pack changelog

Newest first. One line per change to the pack: date, project it was made in, what changed, and
whether the other projects need to do something when they update (new parameter, migration...).

- 2026-12-29 (kotmarket) `/_check/opcache` always shows the current hit rate, passing or failing: `curl -s <site>/_check/opcache | grep
  "hit rate"` reads php-fpm's from the command line. New optional `InfoCheckInterface` for checks with a measure to show.
  Nothing to do.
- 2026-12-29 (guabao) `/_check/opcache`: the lowest hit rate accepted is configurable (`opcache_min_hit_rate`, default 95 as
  before), and not checked in the first 10 minutes after php-fpm starts or the cache is reset: it failed at each deploy.
  Nothing to do; lower it on a site with few visitors.
- 2026-12-29 (guabao) The manual checks (`/_check/sentry`, `/_check/oom`, `/_check/messenger/email` and `error`) need
  `ROLE_MANUAL_CHECKS`: anyone could send emails and use Sentry quota with them. SecurityBundle becomes required. **To
  adopt**: give the role to your user (or through `role_hierarchy`), otherwise these pages refuse you. The monitored
  checks stay public.
- 2026-12-29 (guabao) Realpath cache page: no longer needs `_convertToBytes()` from the project's Chart pack (it crashed
  without it), uses `IniValue::toBytes()`, itself now php's `ini_parse_quantity()`. Nothing to do.
- 2026-12-28 (kotmarket) The failing page also shows for any other error on a `/_check/*` url, with a generic text (idea from
  hellokot): `/_check/crons`, or a check opened while logged in, with the database down. Nothing to do.
- 2026-12-28 (kotmarket) A failing `/_check/{group}` shows a page listing the issues instead of the site's error
  page (idea from hellokot), with either Sentry setup: the exception is still thrown, `CheckFailedListener` renders
  it. New `Check\Issue` keeps exception messages and server paths off that public page. **To check**: a project
  check in `src/` that puts `$e->getMessage()` in its text now shows it publicly, return an `Issue` instead.
- 2026-12-24 (kotmarket) New `/_check/crons` and controlroom Status > Crons page, ported from hellokot (commit
  f2e7775): failed or late cron jobs, listed in the new optional `cron_jobs` (README "Cron jobs"). Differences
  with hellokot: no `site` column, schedule in the config instead of a `CronSchedule` class, dates with time zone. **To
  adopt**: with doctrine ORM, a migration for the `cron_run` table (even without `cron_jobs`); with cron
  jobs, `cron_jobs` (per track, `when@prod` / `when@staging`) + a dashboard link to the page.
- 2026-12-22 (tcu) New optional `test_email.template`: the test email uses the project's own HTML template, to test its
  layout too. Nothing to do in the other projects: without it, plain text as before.
- 2026-12-22 (tcu) `OpCacheStatus::getScriptStatusRows()`: `$dirs` initialised, it was undefined when OPcache has no
  cached script (fix tcu had made before adopting the shared pack). Nothing to do in the other projects.
- 2026-11-28 (kotmarket) Shared pack: generic `/_check/{group}` endpoints made of tagged checks
  (`CheckInterface`); the pack is a bundle (`PackStatusBundle`: validated `pack_status:` config in
  `config/packages/pack_status.yaml`, services, `@PackStatus` templates, entity; `pack_` prefix
  everywhere, see README "Naming"); project checks in `src/`.
  Merged from kotmarket's Status pack and hellokot's `App\Controller\Check` (HEIC, extensions,
  max_file_uploads via `php_ini`). New: `/_check/database` (connection, slots, PostGIS,
  queue writes), one Sentry issue per group. No dependency on `App\` any more (BaseController,
  BaseMailer, message priority interfaces). Command renamed `app:test:email` -> `pack:status:test-email`.
  **To adopt**: follow README "Install in a project".
