# Changelog

## 0.1.1

Migration file re-dated into the past, same order among all modules: `2026_12_16_001800` (create_favorites_table, was `2027_01_13_000100`). New projects only: a project already made keeps its file name and its row in `migrations`; never copy the new file over it.

## 0.1.0

First version: a user saves items and lists them (newest first, hidden and deleted items left out), checks a list of ids, and removes them. Types are registered with `FavoriteTypes::register()`; providers ship as a link. Messages in Arabic and English.
