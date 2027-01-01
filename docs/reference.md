# Multistage: reference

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

## Compatibility

| | |
| --- | --- |
| Component | `qtype_multistage` |
| Install path | `public/question/type/multistage` |
| Moodle | 5.1 to 5.3 LTS |
| PHP | 8.2 or later, as required by the Moodle release (8.3 or later for Moodle 5.2 and 5.3) |
| Databases | PostgreSQL and MariaDB (tested) |
| Release | 1.1.3 |
| Dependencies | None. The question types used as stages have to be installed. |

Moodle 5.0 and earlier are not supported. Cron has to run for the daily cleanup task.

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
- Moodle XML contains stages, rules and settings, and the stage questions only as references with ID number and type. On
  import, a stage is linked if the target question bank has exactly one such question and the importing person may use it.
  Otherwise the stage stays empty and the scenario is saved as a draft, which no quiz can use until the stages are filled.
  Questions created in the builder have no ID number. Stage questions in the same file are not found either, because Moodle
  reads the whole file before it saves the first question: import them first. Backup and restore moves everything.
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
