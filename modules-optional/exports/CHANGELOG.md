# Changelog

## 0.1.1

Migration file re-dated into the past, same order among all modules: `2026_12_16_002100` (create_exports_table, was `2027_01_16_000100`). New projects only: a project already made keeps its file name and its row in `migrations`; never copy the new file over it.

## 0.1.0

First version (2026-12-14).

- A registry of exportable lists (`ExportList`, `AdminListExport`, `QueryExport`).
- XLSX and CSV with openspout, written row by row by a queued job. No PDF.
- Signed download links that expire, own exports only, permissions checked at request, job and download.
- Option `keep-days` (1, 7, 30) and the hourly `exports:prune`.
- Links: the users list (identity), the bookings list (bookings), a notification when ready (notifications).
- Messages in Arabic and English.
