# FlowLogos Production Implementation Plan (Laravel Backend)

## 1. Goal

Build FlowLogos as a **backend-only orchestration layer** that converts chat messages into safe, auditable business actions without frontend rewrites.

- Integration point: existing chat message creation flow.
- Processing model: asynchronous queue workers.
- Control model: progressive automation (`log_only` → `suggestion` → `assist` → `auto`).
- Safety model: soft confidence + hard policy guard.

---


## 1.1 Non-Core Integration Option (Recommended for Legacy Stability)

If you want zero changes in core chat write-paths, run FlowLogos via an ingestion command:

- Command: `flowlogos:ingest-messages`
- Reads new rows from `flowchat_messages` using a cursor table (`flowlogos_ingest_cursors`)
- Dispatches `ProcessFlowLogosMessageJob` asynchronously
- Scheduled every minute
- Uses distributed lock + per-message dedupe cache keys to avoid duplicate dispatch

This keeps existing `FlowchatEmbedService` untouched while still enabling progressive rollout.

---
## 2. End-to-End Runtime Sequence

1. `ChatController` accepts message and delegates persistence.
2. `ChatService` saves message and dispatches `ProcessFlowLogosMessageJob`.
3. Job runs the following pipeline:
   1. `ActionabilityFilterService`
   2. `FlowLogosService` (parse intent/department/unknown words)
   3. `EntityResolverService`
   4. `ConversationContextService`
   5. `ConfidenceEngine`
   6. `ActionSafetyGuard`
   7. `FlowActionService`
4. Depending on confidence/policy, the system ignores, suggests, executes, or rejects.
5. All outcomes are logged in `flowlogos_action_logs` + idempotency tracking.

---

## 3. Laravel Module Structure

Recommended structure:

- `app/Jobs/ProcessFlowLogosMessageJob.php`
- `app/Services/FlowLogos/ActionabilityFilterService.php`
- `app/Services/FlowLogos/FlowLogosService.php`
- `app/Services/FlowLogos/EntityResolverService.php`
- `app/Services/FlowLogos/ConversationContextService.php`
- `app/Services/FlowLogos/ConfidenceEngine.php`
- `app/Services/FlowLogos/ActionSafetyGuard.php`
- `app/Services/FlowLogos/FlowActionService.php`
- `app/Services/FlowLogos/PolicyRegistryService.php`
- `app/DTOs/FlowLogos/*` (request context + parser/entity/safety outputs)

Keep business logic in existing domain services; `FlowActionService` only maps intents to existing methods.

---

## 4. Data Contracts (DTO-first)

Use explicit DTOs so each stage is deterministic and testable.

### `ParsedMessageDTO`
- `actionability`: `actionable | maybe_actionable | ignore`
- `intent`
- `department`
- `tokens`
- `unknown_words[]`

### `EntityDTO`
- `type`
- `raw_value`
- `normalized_value`
- `candidates[]`
- `resolution_status`: `resolved_unique | resolved_ambiguous | unresolved`
- `confidence` (0–100)

### `ContextSnapshotDTO`
- `tenant_id`, `user_id`, `thread_id`, `department`
- `last_intent`
- `required_entities[]`
- `resolved_entities[]`
- `unresolved_entities[]`
- `conflicts[]`
- `message_ids[]`
- `expires_at`

### `SafetyDecisionDTO`
- `allowed` (bool)
- `reasons[]`
- `risk_level`
- `requires_confirmation`

### `ExecutionDecisionDTO`
- `mode`: `ignore | suggest | execute | reject`
- `confidence`
- `explanation`

---

## 5. Pipeline Stage Behavior

### 5.1 ActionabilityFilterService

- Fast lexical/noise rules for greetings, acknowledgments, emojis, one-word chatter.
- Output:
  - `ignore` for pure noise
  - `maybe_actionable` when weak signal exists
  - `actionable` when clear command structure exists

### 5.2 FlowLogosService

- Normalize text (lowercase, punctuation cleanup, token normalization).
- Detect intent using vocabulary tables + weighted phrase matching.
- Detect department from department lexicon.
- Extract unknown tokens not in known vocab.

### 5.3 EntityResolverService

Resolve entities in a deterministic order:

1. Explicit IDs (`job/order/invoice/quotation`) with regex.
2. Phone numbers normalization.
3. Customer resolution by exact then fuzzy matching.
4. Dates (absolute first, then relative).

Return candidates + status (`resolved_unique`, `resolved_ambiguous`, `unresolved`).

### 5.4 ConversationContextService

- Context key: `tenant_id:user_id:thread_id[:department]`.
- Store in Redis JSON payload with TTL rules:
  - active: 3–10 min
  - clarification: 10–30 min
  - max cap: 60 min
- Merge old unresolved entities with new message entities.
- Support continuation behavior (e.g., “send quotation” then “ramesh”).

### 5.5 ConfidenceEngine

Weighted scoring:

- intent match: 35%
- department: 15%
- context fit: 20%
- entity quality: 25%
- history adjustment: ±5%

Decision thresholds:

- `<35`: ignore
- `35–74`: suggest
- `>=75`: candidate for execute (must pass hard guard)

