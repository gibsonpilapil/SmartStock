# Admin-assisted password recovery: rollout

## User flow

1. User selects Forgot Password and contacts the store Administrator.
2. Administrator verifies the person's identity outside the application, opens Users, then Reset Password on the correct account.
3. Administrator checks the identity confirmation and enters their own password.
4. The selected account's temporary password becomes exactly `password`. Existing mobile tokens are revoked and existing web sessions become invalid.
5. User signs in through their permitted surface and must replace the temporary password with a confirmed password of at least eight characters. `password` and the current password cannot be reused.

Only active Admin accounts may authorize reset. Managers cannot authorize it. Administrators cannot use this action to reset themselves; normal Settings handles their own password change. A forgotten sole-Admin password requires separately authorized operator recovery, not this UI.

A shared temporary password is guessable. Verify identity and coordinate an immediate replacement; do not leave accounts on the temporary password. Do not send an administrator password to the affected user.

## Updating the deployed demo

Deployment context: capstone presentation/demo, with no real users yet (confirmed by the user). A staged enterprise rollout is not required. Keep the demo data you need, verify the pending migrations, update the backend and mobile build together, and smoke-test the complete flow before presentation.

The safeguards below prevent accidental demo-data loss; they do not imply this is a production service. Development verification must use isolated SQLite memory, never the deployment database.

- Back up demo data you want to keep.
- Check the deployed demo's `php artisan migrate:status` before updating.
- In particular, verify the historical migration `2026_10_26_000002_wipe_all_data_and_reset_admin` is ALREADY marked as run. Its `up()` deletes business and account data. If it is pending, STOP: do not run blanket `migrate` or redeploy the current startup script. Resolve that deployment history separately.
- The existing container startup runs `php artisan migrate --force --seed` and continues even if migration fails. Do not treat a healthy container as proof that the new schema exists. Review all pending migrations, not only this feature.
- This feature adds only `users.must_change_password` (false) and `users.password_reset_version` (0). Existing users and password hashes must remain unchanged by the new migration.
- UserSeeder preserves existing accounts rather than reassigning their credentials on startup.
- No new services, email provider, packages or environment credentials are required.

## Presentation update checklist

1. Update the mobile build and backend/web together before demonstrating recovery. Older mobile builds lack the required-password screen.
2. Confirm the additive migration applied and the password routes resolve. Do not use `migrate:fresh` or `migrate:refresh` to install this update.
3. Use a disposable demo account: Admin reset, old-token/session denial, temporary login, mandatory replacement, then normal access. Wrong Admin passwords and Manager reset attempts must leave the account unchanged.
4. Verify once in the deployed browser and once on a physical phone before presentation. Local tests do not prove deployed/device behavior.

Older installed apps cannot complete the required-password UI. The server still blocks their business calls; update the app rather than weakening the server gate. User recovery intentionally requires connectivity to the backend.

## Local verification commands

From backend/ (with no cached production configuration):

    APP_ENV=testing DB_CONNECTION=sqlite DB_DATABASE=:memory: CACHE_STORE=array SESSION_DRIVER=array QUEUE_CONNECTION=sync MAIL_MAILER=array php vendor/bin/phpunit --do-not-cache-result
    npm run build
    php artisan route:list --path=password -vv

From mobile/:

    npx tsc --noEmit

Run the committed mobile behavior-check script named in the final implementation report; it replaces fetch/storage locally and must never call the deployed API.

Do not push or deploy without explicit release approval. No production password should be reset merely to verify development work.
