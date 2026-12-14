# Reliable email delivery

- Taiga: [#183](https://tree.taiga.io/project/jotaf-dashboard/us/183)
- Status: ready-for-human

## Work

Diagnose the active backend invitation email flow. Preserve its configured transport behavior, add safe logging for transport failures, and cover the delivery and failure paths with automated tests.

## Comments

- 2026-12-13: Claimed on `feature/taiga-183-email-delivery` from updated `main`.
- 2026-12-13: Added safe transport failure logging and verified the SMTP configured send path and provider failure handling with `vendor/bin/phpunit tests/Feature/UserInvitationTest.php` (16 tests, 158 assertions) and `composer quality` (Pint, PHPStan, PHPMD passed). The tests use the framework HTTP test client and fake mail transport, so they send no real email. A separate live HTTP check was skipped because Docker is unavailable and the mutating invitation route has no pre-seeded isolated local HTTP environment.
