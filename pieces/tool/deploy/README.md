# deploy

gitship/deploy.sh, copied once to the server (pull, production check, composer, migrate, restart workers, health check) and .docs/DEPLOYMENT.md.

Kind: `tool`. Leave it out with `--without deploy` (or `without` in a plan).

Needs: `git-core`, `docs-core`.
