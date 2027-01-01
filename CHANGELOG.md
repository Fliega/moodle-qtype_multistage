<!-- Copyright 2026 Fliega (http://fliega.com). GNU GPL v3 or later. -->
# Changelog

## 1.1.4 (2027-01-01)

- Moodle XML: a scenario whose stage questions are not in the target question bank is no longer refused. Its stages, rules,
  weights and settings are imported as a draft, a message names the stages without a question, and the question can be used
  once they are filled.
- A stage is linked on import only to the one question of that bank with the same ID number and the same question type, and
  only if the importing person may use it. Before, the type, the permission and a second question with the same number were
  not checked.

## 1.1.3 (2027-01-01)

- Every template and stylesheet names its copyright holder and licence, as Moodle asks for. Nothing changes in use.

## 1.1.2 (2027-01-01)

Regrading a quiz can change marks: see the first two points.

- A stage that was left empty no longer makes 0 the right answer of the stage that carries its error forward.
- Numbers such as `0,125`, `.5 A`, `3x10^4` and `1.234,5` are carried forward with their real value. Regrade quizzes that use them.
- Small calculated values are shown as, for example, 1.5e-7 instead of 0.
- Locking and reopening a stage ask once after a double click, and say in plain words when the server does not answer.
- Builder: presets and imports run once, a definition with a mistake is kept and shown, a new key is used in all texts and calculations of the scenario, the keyboard stays at its place, and the search shows the last result.

## 1.1.1 (2026-12-31)

- Scenario builder: on narrow windows, the outer stages on the left of the map could not be reached. The map now scrolls to all of them.
- Review: a stage that is marked by a person said *Requires grading* although the teacher had marked the question. It now says *Marked with the whole question*.

## 1.1.0 (2026-12-27)

First stable version. The code is the same as in 1.0.14.

- All browser tests also run in Firefox now.

## 1.0.14 (2026-12-27)

- Scenario builder: the list "Go to" of a rule shows the key of each stage after its title, so that stages with the same
  title can be told apart.

## 1.0.13 (2026-12-26)

- Fixed: an attempt open in two windows, or a request sent twice on a bad connection, could lock the next stage empty,
  with no marks, before the student had seen it. With strict navigation this was final. An outdated page is now refused
  and loads again.
- Fixed: with certainty-based marking, a question got no marks when the page was saved after the last stage. After the
  update, a regrade of such a quiz gives the marks to finished attempts.
- Fixed: a calculated value that was too large, for example from the answer 1e300, erased all stages of the student. Such
  a value is now left empty.
- Fixed: an answer that could not be saved was lost without a warning when the student left the page. The page now waits
  for the saving, tries again, and asks before it is left with an unsaved answer.
- Fixed: when the session had ended, the attempt page and the scenario builder were replaced by the login page, and
  unsaved texts were lost. The page now stays open and shows a message.
- Fixed: titles of stages and names of new stage questions were cut at the character "<", as in "Dose for n<30", and the
  builder showed "&amp;" instead of "&" in names of questions.
- Fixed: a JSON scenario with a text as the answer of a numerical question stopped with a database error. The message now
  names the answer.
- Fixed: a new version of a question with an additional stage could not be used to regrade a quiz, and a version without a
  stage that attempts had used stopped the regrade of the whole quiz with an error. Stages can now be added. Attempts
  whose stage is missing keep their marks and are listed, the others are regraded. Attempts that Moodle 5.3 created in
  advance and nobody has opened begin with the start stage of the new version.
- Fixed: when a student stayed on the page after the warning about an unsaved answer, the next "Lock answer and continue"
  opened the page chosen before.
- Fixed: an answer that could not be locked was not sent again by itself, and was lost when the time of the quiz ended.
- Fixed: when a student locked a question and stayed on the page because another one was not saved, the buttons of the
  locked question could not be used any more.
- Fixed: when the server had stored an answer, but its reply was lost, the quiz could refuse the whole page, or an earlier
  answer that was typed again did not count.
- Fixed: links to pages of the course in the scenario text of a stage did not work after a restore or in a copy of the
  course. Copies made with an earlier version keep the broken links: restore them again, or correct the links in the
  question.
- Fixed: in the preset "Diagnostic branching tree", the titles "Follow-up on the best choice" and "Recovery" told students
  whether their first choice was right, also when marks and feedback were hidden. Both stages now have the same title and
  text; the names of their questions, which only teachers see, tell them apart. Existing questions are not changed: if one
  was made from this preset, please check the titles of its stages.
- Fixed: the response history showed "Saved: {$a}" until the first stage was locked.

## 1.0.12 (2026-12-25)

- Fixed: regrading a quiz restored from a backup took away the marks of a stage that the student had answered but not
  locked. The score of such a stage is now stored in the attempt when it is submitted. After the update a background task
  adds it to the attempts already on the site. Backup files made before that do not contain the score: make a new backup
  if the original course still exists, or do not regrade the restored copy.

## 1.0.11 (2026-12-25)

- Fixed: "Finish attempt" and "Next page" did nothing on the first click when the last answer had already been saved.
- Titles of stages and recorded answers with characters such as `&` are shown correctly.
- Layout: the label that shows whether a stage is ready is larger.

## 1.0.10 (2026-12-23)

- Fixed: "Finish attempt" and "Next page" only reloaded the page when they were pressed right after typing an answer.
- Fixed: regrading a quiz lost the stages a student had answered, and with them the marks of the question. The update
  prepares stored attempts for a regrade. Attempts that were regraded with an earlier version cannot be repaired; check
  the marks of such quizzes.
- Fixed: with PHP 8.3 or later, restoring any course or activity failed as soon as this plugin was installed, because
  of a wrong attribute in its restore class. A test now restores a multistage question from a backup file.
- Security: a restore no longer attaches a question that is not in the backup, unless the backup is from the same site
  and the person who restores it may use that question. Otherwise the stage stays without a question, and the log of the
  restore names it.
- Security: stages can only be answered where the quiz would accept an answer: not on earlier pages of a quiz with
  sequential navigation, and not without the right to attempt the quiz.
- Security: answers that a later stage shows appear exactly as typed. They are no longer read as Markdown, as a
  placeholder of the question type or as a script address in a link.
- Security: the privacy export shows marks and feedback of stages only if the quiz shows them to the student.
- Files in stage questions follow the checks of the quiz, and files of the stage feedback stay hidden while the feedback is.
- The page that closes the question editor in the builder checks the session key.

## 1.0.9 (2026-12-12)

- Fixed "Lock answer and continue" staying disabled the first time a student opened the question. The page
  syncs the new stage state on that first visit, and the buttons were only enabled again after an error.
  Leaving the page and coming back worked around it.
- The problem list in the builder ("Check" and "to fix") was hard to read: grey links on a red background.
  Warnings now show on a yellow background, errors on red, both with the dark text colour Bootstrap pairs with
  that background, in light and dark mode.
- Requires Moodle 5.1. Moodle 5.0 is no longer supported; CI runs on 5.1 to 5.3.

## 1.0.8 (2026-12-12)

- Submitting a quiz with stages left is supported and documented: locked stages count, an unlocked answer in the
  active stage counts as it is, stages not reached count as zero. The question shows as "Incomplete answer".
- In the last minute of a timed quiz every change is saved at once, because the quiz timer submits the page
  without a submit event.
- Tests for finishing with stages left and for a question that was never answered.

## 1.0.7 (2026-12-12)

- Stage questions are isolated on the page. After locking or reopening a stage, the page is saved and reloaded
  (other answers and the scroll position are kept) instead of replacing the stages in place. Question type
  scripts start once per page, so interactions keep working when the same type is used in several stages
  (for example qtype_sc's strike-through stopped working in the second stage).
- A previous try is shown as answer, result and feedback instead of a second copy of the same question.
- The builder warns when two stages use the same question.
- The web service no longer returns HTML or JavaScript.

## 1.0.6 (2026-12-12)

- Fixed "get_class(): Argument #1 must be of type object, null given" when a stage was locked: the web service now
  prepares the page as core's fragment service does (URL, header, then collecting JavaScript) and ends the collection
  afterwards.

## 1.0.5 (2026-12-12)

- Fixed "Template JS contains a script tag" after locking a stage: the JavaScript the server collects for the new
  stage comes as script blocks (as with core fragments); the page now runs the code inside them and loads external
  scripts, as core/fragment does.

## 1.0.4 (2026-12-12)

- Fixed "Call to undefined method question_attempt::has_steps()": that method is protected in core; the number of
  steps is used instead.
- The XML import no longer calls the protected qformat_default::error(); a stage question that cannot be found is
  reported with a notification.
- Every core method the plugin calls was checked for existence and public visibility in Moodle 5.0 and 5.3.

## 1.0.3 (2026-12-12)

- Fixed "Class question_engine not found" when a stage was saved or locked: web service, cron, privacy and file
  requests now load the question engine (questionlib.php) and, for quizzes, mod/quiz/locallib.php themselves.

## 1.0.2 (2026-12-12)

- Fixed "Class qtype_multistage\\local\\adapter\\adapter\\numerical not found": the adapter registry referred to its
  classes through a wrong alias.
- Starting a question no longer writes anything. Core starts questions in temporary usages (for example on the quiz
  editing page); the stage usage is now created when the student first opens the question, and reused after that.
- Clear messages when a stage cannot be used: deleted question, question type not installed (often a third-party
  type), question that fails to load, or no access. Students see which stage is affected and are asked to tell their
  teacher; the builder and the save check name the question and the missing type.
- Question types without an adapter of their own (for example third-party types) work through the generic adapter.
  The builder warns when error carried forward is set for such a type, since only texts receive variables there.
- A broken adapter added by another plugin through the hook is skipped with a developer message.

## 1.0.1 (2026-12-12)

- Upgrade repairs sites that had tables of an earlier, different multistage build: old tables are kept under
  qtype_msold_* and the plugin tables are created again ("null value in column correctfeedback").
- The builder gets its settings from a data attribute instead of a long js_call_amd() argument (debugging warning).
- Clearer validation: every problem is shown next to its field and on the stage in the flow map, with a list
  that jumps to the field. New checks for empty and duplicated names, rules that are never reached, empty rule
  values, scores out of range, invalid patterns, loops and stages without weight. Errors found on save are shown
  in the builder, naming the stage by its title.
- A question without stages shows a notice instead of failing.

## 1.0.0 (2026-12-12)

First release.

- Stages from any question type, run in a hidden question usage per attempt.
- Scenario builder with flow map, stage inspector, bank picker, in-place question editor, presets and JSON import/export.
- Branching rules, variables, calculations and error carried forward (numerical, short answer, calculated, STACK).
- Strict, reopen-with-penalty and free navigation; immediate or silent stage feedback with retries.
- Weighted, final-stage and optimal-path grading; manual grading for essay stages.
- Web services, events, privacy provider, backup and restore, cleanup task.
- Moodle 5.0 to 5.3.
