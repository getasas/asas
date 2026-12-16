# Changelog

## 0.1.0

First version (2026-12-14).

- A registry of exportable lists (`ExportList`, `AdminListExport`, `QueryExport`).
- XLSX and CSV with openspout, written row by row by a queued job. No PDF.
- Signed download links that expire, own exports only, permissions checked at request, job and download.
- Option `keep-days` (1, 7, 30) and the hourly `exports:prune`.
- Links: the users list (identity), the bookings list (bookings), a notification when ready (notifications).
- Messages in Arabic and English.
