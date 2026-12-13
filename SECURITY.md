# Security policy

## Reporting vulnerabilities

Please do not report exploitable vulnerabilities through public issues. Use GitHub private vulnerability reporting for [Tetranyble/approval](https://github.com/Tetranyble/approval/security) if enabled. If it is unavailable, request a private reporting channel from the maintainer without publicly disclosing exploit details. Include the affected version or commit, prerequisites, impact, reproduction steps and suggested mitigations if known. Remove personal data, credentials and production records.

No response-time guarantee or supported-version policy is established until the maintainer publishes one. Verify support for a release before deployment.

## Security boundary

The host application owns identity, workspace membership, authorization, business facts and delivery integrations. Configure these to deny by default. Public ULIDs are identifiers, not credentials. Do not expose internal persistence keys, raw audit data or private actor details. Review the [production guide](docs/production.md) and [host integration guide](docs/host-integration-kit.md).

The package is not a security certification or a replacement for a host application's access-control and operational review.
