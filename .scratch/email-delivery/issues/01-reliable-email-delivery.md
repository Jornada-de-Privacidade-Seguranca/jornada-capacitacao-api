# Reliable email delivery

- Taiga: [#183](https://tree.taiga.io/project/jotaf-dashboard/us/183)
- Status: ready-for-human

## Work

Diagnose the active backend invitation email flow. Preserve its configured transport behavior, add safe logging for transport failures, and cover the delivery and failure paths with automated tests.

## Comments

- 2026-12-13: Claimed on `feature/taiga-183-email-delivery` from updated `main`.
- 2026-12-13: Added safe transport failure logging and tested invitation dispatch with `Mail::fake()` plus provider failure handling with `vendor/bin/phpunit tests/Feature/UserInvitationTest.php` (16 tests, 158 assertions) and `composer quality` (Pint, PHPStan, PHPMD passed). These tests do not establish live SMTP delivery.
- 2026-12-21: Review follow-up logs when the `log` mailer is configured. The development Compose file no longer overrides `MAIL_*`, so Laravel reads mail settings from the mounted `.env`; `.env.example` keeps Mailpit as the local default. On the server, the `jornada-test` API container is configured for `smtp` to `mailpit:1025`; a point-in-time check found zero stored messages. This test deployment has no verified real SMTP delivery.
