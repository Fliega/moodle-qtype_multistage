<!-- Copyright 2026 Fliega (https://github.com/Fliega). GNU GPL v3 or later. -->
# Multistage question (qtype_multistage)

Branching, step-by-step scenarios built from the questions you already have.

![Moodle 5.1–5.3](https://img.shields.io/badge/Moodle-5.1%E2%80%935.3-f98012)
![PHP 8.2+](https://img.shields.io/badge/PHP-8.2%2B-777bb4)
![CI](https://github.com/Fliega/moodle-qtype_multistage/actions/workflows/ci.yml/badge.svg)
![License GPL v3](https://img.shields.io/badge/license-GPL%20v3-blue)

A multistage question puts one quiz slot through several stages. Each stage is an ordinary question from the
question bank, of any installed type: multiple choice, numerical, drag and drop, STACK, CodeRunner, essay.
When a student locks a stage, branching rules choose the next one from the answer and the score, and
variables carry earlier answers into later stages. A mistake in an early calculation can be carried forward,
so it is not counted again in every later stage.

It is meant for case studies, clinical or technical triage, multi-part calculations and any problem where
one decision shapes the next.

## Features

- **Any question type as a stage.** Stages run in a hidden question usage, so every question keeps its own
  rendering, JavaScript and grading. Pick questions from any bank of the course, or create new ones in place.
- **Scenario builder.** A flow map of the stages next to an inspector for the selected stage: title, weight,
  retries, narrative, question, error carried forward, exported variables and rules. Presets, JSON import
  (for example a blueprint written with an AI assistant) and JSON export.
- **Validation as you type.** Empty or duplicated keys, titles and variable names, rules that can never be
  reached, empty or out-of-range rule values, invalid patterns, loops and unreachable stages are marked next to
  the field and on the stage in the flow map. A list of all problems jumps to each field. The server checks the
  same rules on save and the builder shows its messages.
- **Branching rules.** Always, score at least / below, answer matches a pattern, or any expression over the
  variables. Rules can set variables and carry a path penalty. First match wins.
- **Variables.** `{{s1.clean}}`, `{{s1.raw}}` and `{{s1.fraction}}` for every stage, named exports
  (answer, pattern match or calculation) and values set by rules. `{{= lag_sec * 1200}}` calculates in place.
  Typing `{{` in the builder lists the variables.
- **Error carried forward.** A stage can compute its correct answer from earlier stages. Numerical and short
  answer questions get the computed key; calculated questions take stage variables with the names of their
  wildcards; STACK questions receive numeric variables in front of their question variables.
- **Navigation modes.** Strict (locked stays locked), reopen with penalty, or free practice.
- **Feedback modes.** Immediate score and feedback per stage with optional retries, or silent progression
  for exams.
- **Grading.** Weighted sum, final stage only, or weighted sum with an optimal-path bonus. Unreached stages
  count as zero against the heaviest path that could still follow, so stopping early never inflates a grade.
  Manually graded stages (essay) send the question to manual grading.
- **Safe by design.** The browser never submits the stage state: only the server writes it, after it graded
  the stage. Expressions run in a small parser of their own, never in `eval()`.
- **Regrading.** The path is stored in the attempt, so regrading repeats it and applies changed weights.
- **Accessible.** Keyboard-only builder, labelled controls, live announcements, focus moves to the new
  stage, Boost dark mode.

## Screenshots

| Student attempt | Review |
|---|---|
| ![Stage 2 of a quiz attempt](docs/screenshots/attempt.png) | ![Review of a finished attempt](docs/screenshots/review.png) |

| Scenario builder | Rules and variables |
|---|---|
| ![Flow map and stage inspector](docs/screenshots/builder.png) | ![Branching rules with variables](docs/screenshots/builder-rules.png) |

![Validation: problems marked on the map, next to the fields and in a list](docs/screenshots/builder-validation.png)

![Choosing a stage question from the bank](docs/screenshots/builder-bank.png)

## Requirements

- Moodle 5.1 to 5.3 (PHP 8.2 or later; 5.2 and 5.3 need PHP 8.3). Older versions are not supported.
- The question types you want to use as stages.
- Cron, for the cleanup task.

## Installation

1. Copy this folder to `public/question/type/multistage`.
2. Visit *Site administration > Notifications* and upgrade.
3. If the site had an earlier, different build of a multistage question type, the upgrade keeps its tables
   under the names `qtype_msold_*` and creates this plugin's tables again. Questions from that build show a
   notice until they are edited and given stages.
4. Optional: set site defaults under *Site administration > Plugins > Question types > Multistage*.

### Quick start

1. In a question bank, create a question of type *Multistage*.
2. In the builder, select the first stage, then *Choose from bank* or *Create new*.
3. Add stages, connect them with rules, and save. The builder shows what is still missing.
4. Add the question to a quiz. Any quiz behaviour works; the question always uses deferred feedback
   for itself and gives stage feedback according to its own setting.

## How it works

The question keeps a small JSON state in its attempt steps (`_state` in the first, `state` in later ones): locked stages with their score
and answer summary, the active stage and the variables. Stage questions are attempted in a hidden question
usage owned by this plugin. When a student locks a stage, the web service `qtype_multistage_advance_stage`
grades the stage, follows the rules, starts the next stage and stores the new state as a step of the
quiz attempt. The quiz then grades the multistage question from that state. See
[docs/DESIGN.md](docs/DESIGN.md) for the details.

After a stage is locked or reopened, the page is saved and reloaded the way the quiz stays on a page (other
answers on the page are kept, and so is the scroll position). Question types start their JavaScript once per
page, as in a normal quiz, so stages of any type keep working, also when the same type appears in several
stages or several multistage questions share a page. A previous try of a stage is shown as answer, result and
feedback, not as a second copy of the question.

Students may submit the quiz at any time, also with stages left. Locked stages count with their scores, an
unlocked answer in the active stage counts as it is, and stages not reached count as zero (measured against
the heaviest path that could still follow). The quiz shows such a question as "Incomplete answer"; a question
that was never answered is "Not answered".

Unlocked answers in the active stage are saved two seconds after the student stops typing, before the page is
left, and at once in the last minute of a timed quiz.

## Capabilities and roles

The question type adds no capabilities. Authoring uses the core question capabilities
(`moodle/question:add`, `moodle/question:useall`, `edit`); answering checks the activity that owns the
attempt. Quiz attempts and question bank previews are supported.

## Web services

All are AJAX functions for logged-in users.

| Function | Purpose |
|---|---|
| `qtype_multistage_advance_stage` | `qubaid`, `slot`, `action` (`sync`, `draft`, `commit`, `reopen`), optional `stagekey` and `formdata`. Returns the new `sequencecheck`, the `outcome`, a `message` and whether the question has ended. Only the student of an open attempt may call it. |
| `qtype_multistage_search_questions` | `contextid`, optional `query` and `qtype`. Returns up to 50 latest, ready questions from the banks of the course the user can use. |
| `qtype_multistage_create_child` | `contextid`, `blueprint` (JSON, for multichoice, truefalse, shortanswer, numerical and essay). Creates a hidden stage question. |

Example blueprint stage for the JSON import:

```json
{"stages": [
  {"key": "s1", "title": "Triage", "initial": 1, "weight": 1,
   "question": {"qtype": "multichoice", "name": "Immediate action", "text": "Choose your first action.",
                "answers": [{"answer": "Fail over to the replica", "fraction": 1},
                            {"answer": "Scale up the primary", "fraction": 0}]},
   "transitions": [{"to": "s2", "type": "response_regex", "value": "fail ?over",
                    "setvars": [{"name": "budget_left", "expr": "1800"}]},
                   {"to": "s2", "type": "always", "penalty": 0.1}]},
  {"key": "s2", "title": "Recovery", "weight": 2, "ecf": "45 * 1200",
   "intro": "You have ${{budget_left}} left.",
   "question": {"qtype": "numerical", "name": "Orphaned transactions", "text": "How many?",
                "answers": [{"answer": "54000", "fraction": 1, "tolerance": 1000}]}}
]}
```

## Privacy

Stage answers are question attempts in hidden usages owned by this plugin. The privacy provider exports
and deletes them per user and context, and exports the teacher's default settings. The parent attempt is
handled by the quiz.

## Backup and restore

Questions, stages and rules are backed up with the question bank; stage questions are mapped to their
restored copies. A stage question that is not in the backup is kept only on the same site and if you may use it;
otherwise the stage is left without a question and the restore log names it. Restored attempts keep their grades and show the recorded answer of each locked stage.
The hidden stage usages themselves are not part of a backup.

## Known limitations

- Stages are answered in quizzes and question bank previews. Other activities that use the question
  engine are refused until an access check is added for them.
- After a restore, locked stages of old attempts show the recorded answer summary instead of the full
  question.
- Questions created in the builder are hidden in the bank; with *Show hidden questions* they appear in
  the category *Multistage sub-questions*.
- The editing window for a stage question is the normal question editor inside a dialogue; some
  question types with heavy editors may need more room.
- Regrading applies changed weights and penalties to the stored stage scores. A change to a stage
  question's own grading is not re-applied to locked stages.
- Statistics and response analysis treat the multistage question as one question.
- The Moodle app shows the question only after a mobile add-on is written (see roadmap).

## Roadmap

- Moodle app support.
- Response analysis per stage and path in the quiz statistics report.
- Optional Mermaid-style export of the flow map for course documentation.
- More adapters for error carried forward (formulas, CodeRunner test parameters).

## Contributing

Issues and pull requests are welcome. Run `moodle-plugin-ci` (see `.github/workflows/ci.yml`) before
submitting.

## License

GNU GPL v3 or later. Author: [Fliega](https://github.com/Fliega).

Use at your own risk.
