# Changelog

## 0.1.1

Migration files re-dated into the past, same order among all modules: `2026_12_16_001500` (create_social_accounts_table, was `2027_01_11_000100`); `2026_12_16_001600` (create_social_nonces_table, was `2027_01_11_000101`). New projects only: a project already made keeps its file name and its row in `migrations`; never copy the new file over it.

## 0.1.0

First version. Needs identity 0.7.1.

- Sign in with Google and Apple from an ID token the server verifies itself (RS256, published keys, issuer, audience, expiry, single-use nonce, verified email). `firebase/php-jwt` ^7.
- Link and unlink from the profile; the last way to sign in cannot be unlinked.
- Options `providers`, `email-match`, `google-nonce`.
- Apple tokens revoked on account deletion and unlink when the Apple key is set.
- Arabic and English messages.
- The verifier and nonce ideas come from an earlier social sign-in we wrote, rebuilt for this kit.
