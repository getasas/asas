# Changelog: gitship

## 0.2.0 (2026-12-14)

- The piece lists its own files (`gitship/README.md`, `gitship/ship.ps1`) instead of all of `gitship/`, because `gitship/deploy.sh` belongs to the deploy piece.
- Owns `.vscode/settings.json` (a VS Code terminal profile that loads `gitship/ship.ps1`); `clientForbidden` in `.gitship.json` drops `AGENTS.md` and `kit.profile.json`, which no longer exist at the project root (new project layout, lead 2026-12-14).

## 0.1.0 (2026-12-13)

- First version: the files this piece owns were already in every project; they are now a piece that can be left out.
