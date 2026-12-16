# ci-github

GitHub Actions for the API: Pint in test mode, `composer audit --locked` and the test suite on sqlite. It runs on every pull request and on every push to the two deploy branches. It never deploys.

Kind: `tool`. It replaces `ci-gitlab`: the two conflict, so choose it with `--module ci-github --without ci-gitlab` (or `modules` and `without` in a plan). It is in no workspace preset.

Needs: `git-core` (the names of the two deploy branches).

## What it adds

| File | What |
|---|---|
| `backend/.github/workflows/ci.yml` | Three jobs: `pint`, `composer-audit`, `phpunit`. The tests wait for the two quality jobs, as the stages of the GitLab file do. |

## Why the file is inside `backend/`

GitHub runs a workflow only when it is in `.github/workflows/` at the root of the repository. Only the `backend/` folder is delivered to the client, so in the client repository `backend/` is the root and the file is at `.github/workflows/ci.yml`. That is where the checks must run: it is the repository the servers deploy from.

In the agency repository the file is at `backend/.github/workflows/ci.yml`, so GitHub does not run it there. If the agency repository is on GitHub and must run the checks too, copy the file to `.github/workflows/ci.yml` at the project root and add `defaults: { run: { working-directory: backend } }` to it. The kit does not ship that copy.

## Notes

- The branch names come from `git-core` (`staging-branch`, `production-branch`). If they change later, change them in this file too.
- The jobs use two public actions: `actions/checkout@v4` and `shivammathur/setup-php@v2`. A client with a strict policy can pin them to a commit.
- `APP_KEY` and `JWT_SECRET` in the file are test-only values. They are not secrets.

## Not verified

It was never run on a GitHub repository. The action versions were not checked against the newest releases.
