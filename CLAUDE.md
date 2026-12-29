# CLAUDE.md

Project rules are in AGENTS.md, which Claude Code loads on its own. This file only holds what is
specific to running Claude in this project's dev container.

- Cross-project preferences live in `/home/node/shared/CLAUDE.md` (host `../claude-shared`), linked
  as `~/.claude/CLAUDE.md` by `docker/claude/entrypoint.sh`; see `/home/node/shared/README.md`.

- Composer works in this container (`php composer.phar ...`): Packagist is allowed by the firewall since 2026-12-29. Review
  the recipe changes after a `require` or `update`. If it times out, `sudo /usr/local/bin/init-firewall.sh` reads the
  addresses again (`docker/claude/init-firewall.sh`).
- Never experiment on the dev database: the user works with its data. Prefer `php bin/phpunit`
  (its own `tcu_test` database) to check pages; for anything else, use a throwaway copy
  (`CREATE DATABASE <name> TEMPLATE tcu`) and drop it afterwards.
