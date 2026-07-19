# whilesmart/eloquent-automations

A multi-step automation engine for Laravel. An **automation** is an owner-scoped
rule: a `trigger`, optional gate `conditions`, and a graph of **steps** (run an
action, wait for a reply, branch on data, delay). When the host bridges a domain
event to a trigger, every matching rule opens a **run** that walks its steps,
pausing at a wait or delay and resuming when the awaited event or timer arrives.
Each action step is executed and recorded through
[`whilesmart/eloquent-agent-actions`](https://github.com/whilesmartphp/eloquent-agent-actions),
so individual side effects keep their own ledger while this package owns the
orchestration.

The same engine powers a one-step "email on payment" rule and a full
conversational WhatsApp flow: the difference is only how many steps the graph
has.

## Install

```
composer require whilesmart/eloquent-automations
php artisan migrate
```

Routes register automatically under the `api` prefix with `auth:sanctum`. Set
`AUTOMATIONS_REGISTER_ROUTES=false` to mount them yourself.

Schedule the timer sweep so delays and wait-timeouts resume:

```php
// routes/console.php
Schedule::command('automations:process-waiting')->everyMinute();
```

## The three tables

- **automations** — the definition: owner, optional `subject`, trigger, gate
  conditions, status (`draft`/`active`/`paused`), and a `version` bumped on each
  edit.
- **automation_steps** — the graph. Each step has a `key`, a `type`, a `config`,
  and a `next_key`. Steps reference each other by key, so the graph survives
  re-authoring. The lowest-positioned step is the entry.
- **automation_runs** — one per firing. Carries the `payload` that started it,
  the `state` it accumulates, its `status`, and (while parked) `waiting_on` and
  `resume_at`. This is the audit trail and the memory of a conversation.

## Scope: owner and subject

Every rule belongs to a polymorphic **owner** (a workspace, a store, a business).
A rule may also bind to a polymorphic **subject**: the specific form, WhatsApp
channel, or product the trigger concerns. A rule with no subject applies to every
subject of its trigger for that owner.

```php
use Whilesmart\Automations\Traits\HasAutomations;

class Store extends Model
{
    use HasAutomations;
}
```

## Step types

| Type | Config | Behaviour |
|------|--------|-----------|
| `action` | `{action_type, payload, risk, async}` | Runs the side effect through an agent-actions handler, then continues. Inline by default; `async: true` hands it to the agent-actions scheduler and parks the run until the action settles. |
| `wait` | `{on, timeout_seconds, timeout_next_key}` | Parks the run until an event `on` resumes it, or the timeout routes to `timeout_next_key`. |
| `branch` | `{branches: [{conditions, next_key}], default_next_key}` | Picks the first branch whose conditions match the run's payload + state. |
| `delay` | `{seconds}` | Parks the run on a timer, then continues to `next_key`. |

Action `action_type`s resolve to handlers the host registers with agent-actions
(WhatsApp send, save form row, grant access, fire webhook).

## Authoring

Post a full graph, or the `actions` shorthand for a plain "run these in order"
rule (it expands to a linear chain of action steps):

```jsonc
// full graph
{
  "owner_type": "App\\Models\\Store", "owner_id": 12,
  "name": "Lead capture", "trigger": "whatsapp.message_received",
  "steps": [
    { "key": "ask",  "type": "action", "config": { "action_type": "whatsapp.send", "payload": { "text": "What's your email?" } }, "next_key": "wait" },
    { "key": "wait", "type": "wait",   "config": { "on": "whatsapp.reply" }, "next_key": "save" },
    { "key": "save", "type": "action", "config": { "action_type": "form.capture" }, "next_key": null }
  ]
}

// shorthand
{
  "owner_type": "App\\Models\\Workspace", "owner_id": 1,
  "name": "Email on payment", "trigger": "payment.succeeded",
  "actions": [ { "action_type": "outreach.dispatch", "payload": { "channel": "mail" } } ]
}
```

## Firing and resuming

The host bridges its own domain events; nothing here listens for them.

```php
use Whilesmart\Automations\AutomationDispatcher;

// start runs for matching rules
app(AutomationDispatcher::class)->dispatch(
    'payment.succeeded',
    $payment->store,                      // owner
    ['amount' => $payment->amount],       // payload, matched against conditions
    $payment->paymentLink,                // optional subject
);

// advance the runs already waiting on an event (the customer's reply)
app(AutomationDispatcher::class)->resumeWaiting(
    'whatsapp.reply',
    $store,
    ['reply' => $message->body],
    $channel,
);
```

`dispatch()` returns the runs it started and emits `AutomationTriggered` per run;
a run that finishes emits `AutomationRunCompleted`, one that errors
`AutomationRunFailed`.

## Trigger registry

Describe the triggers a host exposes so a builder UI can list them, in
`config/automations.php`:

```php
'triggers' => [
    'payment.succeeded' => ['Payment succeeded', 'A payment reached a completed state'],
    'whatsapp.message_received' => ['WhatsApp message received'],
],
```

`GET /api/automations/triggers` returns the registered set.

## Endpoints

| Method | Path | Purpose |
|--------|------|---------|
| GET | `/api/automations` | List (filter by `trigger`, `status`, owner) |
| POST | `/api/automations` | Create a rule (steps or actions shorthand) |
| GET | `/api/automations/triggers` | List registered trigger sources |
| GET | `/api/automations/{automation}` | Show with steps |
| PUT/PATCH | `/api/automations/{automation}` | Update; bumps version, replaces steps |
| DELETE | `/api/automations/{automation}` | Delete |
| POST | `/api/automations/{automation}/activate` | Set active |
| POST | `/api/automations/{automation}/pause` | Set paused |
| GET | `/api/automations/{automation}/runs` | Audit the runs of a rule |
| GET | `/api/automation-runs/{run}` | Show a run |

## Run integrity

- A run freezes the step graph at start and walks that copy, so editing or
  deleting a rule never disturbs a run already in flight. `version` is stamped on
  each run for reference.
- Action steps run inline as the flow advances (fast for quick sends). A step
  marked `async: true` is instead executed by the agent-actions scheduler, with
  the run parked until `AgentActionExecuted` or `AgentActionFailed` resumes it.
