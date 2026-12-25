# Admin-assisted password recovery: verification

## Delivered

Active Admins can reset another account from Users after confirming identity and their own password. Temporary password is exactly `password`, hashed in the database. Reset invalidates Sanctum tokens and versioned web sessions, records actor/target without credentials, and requires replacement before business access on web/mobile. Managers cannot authorize resets; self-reset is prohibited. Forgot Password provides truthful contact-Admin instructions.

The migration adds `must_change_password` (false) and `password_reset_version` (0); isolated populated-row up/down tests preserve existing hashes. UserSeeder preserves existing credentials. Password writers check current credentials within transactions; API replacement also compares the authenticated reset-version snapshot against the locked user. Mobile root conditionally registers only the password-change screen while forced, and Login after logout/401.

## Executed locally on the final source tree

- Full backend PHPUnit: 59 tests, 396 assertions, zero failures. Includes all 31 baseline tests plus 28 recovery tests. Forced SQLite `:memory:`, array cache/session, synchronous queue and array mail; cached config absent before execution.
- Mobile: `node scripts/test-auth-behavior.js`: 15 passed, zero failed. Executes AuthService and actual App component through host hook/element adapters with fake storage/fetch; no deployed API calls.
- Mobile: `npx tsc --noEmit`: exit 0.
- PHP: all 16 changed/new PHP files passed `php -l`.
- Web: `npm run build`: exit 0.
- Routes: password routes resolve; web CSRF and password-mutation throttles are registered.
- `git diff --check`: exit 0. Git emits LF/CRLF conversion notices for three mobile files; these are not test failures.
- Independent backend, mobile and final integration source reviews completed; final review reported no blocking issues. Source review is not additional runtime execution.

## Regression evidence

Initial recovery implementation was tested RED before code, then GREEN. Follow-up credential-flashing and stale forced-model tests failed before correction. A deterministic after-auth bearer-token fixture reproduced a newer reset being overwritten (expected 401, actual 200), then passed after the reset-version comparison. This fixture simulates interleaving; it is not real-engine parallel locking proof.

Mobile service checks initially had eight failures. Six added actual-App host checks then exposed startup 401 routing, unrestricted screen registration and voluntary Settings reset. Final 15 checks pass after conditional screen registration and startup storage rechecking. All service tests remain; no failing test was removed to obtain green.

## Decisions and consequences

- Existing feature branch/workspace was retained instead of creating an unrequested linked worktree. Installed dependencies and outputs remain in C:/capstone; isolation is branch-level only.
- UserSeeder was made credential-preserving because container startup invokes seeding. Existing passwords no longer revert to seed defaults; demo reseeding will not restore changed credentials.
- Deployment is a capstone demo with no real users. Enterprise staging/distribution procedures are unnecessary; demo-data preservation and credential safety remain relevant.

## Not verified or performed

No physical Android/iOS execution, native navigation runtime, deployed-browser smoke test, deployed migration status, real MySQL/TiDB parallel concurrency, or new APK build was verified. No live database operation, commit, push, merge or deployment was performed. Changes remain uncommitted on `feat/admin-password-recovery`, based on `2c6fd4e` from main.

Before presentation, update the deployed backend/mobile build and demonstrate the complete recovery flow with a disposable account. See `admin-password-recovery-rollout.md` for the short demo checklist.

## Cleanup

Removed task-owned intermediate files from `.superpowers/admin-password-recovery/`: backend-diff.txt, backend-fix-report.md, backend-fixed-diff.txt, backend-report.md, backend-rereview.md, backend-review.md, backend-token-fix-report.md, final-review-diff.txt, final-review.md, mobile-diff.txt, mobile-final-diff.txt, mobile-fix-report.md, mobile-report.md, mobile-review.md, progress.md. Regression tests, implementation plan and final demo/verification documents are retained.
