# Status pack changelog

Newest first. One line per change to the pack: date, project it was made in, what changed, and
whether the other projects need to do something when they update (new parameter, migration...).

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
