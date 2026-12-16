# Changelog

## 0.5.0

Admin sign-in by code (identity 0.10.0, option `identity.admin-login`), 2026-12-15. New projects only; with the default (`password`) nothing changes.

- `POST /api/v1/admin/auth/login-code` and `login-code/verify` (`admin.auth.login-code`, `admin.auth.login-code.verify`) with `admin-login` = `code` or `both`; with `code` the password route `admin.auth.login` is not registered. Only an active, unbanned admin account gets a code; the answer never says whether an admin exists and no account is created. Each sign-in is logged.
- With `code`, supervisor and extra-staff accounts are created without a password. `change-password` answers 422 ("This account has no password.", with an Arabic line) for an account with no password.
- New tests `AdminCodeSignInTest`, `AdminCodeSignInLimitsTest`, `AdminBothSignInTest`, `AdminCodeSignInDefaultsTest`.

## 0.4.0

Extra user types (identity 0.8.0, option `identity.user-types`), 2026-12-14.

- One set of account routes per extra type: `admin.<type>-accounts.*` (list, show, create, update, delete), each limited to its type. A staff account needs an email and a role; an app account follows the app's sign-in fields and takes no role. An account is created active unless `is_active` says otherwise. The type comes from the route. Run `php artisan permissions:sync` after adding a type.
- Admin sign-in reads `config('rbac.admin_types')` (it had its own fixed list), so extra staff types sign in.

## 0.3.0

Arabic and English messages, 2026-12-14. Council: `docs/pieces/council/2026-12-13-arabic-text.md`. New projects only.

- Every message of the module has its Arabic line in `lang/modules/admin/ar.json` (24 lines), loaded by the shell's `CoreServiceProvider`. The English sentence stays the key; lines the shell or identity already has are not repeated.
- Toggling a user answered `__("User {$status} successfully")`, which could not be translated: it is now two whole sentences, "User activated successfully" and "User blocked successfully" (same English text).
- The role name field is named with one sentence, `Name (:locale)`, instead of a translated word glued to the locale (same English text).
- New test `AdminArabicTest` (toggle a user with `Accept-Language: ar`, `en-US` and no header; a client token refused in Arabic). Written, not run.

## 0.2.1

- `POST /admin/profile/change-password` answers with `data.token`: the change ends every token of that admin (token version), so the dashboard stores the new one and stays signed in. Test in `AdminContractTest`.

## 0.2.0

- `rbac.auto` refuses any account whose `user_type` is not in `config('rbac.admin_types')` (default `super_admin`, `supervisor`), before the exempt list: a client token no longer reaches `admin.profile.*`, and a client holding an admin permission is still refused. An empty list refuses everyone. A project that adds an admin-side account type lists it there.
- `admin.auth.logout` is under `rbac.auto` too (exempt, so it needs no permission), so every admin route checks the account type.
- New `App\Support\Auth\AdminGuard`, used by the users, supervisors and roles services (403 on refusal): nobody toggles, edits or deletes their own account from the admin screens; only a super admin acts on a super admin; nobody acts on an account holding permissions they do not; nobody edits or deletes the role they hold or a role above theirs; a non-super admin grants only permissions it holds and assigns only roles within its own permissions. Test: `AdminEscalationTest`.

## 0.1.2

- The shell CRUD base classes were renamed: `AdminBaseController` is now `BaseCRUDController`, `AdminResource` is now `BaseResource` (in `App\Http\Resources`). The admin resources and the unit test follow. Needs a shell from kit 2026-12-10 or later.
- User search escapes `%` and `_` (`escape_like()`), so the text is matched as typed. Test: `UserSearchEscapeTest`.

## 0.1.1

- Needs the identity module (`depends`): it keeps a key to `users` or uses the User model. Tests skip when identity is absent.

## 0.1.0

- First release as a copy-in module, moved out of the template. The CRUD base controller and the base resource stay in the shell.
