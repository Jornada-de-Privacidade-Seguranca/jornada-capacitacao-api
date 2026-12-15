# Email delivery

- Taiga: [#183](https://tree.taiga.io/project/jotaf-dashboard/us/183)
- Status: ready-for-human

## Objective

Ensure active backend email flows deliver their expected messages through the configured mail transport and provide actionable transport failure diagnostics without logging credentials or invitation tokens.

## Acceptance criteria

- The administrator invitation flow sends the expected invitation message through the configured mail transport.
- Transport failures are logged with safe diagnostic context; passwords and tokens are never logged in plain text.
- Automated tests cover successful delivery and provider failure handling.

## Scope

The only active backend email delivery flow found is user invitations. This work leaves the frontend and email provider configuration outside the API untouched.

## Implementation

The invitation service logs the configured mailer and transport, exception class, and exception code when delivery fails. It omits the exception message, recipient address, invitation URL, and token.
