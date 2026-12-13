# Workflow configuration reference

[Documentation home](README.md)

A workflow is a directed acyclic graph (DAG) of stages. Each published definition is identified by `workspace_id`, `workflow_key` and `version_id`; its canonical content hash is retained on the request. Every definition must supply `workspace_id`; unknown top-level fields are rejected. Publication and retirement are managed through [workflow administration](veto-and-workflow-administration.md).

## Definition structure

A definition contains `workspace_id`, `workflow_key`, `version_id` and a non-empty `stages` list. The administration API derives the workspace from authentication and accepts only the workflow key, version and stages in its create body.

Each stage requires the following fields. The compiler rejects unknown fields and incompatible policy combinations.

| Field | Meaning |
| --- | --- |
| `key` | Unique stage identifier |
| `depends_on` | List of dependencies: `{"stage":"MANAGER","allow_skipped":false}` |
| `authorization` | Manual, automated or hybrid authorization |
| `decision` | Human decision rule; null for rule-only stages |
| `assignment` | Human assignment strategy; null for rule-only stages |
| `coordination` | Human voting order; null for rule-only stages |
| `rejection` | Rejection policy list |
| `timeout` | Scheduled action list |
| `delegation` | Delegation mode |
| `sod` | Separation-of-duties constraint list |
| `when` (optional) | Trusted routing condition: `{"flag":"HIGH_RISK","equals":true}` |
| `voter_weights` (optional) | Explicit principal weights for weighted rules |
| `on_review` (optional) | Registered human exception handler: `{"handler_key":"RISK_REVIEW"}` |

See [first workflow](quickstart.md) for a complete working shape. Empty policy lists are explicit; avoid omitting required keys.

## Nine policy categories

### 1. Decision strategy

| `type` | Additional fields | Purpose |
| --- | --- | --- |
| `ANY_ONE` | None | One positive vote |
| `ALL` | None | All eligible principals must approve |
| `THRESHOLD` | `count` or `basis_points` (not both) | Minimum vote count or proportion |
| `WEIGHTED` | `required_weight` | Minimum approved weight |
| `COMPOSITE` | `operator` (`ALL_OF` or `ANY_OF`), `children` | Combine nested decision rules |

Weights must be defined against explicit `USER` assignments. A decision rule is not sufficient by itself to authorize a stage; rejection, authorization and SoD policies also apply.

### 2. Workflow routing

Root stages have an empty dependency list. Dependent stages become eligible after prerequisites meet the configured dependency rules. A skipped prerequisite counts only when `allow_skipped` permits it. Conditional routing uses trusted, frozen boolean facts. The compiler rejects cycles and conditional terminal leaves; the aggregate does not authorize a workflow by skipping every terminal leaf.

### 3. Approver coordination

`SEQUENTIAL` permits the current eligible slot to act before later slots. `PARALLEL` allows eligible slots to act independently. Resolve ordering deliberately; do not interpret an unordered directory lookup as managerial priority.

### 4. Assignment strategy

| `strategy` | Additional fields |
| --- | --- |
| `USER` | `user_ids` |
| `ROLE` | `name` |
| `GROUP` | `name` |
| `HIERARCHY` | `level` |
| `DYNAMIC` | `key` (registered resolver) |

Assignments are resolved from the trusted directory at stage activation and frozen. A later directory change does not silently change the quorum. Host permissions still determine who is currently authorized to act.

### 5. Rejection policy

`ANY_REJECT` and `QUORUM_IMPOSSIBLE` need only `type`. `VETO` requires `reviewer_ids`; all designated reviewers must clear the stage, and one veto rejects it. `CUSTOM` requires a registered `key`. Veto clearance is independent of ordinary votes. See [veto administration](veto-and-workflow-administration.md).

### 6. Timeout policy

Each action has `id`, `type` and positive `after_seconds`. Types are `REMIND`, `ESCALATE` and `EXPIRE`. Escalation requires a registered `handler_key`. Actions are relative to stage activation, not request creation. Expiry has priority over stale reminders; expired stages cannot accept late votes. See [timeout processing](timeout-executor.md).

### 7. Delegation policy

`DISABLED`, `EXPLICIT` or `AUTHORIZED_SUBSTITUTE`. A valid grant does not create an extra vote: the original principal's slot is retained and the actual actor is separately recorded. Delegation is constrained by workspace, scope, stage, validity and revocation, and does not grant authority to bypass separation of duties. See [delegation management](delegation-administration-and-business-execution.md).

### 8. Authorization mode

- `MANUAL`: human decision and all applicable stage policies must pass.
- `RULE_BASED`: a registered automated rule controls authorization. Human decision, assignment and coordination are null, and human-only policies must be absent.
- `HYBRID`: human and automated requirements must both pass.

Automated modes specify `rule_key` and `rule_version`, and a registered `on_review.handler_key`. `REVIEW` creates a human exception task; `ALLOW` can resolve that result but cannot override `FAIL`. Rule versions and protected facts must match. See [exception review](automated-exception-review.md).

### 9. Separation of duties

| `type` | Additional fields |
| --- | --- |
| `NO_SELF_APPROVAL` | None |
| `MAKER_CHECKER` | None |
| `DISTINCT_APPROVERS` | `minimum` |
| `CROSS_STAGE_DISTINCTNESS` | `prior_stages` (DAG ancestors) |
| `CONFLICTING_ROLES` | `pairs`, each with `first` and `second` |

Apply governance requirements at the host compiler boundary, independently of editable workflow configurations.

## Register custom policies

`Tetranyble\Approval\Application\Configuration\WorkflowCompiler` accepts `governance`, `registeredReviewHandlers`, `registeredCustomRejectionKeys`, `registeredAutomatedRuleVersions`, `registeredDynamicAssignmentKeys` and `registeredEscalationHandlers`. Register the actual matching runtime implementations too; allowlisting a key alone does not create a handler.

```php
use Tetranyble\Approval\Application\Configuration\GovernanceRequirements;
use Tetranyble\Approval\Application\Configuration\WorkflowCompiler;

$this->app->singleton(WorkflowCompiler::class, static fn () => new WorkflowCompiler(
    governance: new GovernanceRequirements(
        humanAtEveryLeaf: true,
        mandatoryHumanSod: ['NO_SELF_APPROVAL', 'MAKER_CHECKER'],
    ),
));
```

This sample deliberately requires human checks at all terminal stages. Choose governance rules appropriate to your organization. Keep historical rule/handler versions available for in-flight approvals and test changes to host governance against pinned versions before deployment.
