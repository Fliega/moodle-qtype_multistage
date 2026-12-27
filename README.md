# Multistage question type for Moodle

A question type for branching, step-by-step scenarios that are built from existing questions of the question bank.

[![CI](https://github.com/Fliega/moodle-qtype_multistage/actions/workflows/ci.yml/badge.svg?branch=main)](https://github.com/Fliega/moodle-qtype_multistage/actions/workflows/ci.yml)
[![Release](https://img.shields.io/github/v/release/Fliega/moodle-qtype_multistage?include_prereleases&label=release)](https://github.com/Fliega/moodle-qtype_multistage/releases)
![Moodle 5.1 to 5.3](https://img.shields.io/badge/Moodle-5.1%20to%205.3-f98012)
[![License: GPL v3 or later](https://img.shields.io/badge/license-GPL--3.0--or--later-blue)](LICENSE)

[Features](#features) · [Compatibility](#compatibility) · [Quality](#quality) · [Installation](#installation) ·
[JSON import](docs/json-import.md) · [Design notes](docs/DESIGN.md) · [Changelog](CHANGELOG.md) · [Support](SUPPORT.md)

![Second stage of a quiz attempt, below the locked first stage](docs/screenshots/attempt.png)

## Overview

A multistage question takes one quiz slot through several stages. Each stage is an ordinary question from the question
bank, of any installed type, for example multiple choice, numerical, drag and drop, STACK, CodeRunner or essay. When a
student locks a stage, branching rules choose the next one from the answer and the score, and variables carry earlier
answers into later stages. A mistake in an early calculation can be carried forward, so it is not counted again in every
later stage.

The question type is intended for case studies, clinical or technical triage, multi-part calculations and other problems in
which one decision shapes the next. Stages run in a hidden question usage, so every question keeps its own rendering,
JavaScript and grading.

> **Status:** This is a beta release. Test it on a staging site before using it in production.

## Features

### Scenario builder

- Flow map of the stages next to an inspector with title, weight, retries, narrative, question, error carried forward,
  exported variables and rules
- Stage questions from any question bank of the course, or created in place
- Presets, and JSON import and export
- Validation while editing: empty or duplicated names, rules that are never reached, invalid values and patterns, loops
  and unreachable stages are marked next to the field and in the flow map. The server checks the same rules on save.

### Branching and variables

- Rules: always, score at least or below a value, answer matches a pattern, or an expression over the variables. The
  first match applies. Rules can set variables and carry a penalty.
- Variables for every stage (`{{s1.clean}}`, `{{s1.raw}}`, `{{s1.fraction}}`), named exports (answer, pattern match or
  calculation) and values set by rules. `{{= lag_sec * 1200}}` calculates in place.
- Error carried forward: a stage can compute its correct answer from earlier stages. Numerical and short answer questions
  receive the computed key, calculated questions take stage variables with the names of their wildcards, and STACK
  questions receive numeric variables before their question variables.

### Attempts

- Navigation modes: strict (locked stages stay locked), reopen with penalty, or free
- Feedback modes: immediate score and feedback per stage with optional retries, or silent progression for exams
- Regrading repeats the stored path and applies changed weights

## Screenshots

**Review of a finished attempt**

![Review of a finished attempt with all stages](docs/screenshots/review.png)

| Scenario builder | Rules and variables |
| --- | --- |
| ![Flow map and stage inspector](docs/screenshots/builder.png) | ![Branching rules with variables](docs/screenshots/builder-rules.png) |
| **Validation** | **Question picker** |
| ![Problems marked on the map, next to the fields and in a list](docs/screenshots/builder-validation.png) | ![Choosing a stage question from the question bank](docs/screenshots/builder-bank.png) |

**Attempt in the dark theme**

![Quiz attempt with two stages in the dark theme](docs/screenshots/attempt-dark.png)

## Compatibility

| | |
| --- | --- |
| Component | `qtype_multistage` |
| Install path | `public/question/type/multistage` |
| Moodle | 5.1 to 5.3 LTS |
| PHP | 8.2 or later, as required by the Moodle release (8.3 or later for Moodle 5.2 and 5.3) |
| Databases | PostgreSQL and MariaDB (tested) |
| Release | 1.0.13 (beta) |
| Dependencies | None. The question types used as stages have to be installed. |

Moodle 5.0 and earlier are not supported. Cron has to run for the daily cleanup task.

## Quality

| What | How much, version 1.0.13 |
| --- | --- |
| Unit tests | 192 tests with 738 checks, on Moodle 5.3 (PostgreSQL, MariaDB) |
| Browser tests | 14 scenarios with 247 steps in Chrome on Moodle 5.3, with accessibility checks |
| Grading | 3,000 random paths through 250 random questions compared with a separate calculation, 750 of them regraded |
| Trial with realistic data | 300 students, 5 questions with all navigation and grading modes, 3,460 actions, 1,500 marks compared with marks calculated by hand; regrading, backup and two restores, copy, course reset, deletion of personal data |
| Stages | Eleven question types of Moodle as stages of one question, answered in the browser |
| Quiz behaviours | 207 attempts with nine behaviours, among them certainty-based marking |
| Load | 60 students lock a stage at the same moment: median 0.6 seconds |
| Outages | Server refuses, answers after 6 seconds or not at all, ended session, lost replies, second window, repeated requests |
| Security | All web services called by every role, for attempts of other people, with wrong and very large values |

Not tested: Firefox and Safari, screen readers, STACK and CodeRunner questions as stages, and more than 60 students who act
at the same moment. The figures do not replace a trial on your own site. The
[test plan](https://github.com/Fliega/moodle-qtype_multistage/blob/main/docs/TEST_PLAN.md) describes all cases, the test
data and the measured times.

## Installation

1. Download the ZIP file from the [releases page](https://github.com/Fliega/moodle-qtype_multistage/releases) and upload
   it under *Site administration > Plugins > Install plugins*. Alternatively, copy the plugin to
   `public/question/type/multistage`.
2. Open *Site administration > Notifications* and complete the installation.
3. Optional: set defaults for new questions, see [Configuration](#configuration).

If the site had an earlier, different build of a multistage question type, the upgrade keeps its tables under the names
`qtype_msold_*` and creates the tables of this plugin again. Questions from that build show a notice until they are edited
and given stages.

## Configuration

*Site administration > Plugins > Question types > Multistage*. All settings are defaults for new questions.

| Setting | Default | Options |
| --- | --- | --- |
| Navigation | Strict | Strict, reopen with penalty, free |
| Stage feedback | Immediate | Immediate, silent |
| Grading | Weighted sum of stages | Weighted sum, final stage only, weighted sum with optimal path bonus |
| Error carried forward | Dynamic | Dynamic (graded against the student's own earlier results), strict (answer stored in the question) |

## Quick start

1. In a question bank, create a question of the type *Multistage*.
2. In the builder, select the first stage, then *Choose from bank* or *Create new*.
3. Add stages, connect them with rules, and save. The builder shows what is still missing.
4. Add the question to a quiz. Any quiz behaviour can be used. The question itself always uses deferred feedback and
   gives stage feedback according to its own setting.

Scenarios can also be imported as JSON, see [docs/json-import.md](docs/json-import.md).

## Grading

| Method | Mark |
| --- | --- |
| Weighted sum | Each stage counts with its weight |
| Final stage only | Score of the final stage, zero if the end was not reached |
| Weighted sum with optimal path bonus | Weighted sum, multiplied when all stages passed are marked as optimal path. The mark never exceeds 100%. |

- Stages that were not reached count as zero, measured against the heaviest path that could still follow. Stopping early
  therefore does not raise a grade.
- Penalties for retries, reopened stages and penalised rules are deducted in every method.
- Stages that need manual grading, such as essays, send the question to manual grading.

Students may submit the quiz at any time, also with stages left. Locked stages count with their scores. With the weighted
methods, an unlocked answer in the active stage counts as it is. The quiz shows such a question as *Incomplete answer*; a
question that was never answered is *Not answered*. Unlocked answers are saved two seconds after the student stops typing,
before the page is left, and at once in the last minute of a timed quiz. If an answer cannot be saved, the page says so,
tries again every ten seconds, and asks before it is left.

An attempt can be open in several windows, but only the window with the current stage can save. The others load again.

## Web services

All functions are AJAX functions for logged-in users.

| Function | Purpose |
| --- | --- |
| `qtype_multistage_advance_stage` | Saves, locks, retries or reopens a stage. Parameters: `qubaid`, `slot`, `action` (`sync`, `draft`, `commit`, `reopen`), optional `stagekey`, `formdata` and `rev`. `rev` is the revision of the state the page was made from; a request with another one is refused as out of date. Returns the new `sequencecheck`, the `outcome`, a `message` and whether the question has ended. Only the student of an open attempt may call it. |
| `qtype_multistage_search_questions` | Finds stage questions. Parameters: `contextid`, optional `query` and `qtype`. Returns up to 50 latest, ready questions from the banks of the course that the user can use. |
| `qtype_multistage_create_child` | Creates a hidden stage question. Parameters: `contextid`, `blueprint` (JSON, for multichoice, truefalse, shortanswer, numerical and essay). |

## Security and privacy

- The question type adds no capabilities. Authoring uses the core question capabilities: the builder needs
  `moodle/question:add`, and `moodle/question:useall` for the search in question banks. Answering checks the activity that
  owns the attempt.
- The browser never submits the stage state. Only the server writes it, after it graded the stage.
- Expressions run in a parser of the plugin. `eval()` is not used.
- Stage answers are question attempts in hidden usages owned by the plugin. The privacy provider exports and deletes them
  per user and context, and exports the default settings of teachers. The parent attempt is handled by the quiz.

## Backup and restore

Questions, stages and rules are backed up with the question bank, and stage questions are mapped to their restored copies.
A stage question that is not in the backup is kept only on the same site and if the person restoring may use it.
Otherwise the stage is left without a question, and the restore log names it. Restored attempts keep their grades and show
the recorded answer of each locked stage. The hidden stage usages are not part of a backup.
The score of a stage that was answered but not locked is stored with the attempt, so a regrade of the copy keeps it.

## Accessibility

The builder can be used with the keyboard alone. Controls are labelled, changes are announced, and the focus moves to the
new stage. The dark mode of Boost is supported.

## Known limitations

- Multistage, random and random short-answer matching questions cannot be used as stages.
- Stages are answered in quizzes and question bank previews. Other activities that use the question engine are refused
  until an access check is added for them.
- After a restore, locked stages of old attempts show the recorded answer summary instead of the full question.
- Questions created in the builder are hidden in the bank. With *Show hidden questions*, they appear in the category
  *Multistage sub-questions*.
- Moodle XML contains the stage questions only as references with their ID numbers. Questions created in the builder have
  none, so an import on another site is refused with a message. Use backup and restore instead.
- The editing window for a stage question is the normal question editor inside a dialogue. Some question types with heavy
  editors may need more room.
- Regrading applies changed weights and penalties to the stored stage scores. A change to the grading of a stage question
  itself is not applied to locked stages.
- Attempts that were regraded with a version before 1.0.10 may have lost stages and cannot be repaired.
- Backup files made with a version before 1.0.12 do not contain the score of a stage that was answered but not locked. A
  regrade of attempts restored from them gives that stage no marks.
- Statistics and response analysis treat the multistage question as one question.
- The Moodle app is not supported.

## Roadmap

- Moodle app support
- Response analysis per stage and path in the quiz statistics report
- Export of the flow map as a text diagram for course documentation
- More adapters for error carried forward (formulas, CodeRunner test parameters)

## Support and contributing

- Questions, bug reports and feature requests: [SUPPORT.md](SUPPORT.md)
- Security problems: [SECURITY.md](SECURITY.md)
- Development and pull requests: [CONTRIBUTING.md](CONTRIBUTING.md)
- Version history: [CHANGELOG.md](CHANGELOG.md)

## License

Copyright 2026 [Fliega](https://github.com/Fliega). Licensed under the [GNU General Public License v3 or later](LICENSE).
Provided without warranty; use at your own risk.
