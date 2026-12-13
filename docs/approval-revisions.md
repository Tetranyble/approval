# Requester signatures, returns and resubmission

Approval attempts retain immutable decision evidence. A return or deferral closes the current attempt for new decisions, without treating it as a rejection. A resubmission creates a new request linked to the prior attempt, with a new public ULID. The business subject ID stays the same; the host's voucher/CR number must not change.

## Workflow settings

All settings below are optional on a stage. Existing definitions retain their old behavior and canonical hashes.

| Key | Default | Behavior |
|---|---|---|
| `requester_auto_sign` | `false` | Records the authenticated requester's direct approval when their frozen assignment contains their own slot and the vote guard permits it. |
| `revision_policy` | `DISABLED` | `RESET` starts a fresh attempt; `PRESERVE_UNCHANGED` can carry direct positive signatures forward. |
| `allow_defer` | `false` | Allows deferral in addition to return; requires a revision policy. |
| `allow_cancel` | `true` | If any stage disables this, the request cannot be cancelled (expiry still takes precedence). |
| `allow_abstain` | `true` | Allows abstention. |
| `require_rejection_reason` | `false` | Requires a rejection reason code. Host owns any additional narrative. |

Requester auto-sign and revision handling currently support only one unconditional `MANUAL` stage with `ALL`, `PARALLEL`, `ANY_REJECT`, disabled delegation and no separation-of-duties constraints (including mandatory governance constraints). The compiler rejects unsupported combinations; multi-stage, hybrid, veto and delegated signature carry-forward are not implemented. A requester auto-sign is a normal guarded positive decision, not an authorization bypass. The host must explicitly permit the requester to vote and obtain any necessary signature consent on submission. The vote guard receives the identity before the new request row is inserted.

See [`examples/revisable-workflows.php`](../examples/revisable-workflows.php) for payment requisition and regular/emergency change-request definitions. Reminder intervals in the example are suggestions, and terminal emergency expiry at 30 minutes is a policy choice. A returned emergency attempt starts a new deadline only upon resubmission; an expired attempt cannot be resubmitted via this command.

## Host runtime contract

`SubmissionData` and `StageData` accept a new optional `signatureFingerprint` argument. For `PRESERVE_UNCHANGED` it is mandatory, and must be a lowercase SHA-256 hash of **authoritative persisted facts** defining when previous signatures remain valid. The runtime must supply the same hash from both methods for an unchanged revision. Never accept the hash or eligible people from HTTP input.

For a payment voucher, for example, the host can hash a deterministic structure such as:

```php
$fingerprint = hash('sha256', json_encode([
    'amount_minor' => $voucher->total_minor, // exact integer, not float
    'currency' => $voucher->currency,
    'unit_head' => (string) $voucher->unit_head_id,
    'signatory_roles' => $roleHoldersByKey, // sorted keys, trusted current/frozen role mapping
], JSON_THROW_ON_ERROR));
```

The host decides which edits are material, validates required role holders and constructs a request-scoped `GROUP` directory containing distinct active signers. Freeze the role-to-actor mapping for each attempt to support displaying all role positions and accurate historical signatures. Do not mutate protected business facts during an active attempt. The host should lock the subject or use an immutable business revision, enforce edit permissions and prevent direct duplicate submissions for an existing voucher. This package does not own business subject locking or enforce one approval per business entity across all workflows.

On resubmission, the original requester is checked again through the submission guard; the host validates the corrected subject. The pinned published workflow version remains unchanged, and assignments are resolved for the new attempt. With `PRESERVE_UNCHANGED`, the fingerprint, maker, scope and complete set of distinct principal weights must match the predecessor. If they differ, prior signatures do not count. Only prior direct `APPROVE` decisions can be retained. The original signing timestamp and source decision reference are preserved separately from the new attempt's recording timestamp. The historical signer is not treated as a freshly authenticated caller. The trusted directory must accurately exclude people no longer eligible to approve. Role-holder changes affecting an attempt must not silently change the active frozen assignments.

With `RESET`, every previous signature remains in the historical attempt and none is carried forward. A configured requester auto-sign is recorded again on the authenticated resubmission if eligible.

