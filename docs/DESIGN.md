<!-- Copyright 2026 Fliega (https://github.com/Fliega). GNU GPL v3 or later. -->
# Design notes

## The parent attempt and the shadow usage

A multistage question is one question attempt in the quiz (the parent). Its stages are question attempts in
a second question usage, owned by `qtype_multistage` (the shadow usage). `start_attempt()` writes nothing: core
also starts questions in temporary usages, for example on the quiz editing page. The shadow usage is created in
the question's own context when the student first opens the question, registered in `qtype_multistage_shadows`
with the parent attempt id, and stored in the state by the page's first `sync` call. A usage made for an attempt
but not stored yet is reused instead of making another one.

Stage questions run with deferred feedback in the shadow usage. Locking a stage is
`process_action()` followed by `finish_question()`. A retry replaces the attempt in the same slot
(`add_question_in_place_of_other()`); reopening adds the stage again with `start_question_based_on()` so the
earlier answer is kept for editing.

## State

The parent stores its state as JSON in the step variable `state` (`_state` in the first step, where Moodle asks for the underscore; a regrade
leaves out such names in later steps):

| Field | Meaning |
|---|---|
| `shadow` | Shadow usage id |
| `active` | Active stage: `key`, `slot`, `tries`, `vars` at its start, `prevslot` of the previous try, `fraction` of the unlocked answer once the attempt is submitted |
| `history` | Locked stages: `key`, `title`, `slot`, `shadow`, `fraction` (null when it needs manual grading), `raw`, `clean`, `tries`, `weight`, `penalty` of the rule taken, `vars` at its start |
| `vars` | All variables so far |
| `backtracks` | Reopened stages |
| `rev` | Raised on every change. The page sends the value it was made from, and the web service refuses an outdated one, so a second window or a repeated request cannot act on a stage it has not shown |

`get_expected_data()` is empty, so a form post can never contain `state`. `is_same_response()` treats a
response without a state as unchanged, so quiz page saves and autosaves add no steps. The web service writes
new states with `process_action($slot, ['state' => ...])`; deferred feedback keeps them as steps, and
`process_finish()` grades the last one. Regrading replays the steps and therefore the same path.

The answer of a stage that was not locked is only in the shadow usage, which is not in a backup. When a quiz attempt is
submitted, an observer therefore writes its score as `fraction` into the stored state. It changes the stored value and adds no
step, because a new step would raise the sequence check of an open quiz page. Grading uses it only when the shadow usage
is missing.

The parent always uses deferred feedback (deferred CBM when the quiz asks for it): stage feedback is
handled by the question itself. With certainty-based marking, a save of the quiz page makes a step that holds the certainty
only. Grading then takes the state of the step before.

## Isolation of stage questions on the page

- Element ids and field names of stage questions contain the shadow usage id and the slot, so they are unique
  even with several multistage questions, or several stages of the same type, on one page.
- A stage question is never rendered twice on one page: a previous try is shown as answer, result and feedback.
  The builder warns when two stages use the same question.
- The stage area is never replaced in place. After `commit` or `reopen` the page is submitted to itself
  (quiz attempts and previews save all answers and return to the same page with `mdlscrollto`), or reloaded
  elsewhere. Every question type's JavaScript therefore initialises once on a fresh page, as in core. Replacing
  questions in place made some types (for example qtype_sc's strike-through) run their start-up code twice for
  the same ids and stop responding.
- The web service returns no HTML; the runtime only sends the active stage's own fields, and saves unlocked
  answers of other multistage questions on the page before the page is left.

## Grading

```
fraction = Σ(stage fraction − tries × retry penalty) × weight / D − penalties
D = weights of locked stages + active stage + heaviest path that could still follow
penalties = backtracks × backtrack penalty (reopen mode) + penalties of the rules taken
```

The active stage counts with its unlocked answer when the attempt ends. Weights come from the current
question version when the stage key still exists, so regrading applies changed weights. Results are
clamped to 0–1.

## Variables and adapters

Each locked stage exports `key.raw`, `key.clean`, `key.fraction` and its named exports. Rules can set
variables. Before a stage question is initialised, an adapter for its type puts the variables into the
question object: texts for every type, the full-mark answer for numerical and short answer, dataset
values for calculated (after initialisation), and question variables for STACK. Adapters run every time
the shadow usage is loaded, so nothing modified is stored. Other plugins can add adapters with the
`\qtype_multistage\hook\collect_adapters` hook.

## Question types without an adapter

Every installed question type can be a stage. Types without an adapter of their own, including third-party types,
use the generic adapter: variables in the question text and feedback, and the response summary as the raw value.
Error carried forward needs a type adapter; the builder warns when it is set for another type. When a stage's
question was deleted or its type is not installed, the student sees which stage is affected and is asked to tell
the teacher; the builder and the save check name the question and the missing type.

## Access

Question usages have no owner, so the activity decides. `local\access` accepts quiz attempts (own attempt,
in progress, before the due date) and question bank previews (the previewing user). Files of stage
questions are served through `qtype_multistage_question_pluginfile()`, which checks the owning attempt
the same way, for review as well.

## Clean-up

The scheduled task deletes shadow usages whose parent attempt is gone, usages never opened for seven days
(opening the question later makes a new one), and builder questions no stage uses for seven days.
