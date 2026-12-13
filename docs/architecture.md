# Architecture and guarantees

[Documentation home](README.md)

The package separates business rules from orchestration and framework integration. Host applications interact with inbound application ports rather than persistence models.

```mermaid
flowchart TD
    H[Host Laravel application] --> I[Inbound HTTP / application ports]
    I --> A[Application services]
    A --> D[Domain aggregates and policy evaluators]
    A --> P[Outbound ports]
    X[Infrastructure adapters] -. implement .-> P
    X --> DB[(Approval database)]
    DB --> W[Scheduled outbox and execution workers]
    W --> L[Host listeners and business handlers]
```

## Layout

| Location | Responsibility |
| --- | --- |
| `src/Domain` | Aggregate, state machine, decisions and the nine policy categories |
| `src/Application/Commands`, `DTO`, `Configuration` | Use case inputs, data and workflow compilation |
| `src/Application/Port/In`, `Port/Out` | Public application boundaries and dependency contracts |
| `src/Application/Services` | Transactional orchestration and durable processing |
| `src/Application/Identity` | Framework-independent public ULID validation |
| `src/Infrastructure/Adapter/In/Http` | HTTP routes, controllers, validation and resources |
| `src/Infrastructure/Adapter/Out` | Persistence, identity, clock, authorization, messaging and other adapters |
| `src/Infrastructure/Providers`, `Console` | Laravel composition and operational command entry points |
| `database/migrations`, `database/factories` | Schema and test fixtures |

The Eloquent-specific `Uuidable` and `HasApprovals` traits belong in `Infrastructure/Adapter/Out/Persistence/Concerns`, not the domain.

## Request lifecycle

Request statuses: `IN_PROGRESS`, `AUTHORIZED`, `REJECTED`, `EXPIRED`, `CANCELLED`. Stage states: `WAITING`, `ACTIVE`, `APPROVED`, `REJECTED`, `SKIPPED`, `BLOCKED`, `EXPIRED`. A terminal request cannot be reopened by a normal voting command. An active stage must obey all applicable policies and deadline checks.

The request pins a published workflow version and content hash. The engine resolves and freezes assigned slots when stages activate. It records both the original principal and the actual voting actor. Separation of duties, delegation, quorum, rejection and automated evidence are evaluated before authorization. Veto reviews and exception reviews are distinct evidence, not extra votes.

## Persistence and reliability

The application transaction coordinates request locking, snapshot updates, durable evidence, assignments, audit, command receipts and outbox writes. The aggregate's domain revision is distinct from the database storage version used for compare-and-swap updates. Repository adapters must share the same connection. Reconstitution loads committed evidence without replaying domain events.

Public identifiers use canonical uppercase ULIDs (`uuid`); workspace scope is `workspace_id`. Numeric primary keys and domain request identifiers are private. See [public identifiers](public-identifiers-and-workspaces.md).

## Authorization versus execution

`AUTHORIZED` grants the configured approval outcome. It is not proof that the original business action succeeded. A separate business execution worker processes authorized actions with its own status and idempotency key. The host controls the actual action and must recheck the relevant business invariants.

External publication and notifications are asynchronous. Leases and retries reduce lost work, but cannot guarantee exactly-once external effects. Deduplicate in downstream systems and do not treat event payloads as authorization tokens. See [production operations](production.md).