## Commands and API

Inject `Tetranyble\Approval\Application\Port\In\ApprovalRevisionApplication`, bound to the existing application service. The ordinary `ApprovalApplication` interface is unchanged.

```php
use Tetranyble\Approval\Application\Commands\RequestApprovalRevision;
use Tetranyble\Approval\Application\Commands\ResubmitApproval;
use Tetranyble\Approval\Domain\Request\RevisionDisposition;

$revisions->requestRevision(new RequestApprovalRevision(
    workspaceId: $workspaceId,
    requestId: $internalApprovalRequestId,
    stageKey: 'SIGN_OFF',
    actorId: $authenticatedApproverId,
    disposition: RevisionDisposition::RETURNED,
    comment: 'Correct the expense description.',
    commandKey: $idempotencyKey,
));

// After the host has persisted and validated the correction:
$result = $revisions->resubmit(new ResubmitApproval(
    workspaceId: $workspaceId,
    requestId: $returnedInternalRequestId,
    actorId: $authenticatedRequesterId,
    commandKey: $newIdempotencyKey,
));
```

Return and defer are separate commands, not votes. Only a currently outstanding direct signer can request revision, with a nonblank comment. Already recorded votes cannot be changed. A return or deferral does not consume a vote; it stops the attempt and its pending timeout work. A replay of the same authorized command returns its previous result. Only one successor may be inserted for a predecessor; the database uniqueness constraint protects this even across competing workers.

| HTTP | Input |
|---|---|
| `POST /api/approvals/{uuid}/revisions` | `stage_key`, `disposition` (`RETURNED` or `DEFERRED`), `comment` |
| `POST /api/approvals/{uuid}/resubmit` | Empty body; original requester identity resolved by host |

Both require `Idempotency-Key` and configured authentication. The resubmit response contains the **new** public ULID. A request detail includes `predecessor_uuid` when applicable, and decision projections include `retained`, `automatic`, `decided_at` (original signing instant) and `recorded_at` (current attempt recording instant). Internal predecessor and source decision IDs are not exposed. The predecessor's `RETURNED`/`DEFERRED` status stays historical; use the latest attempt for business status.

## Events and notifications

`REQUEST_RETURNED`, `REQUEST_DEFERRED`, `REQUEST_RESUBMITTED` go through the existing audit/outbox path. `ApprovalLifecyclePublished` exposes the return/defer comment and actor, and the successor event carries the public predecessor ULID. Retained and automatic signatures have explicit provenance in `DECISION_RECORDED`; do not tell users that a retained signature is a fresh signing action. The action-required bridge continues to notify only outstanding approvers. For the PRD's requirement to notify every signer on resubmission, including those with retained signatures, add a host listener to `REQUEST_RESUBMITTED` using the host's frozen role mapping. Deduplicate notifications per attempt and recipient. Do not include comments in unauthenticated alerts.

Finance disbursement, CISO business exceptions, validation of CR sections, business calendar rules, implementation, and post-implementation review remain host responsibilities. The approval package does not move money or schedule a change by itself. PV-6 and PV-7 of the draft requisition PRD differ on whether edits invalidate signatures; the example chooses PV-7's selective preservation rule. Review that policy before deployment.

## Schema and verification

This pre-release baseline changes the existing `approvals` and `approval_votes` creation migrations. No forward migration or custom connection override is added. For an already-migrated production database, plan a non-destructive upgrade instead of rerunning creation migrations. Run `vendor/bin/phpunit --filter ApprovalRevisionTest` against a disposable database, then the complete test and concurrency suites. The included focused tests exercise automatic signatures, retention, reset, deferral, expiry and duplicate successors. The usual real-database release gate still applies.

### Subject model convenience API

With the opt-in host integration kit, call `$subject->resubmitForApproval($commandKey)` after saving the revised business record. It selects the latest attempt across workflows, refuses a mismatched workflow, and replays the same predecessor when the command key is retried. The original requester, revision policy and signature checks remain enforced by the application service. See [subject fluent API](subject-fluent-api.md).
