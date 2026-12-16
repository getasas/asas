# ci-gitlab

backend/.gitlab-ci.yml: Pint, composer audit and the test suite on sqlite, on merge requests and on the two deploy branches. It never deploys.

Kind: `tool`. Leave it out with `--without ci-gitlab` (or `without` in a plan).

Needs: `git-core`.
