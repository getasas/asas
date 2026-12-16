# Git hooks

## pre-commit

Runs `pint --test` on staged `backend/*.php` files. Never blocks a commit without PHP files, and only prints a notice if `backend/vendor/bin/pint` is missing. Keep `.githooks/* text eol=lf` in `.gitattributes`.

Disable: `git config --unset core.hooksPath`, or commit once with `--no-verify`.

## First setup

The kit turns the hooks on in the first checkout. A fresh clone needs it once: `git config core.hooksPath .githooks`.
