# Changelog

All notable changes to this project will be documented in this file.

## Unreleased

## 3.1.1

- `AccountsSubject::ApplicationRoleUpdated` (`accounts.application_role.updated`) tells a relying party that a user's role in one OAuth client changed. Profile events still omit roles.

## 3.1.0

- `AccountsSubject` names the profile orchestration subjects (`accounts.user.update.requested`, `accounts.user.updated`, `accounts.user.deleted`).
- `MessageClient::publish()` and `SnsSendJob` accept an optional topic ARN. The configured `AWS_SNS_TOPIC` stays the default, so media publishes are unchanged.
- An unknown SQS subject is logged by name. The message body stays out of the log.