### 5.6 ActionSafetyGuard

Hard validation checks:

- required entities present and uniquely resolved
- referenced records exist
- transition allowed by workflow policy
- user authorized for action/module
- idempotency key not already consumed
- risk level acceptable for current execution mode

Any failure => `reject` or downgrade to `suggest` (depending on mode/risk).

### 5.7 FlowActionService

- Maps intent/action key to existing service methods.
- Builds idempotency key from tenant + thread + intent + canonical entities + message hash.
- Executes only after both gates pass.
- Emits domain event + action log for full audit.

---

## 6. Workflow Policy Registry

Create a policy registry source (PHP config + optional DB override), e.g. `config/flowlogos.php`:

- module mapping
- allowed actions
- required entities per action
- valid state transitions
- risk level (`low`, `medium`, `high`)
- confirmation requirement rules

Examples:

- Printing: `design -> printing -> completed`
- Greenchip: `quotation -> approval -> installation -> invoice -> payment`

The guard layer should never infer transitions outside this registry.

---

## 7. Database Design (Migrations)

Add tables:

- `flowlogos_intents`
- `flowlogos_intent_words`
- `flowlogos_department_words`
- `flowlogos_unknown_words`
- `flowlogos_action_logs`
- `flowlogos_feedback`
- `flowlogos_idempotency_keys`
- optional `flowlogos_logs` (debug/audit snapshots)

Key indexing guidance:

- unique constraints for idempotency keys
- `(tenant_id, user_id, thread_id, created_at)` on logs
- `(word, department)` on vocabulary tables
- foreign keys from words to intent rows

---

## 8. Queue Topology

Use separate queues for predictable latency:

- `flowlogos-core`: parsing, resolution, confidence, safety, execution/suggestion
- `flowlogos-ai`: unknown word resolution + synonym proposals

Operational recommendations:

- dedicated workers per queue
- retry policy with exponential backoff
- dead-letter strategy for repeated failures
- queue-latency metrics per queue name

---

## 9. AI Usage Boundary (Strict)

AI is constrained to:

- unknown-word interpretation suggestions
- synonym expansion proposals

AI is **not** allowed for:

- action execution decisions
- policy approval decisions
- permission checks

Human-review loop:

1. unknown word logged
2. async AI suggestion
3. reviewer approves/rejects
4. approved terms added to vocab tables

---

## 10. Execution Modes

Define runtime mode in config or tenant-level setting:

- `log_only`: parse + log only
- `suggestion`: emit recommended action to chat/system note
- `assist`: require explicit human confirmation token before execution
- `auto`: execute low-risk actions automatically

Mode-aware behavior is enforced in `ActionSafetyGuard` and final decision composer.

---

## 11. Observability & Audit

Track metrics per tenant/module/intent:

- intent accuracy
- false execution rate
- ambiguity rate
- correction rate
- unknown word frequency
- queue latency

Audit payload in `flowlogos_action_logs` should include:

- message id/thread id/user id/tenant id
- parsed intent + confidence breakdown
- entities + resolution statuses
- safety checks + pass/fail reasons
- final decision + execution result

---

## 12. Failure Handling Rules

- expired context → reset context and re-run as single-turn
- ambiguity → generate clarification prompt
- duplicate message/idempotency hit → skip execution, log duplicate block
- invalid entity target → suggest corrective prompt
- out-of-order workflow command → reject with policy explanation

---

## 13. Incremental Delivery Plan

### Phase 1: Foundation (`log_only`)

- add schema, vocab seeds, parser, resolver, context, confidence
- no execution; log outcomes only
- validate precision/recall from production traffic safely

### Phase 2: `suggestion`

- enable suggestion generation
- collect operator feedback into `flowlogos_feedback`

### Phase 3: `assist`

- gated execution with explicit confirmation
- introduce risk-aware confirmation UX semantics in chat messages

### Phase 4: `auto` (low-risk only)

- enable auto-exec only for low-risk transitions and high-confidence actions
- keep high-risk actions in assist/suggestion paths

---

## 14. Practical First Sprint (Recommended)

1. Create migrations + Eloquent models for all FlowLogos tables.
2. Implement `ProcessFlowLogosMessageJob` skeleton with stage contracts.
3. Implement `ActionabilityFilterService` + `FlowLogosService` with seeded vocabulary.
4. Implement deterministic `EntityResolverService` for IDs/phones/customers/dates.
5. Implement Redis-backed `ConversationContextService`.
6. Implement `ConfidenceEngine` with configurable weights.
7. Implement `ActionSafetyGuard` with policy registry checks.
8. Wire `FlowActionService` to one low-risk workflow (pilot module).
9. Add dashboards for confidence bands, ambiguity, and queue latency.
10. Run in `log_only` for 1–2 weeks before enabling suggestion mode.

---

## 15. Why This Works

- Keeps execution deterministic and auditable.
- Uses AI only where ambiguity is low-risk (vocabulary growth).
- Preserves existing business logic by mapping intents to current services.
- Supports safe rollout with measurable gates at each phase.
- Enables chat as an operational interface without frontend disruption.
