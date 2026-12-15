# FSPBX Mobile App Self-Service

Developed by Pamlico Tech Solutions.

Version: 1.0.0-rc.1

## Overview

Mobile App Self-Service allows telephone users to manage
their Ringotel mobile application through their existing
FSPBX telephone extension.

## Features

- Configurable telephone feature code.
- Default feature code: *66.
- Manage another extension by dialing *66 followed by
  the extension number.
- Password reset with authorization PIN.
- Native mobile app credential email delivery.
- Subscription requests with recorded verbal authorization.
- Configurable monthly subscription pricing.
- Discord notifications with authorization recordings.
- Domain-level configuration overrides.
- Password reset and subscription request rate limiting.
- Local Unix socket backend communication.
- Prerecorded voice announcements.
- Existing installation detection and preservation.

Subscription requests require administrator approval.
Submitting a request does not automatically create a
paid subscription or activate billing.

## Compatibility

This package requires the FSPBX Git baseline specified
in manifest/fspbx-base-commit.txt.

Installation on an unverified baseline is blocked.

## Installation Preflight

From the fspbx-mods repository:

    bash integrations/mobile-app-self-service/install.sh --dry-run

To request a different feature code:

    bash integrations/mobile-app-self-service/install.sh --dry-run --feature-code '*76'

The installer checks database dialplans, XML destination
conditions and representative extension combinations.

Conflicting feature codes must be resolved before
installation can proceed.

## Installation

This release is a release candidate.

Actual deployment and rollback must be validated on a
non-production FSPBX installation before production use.

The deployment workflow is available using --apply,
but is not yet enabled through the interactive menu.

New installations remain disabled by default.

Existing installations retain their settings and
existing feature code.

## Configuration

Configure the mobile_apps category under FSPBX
Default Settings.

Important settings include:

- in_call_menu_enabled
- in_call_menu_feature_code
- in_call_menu_allow_missing_sip_identity
- in_call_menu_mobile_password_reset
- in_call_menu_password_reset_enabled
- in_call_menu_subscription_request_enabled
- in_call_menu_mobile_monthly_price
- in_call_menu_discord_webhook
- in_call_menu_request_support_email
- in_call_menu_allow_other_extensions
- in_call_menu_max_pin_attempts
- in_call_menu_request_cooldown_minutes
- in_call_menu_record_authorization_max_seconds

The installer seeds a monthly price of $5.00 per extension. Set a unique
authorization PIN before enabling password resets. The seeded legacy value
`920383` is a placeholder and is rejected by the reset flow.

Confirmed subscription requests go to the configured Discord webhook. Without
a valid webhook, the system emails the request and recording to
`in_call_menu_request_support_email`. The support email starts blank. Configure
at least one request destination before global activation.

With `in_call_menu_allow_missing_sip_identity` enabled, callers whose SIP username
and realm are both absent can use PIN-protected resets and submit requests for
support review. The menu checks the tenant and caller extension IDs. Support
requests identify these callers as unverified and require administrator review.
The setting supports per-domain overrides.

The authorization PIN is stored in readable form in
FSPBX Default Settings by design. Restrict administrator
access and protect database backups accordingly.

## Management

Display configuration status:

    bash integrations/mobile-app-self-service/manage.sh status

Perform an installation health check:

    bash integrations/mobile-app-self-service/manage.sh health

Preview activation:

    bash integrations/mobile-app-self-service/manage.sh enable

Preview deactivation:

    bash integrations/mobile-app-self-service/manage.sh disable

Activation and deactivation write operations require
--apply and remain pending fresh-server validation.

## Backup and Recovery

Installation backups are stored in:

    /var/backups/fspbx-mods/mobile-app-self-service/

Backups include application files, database records
and previous service state.

Database backups contain sensitive configuration.
Never upload backups to GitHub.

The installation journal identifies newly created
database records for failed-installation rollback.

Rollback is not intended to remove an established
production installation.

## Security

- Local backend communication uses a restricted Unix socket.
- Telephone callers must pass extension authentication checks.
- Password resets require authorization PIN validation.
- Password reset attempts are rate limited.
- Subscription requests are rate limited.
- Authorization recordings use temporary storage.
- PIN entry is excluded from normal menu logging.
- Discord credentials are not included in this repository.

Authorization recordings may contain personal information.
Administrators are responsible for appropriate access,
retention and disclosure policies.

## Known Limitations

- Fresh-server installation and destructive rollback
  testing remain outstanding.
- Feature code conflict checks cannot prove compatibility
  with every possible regular expression or dynamic route.
- The filesystem checker detects unexpected path resolution
  but does not eliminate every filesystem race condition.
- Backend health checks do not exercise every business operation.
- Installed operating system dependencies are retained
  following rollback.
- Complete automated uninstallation is not yet implemented.
- Disabling the telephone menu does not cancel existing
  Ringotel subscriptions.

## Support

Pamlico Tech Solutions
https://pamlicotech.com
