# Test plan

Tester: ______  Date: ______  Version: ______  Moodle: ______  Database: ______  Browser: ______

## Setup

- Moodle 5.1 to 5.3 with the PHP version it needs, PostgreSQL or MariaDB, on a site that is only for testing
- The plugin in `public/question/type/multistage`, installed under *Site administration > Notifications*
- *Site administration > Development > Debugging* on DEVELOPER, and `composer install` in the folder of Moodle. The script
  below needs both.
- Cron, or `php admin/cli/cron.php` by hand
- Chrome or Firefox, and the phone view of the browser with 390 pixels width

From the folder `public` of Moodle:

```bash
php question/type/multistage/tests/real/seed.php --students=300 --password=choose-one
```

The script takes about a minute. It prints how many marks differ from the expected ones, the address of the quiz and the
names of the people. Delete the course afterwards to remove everything except the people.

## Test data

| Data | Content |
|---|---|
| Course | "Trial A & B (multistage)", six separate groups, among them `Lab "B" & <i>co</i>` |
| Students | 300, names such as `<b>Ann</b>`, D'Arcy, 李 and Мария; every fiftieth is in no group |
| `...teacher` | teacher, sees all groups |
| `...tutor` | non-editing teacher, only in `Lab "B" & <i>co</i>` |
| `...nogroup` | non-editing teacher without a group |
| Quiz "Multistage: all modes" | 5 questions, three on the first page, one finished attempt per student |

| Question | Setting | Path | Mark |
|---|---|---|---|
| Database outage | strict, feedback after each stage, one retry with a penalty of 0.1, errors are carried forward | 45, then 54000 | 1 |
| | | 40 twice, then 48000 (right for 40 minutes) | 0.8 |
| | | 1 twice: another branch with a penalty of 0.1, then 1 | 0.5667 |
| | | 45 typed, not locked | 0.3333 |
| Dose for n<30 & "Müller" | strict, silent, three stages with weights 1, 2, 1 | 250, 5, slowly | 1 |
| | | 200, then 4 (right for 200 mg), slowly | 0.75 |
| Chest pain | free navigation, bonus of 1.2 for the best path | ECG & blood, monitor, 7 | 1 |
| | | ECG & blood, watch, 7 | 0.6 |
| | | SpO2 <92 %, oxygen, 1 | 0.525 |
| Budget | reopening costs 0.15, only the last stage counts | true, 900 | 1 |
| | | false, 300 | 0.9 |
| | | false, reopened, true, 900 | 0.85 |
| Report | short answer, then an essay | replication lag, any text | waits for the teacher |
| | | something else | 0 |

All paths are in `tests/real/sample_data.php`.

## Automatic tests

| What | Command | Passed when |
|---|---|---|
| Unit tests | `vendor/bin/phpunit --testsuite qtype_multistage_testsuite` | no failures |
| One test | `vendor/bin/phpunit --filter test_outdated_page` | no failures |
| Browser tests | `php admin/tool/behat/cli/run.php --tags=@qtype_multistage` | all scenarios pass |
| JavaScript tests | `node --test 'tests/js/*.test.mjs'` in the folder of the plugin, Node 22.15 or newer | no failure |
| Style | `moodle-plugin-ci phpcs --max-warnings 0` | no output |
| JavaScript and styles | `npx grunt amd stylelint` in the plugin | no changes in `amd/build` |

Cases marked (automatic) are also covered by one of these tests. Try them by hand after changes to the page.

## Short round

- [ ] TP-01 Add a question of type *Multistage*, choose a preset. The flow map shows the stages, no problem is listed.
- [ ] TP-02 Preview "Database outage", type 45, lock the stage. "Data recovery" follows and shows the money left. (automatic)
- [ ] TP-03 Type 54000 and lock. "You have completed all stages of this question." (automatic)
- [ ] TP-04 Type an answer and wait. "Answer saved." appears after about two seconds. (automatic)
- [ ] TP-05 Type an answer, press *Next page*, come back. The answer is still there and the stage is not locked.
- [ ] TP-06 Finish a quiz with one stage left. The locked stages count, the open one counts as it is. (automatic)
- [ ] TP-07 Add a stage that no rule leads to and save. The form names the stage. (automatic)
- [ ] TP-08 Choose a stage question from the bank, create another one in place, edit it in the dialogue.
- [ ] TP-09 Export the scenario as JSON and import it into a new question.
- [ ] TP-10 Open an attempt, a review and the form with 390 pixels width. Nothing is cut off, the map scrolls.
- [ ] TP-11 The same pages in the dark theme, with a look at the browser console. No errors of the plugin.
- [ ] TP-12 Run *Clean up unused multistage data* under *Scheduled tasks*. It ends without an error.

## Working through stages, as a student

- [ ] TP-20 "Database outage": 40, *Try again*, 40, then 48000. The last stage is right, because it uses the 40 minutes of
  stage 1. (automatic)
- [ ] TP-21 "Dose": lock all stages. No score and no feedback appears before the review opens.
- [ ] TP-22 "Chest pain": choose *SpO2 <92 %*. The next stage says "You chose *SpO2 <92 %*." with exactly these signs.
  (automatic)
- [ ] TP-23 "Chest pain": reopen the first stage. The later stages are gone, the earlier answer is selected. (automatic)
- [ ] TP-24 "Budget": answer false, reopen, answer true, then 900. The mark is 85 %.
- [ ] TP-25 "Database outage": there is no button to reopen a stage. (automatic)
- [ ] TP-26 "Report": type `Replica <b>n<30</b>`. The next stage and the review show it as text.
- [ ] TP-27 Answer 1e300 where a variable is calculated from the answer. The variable is empty, the stage stays in the
  attempt. (automatic)
- [ ] TP-28 Use essay, multiple choice with several answers, matching and drag and drop as stages. Each one works after the
  stage before was locked.
- [ ] TP-29 Work through a question with the keyboard only. The focus moves to the new stage.
- [ ] TP-13 Leave the first stage empty and lock it. In a next stage with an error carried forward, 0 is wrong and the answer
  of the teacher is right. (automatic)
- [ ] TP-14 Carry `0,125 m`, `.5 A` and `3x10^4` forward. The next stage shows 0.125, 0.5 and 30000 in its calculation.
  (automatic)

## Quiz settings

- [ ] TP-30 Use each behaviour of the quiz once. The marks are the same with all of them except certainty-based marking.
- [ ] TP-31 Certainty-based marking: lock both stages of "Database outage" right, choose "Quite sure", go to the next page
  and finish. The question gets three times its marks. (automatic)
- [ ] TP-32 Certainty-based marking: choose the certainty first, then lock the stages. The same mark. (automatic)
- [ ] TP-33 Sequential navigation: a stage on an earlier page can no longer be changed from a second window. (automatic)
- [ ] TP-34 Time limit: type an answer and let the time pass. The answer counts, nothing more can be locked.
- [ ] TP-35 Hide marks, feedback and right answers in the review options. The stages in the review hide them as well.
  (automatic)

## Two windows, outages

- [ ] TP-40 Open the attempt in two tabs and lock stage 1 in the first. Type and lock in the second. A message appears, the
  page loads again and shows stage 2. Nothing was locked. (automatic)
- [ ] TP-41 Press *Lock answer and continue* and confirm several times quickly. One stage is locked.
- [ ] TP-42 Switch off the network and type an answer. "Not saved" appears next to the stage, and the answer is saved within
  ten seconds after the network is back.
- [ ] TP-43 Switch off the network, type an answer and press *Next page*. The page asks after the first click. *Cancel* keeps the
  answer.
- [ ] TP-44 Slow the network down to six seconds, type an answer and press *Next page* at once. The page waits and leaves
  after the answer was saved.
- [ ] TP-45 Let the server hang. After a minute the page asks whether to leave without saving.
- [ ] TP-46 End the session in another tab, then type an answer. A message says that it was not saved, the page stays.
  (automatic)

- [ ] TP-47 Switch off the network, type an answer, press another question in the quiz navigation and then *Cancel*. Switch
  the network on and lock the answer. The same page shows the next stage. (automatic)
- [ ] TP-48 Lock an answer and drop the reply of the server (in the developer tools of the browser, or with a proxy). Close
  the message and press *Next page*. The quiz accepts the page, and stage 2 is there afterwards. The same with *Reopen*,
  also after the last stage. (automatic)
- [ ] TP-49 Type 45 and wait for "Answer saved", type 40 and drop the reply, type 45 again and finish. 45 counts.
  (automatic)

- [ ] TP-55 Type an answer, switch off the network and lock it. Close the message and switch the network on. "Answer saved"
  appears within ten seconds. With a time limit, the answer counts when the time ends. (automatic in part)
- [ ] TP-56 Put two multistage questions on one page. Type an answer in the second, end the session in another tab, then
  lock the first. Press *Cancel* in the warning. The buttons of both questions can still be used. (automatic)
- [ ] TP-36 Press *Lock answer and continue* twice quickly. One question appears. (automatic)
- [ ] TP-37 Switch the network off, lock a stage and confirm. The message says that the server did not answer; the button
  works after the network is back. (automatic)

## What students may see

- [ ] TP-50 Look into the page source at the first stage. There is no text of a later stage, no rule and no right answer.
- [ ] TP-51 Add an image to a later stage. Its address is refused until the stage is reached. (automatic)
- [ ] TP-52 Call `qtype_multistage_advance_stage` for the attempt of somebody else, as student, tutor and teacher. Refused.
  (automatic)
- [ ] TP-53 Call it for a finished attempt, without the session key, with an unknown stage and with fields of another
  question. Refused, or without an effect. (automatic)
- [ ] TP-54 Send a `state` with the quiz page. It is ignored. (automatic)

## Authoring, as a teacher

- [ ] TP-60 Give a stage the title `Dose for n<30 & "A"`. It is shown like this on the map, in the attempt and in the review.
  (automatic)
- [ ] TP-61 Search for a question named `Ohm & Volt` in the picker. The name shows a plain `&`. (automatic)
- [ ] TP-68 Choose the preset "Diagnostic branching tree", save and preview the question twice, with *Option A* and with
  *Option B*. The title and the text of the second stage do not say whether the choice was right. (automatic)
- [ ] TP-69 Choose the preset "Diagnostic branching tree" and select its first stage. The lists *Go to* show
  "Next step (s2a)" and "Next step (s2b)". Rename the key of one of them: the lists show the new key. (automatic: the names)
- [ ] TP-57 Change the key `s1` to `triage`. `{{s1.clean}}` in the next scenario text is now `{{triage.clean}}`, and a click
  on another stage right after typing works. (automatic)
- [ ] TP-58 Put a comma too many into the JSON, save, and look at the form. The text is shown as typed. (automatic)
- [ ] TP-59 Choose a preset twice quickly in a new question. The bank has its questions once. (automatic)
- [ ] TP-86 Choose a rule type with the keyboard. The focus stays on the list. (automatic)
- [ ] TP-62 Make a loop, two start stages, a rule after "Always" and a pattern such as `(`. Each problem is named next to its
  field. (automatic)
- [ ] TP-63 Import a text that is not JSON, a stage with an unknown question type, and a numerical question with the answer
  "five". A message appears and the scenario stays. (automatic in part)
- [ ] TP-64 Log out in a second tab, then press *Choose from bank*. A message appears, the form stays with all texts.
  (automatic)
- [ ] TP-65 Save every question without a change. Stages, rules and settings are the same as before.
- [ ] TP-66 Open the form as `...tutor` and as a student. Both are refused.
- [ ] TP-67 Give the stage questions ID numbers, export the scenario as Moodle XML and import it into the same question bank.
  The copy is complete and ready.
- [ ] TP-87 Import the same file into another course. The scenario is a draft with all stages, rules and weights, the message
  names the empty stages, and the quiz does not offer it. Fill the stages, save it as ready, and add it to a quiz.
- [ ] TP-88 Put a second question with the same ID number into another category of the bank and import again. That stage stays
  empty. Repeat it as a teacher who may not use the questions of others.
- [ ] TP-84 Scenario with three stages side by side, window of 1100 pixels: scroll the map to both ends. No stage is cut off.

## Reports, regrading and copies, as a teacher

- [ ] TP-70 Open Grades, Responses and Statistics. 300 attempts; the responses list the answer of each stage.
- [ ] TP-71 As `...tutor`, the reports list only the own group. As `...nogroup`, they show no students.
- [ ] TP-72 Grade the essay in "Report". The question gets the mark.
- [ ] TP-73 Regrade without a change. No mark differs. (automatic)
- [ ] TP-74 Change the weight of a stage from 1 to 3 and regrade. The marks follow the new weight.
- [ ] TP-75 Rename the key of a stage that students have used and regrade. Refused, with the name of the stage. The marks
  stay, and the other questions are regraded. (automatic)
- [ ] TP-80 Add a stage after the last one and regrade. Finished attempts keep their path. (automatic)
- [ ] TP-81 In Moodle 5.3, set *Pre-create attempts period* to one hour in the quiz settings of the site and choose
  *Pre-create attempts* in a quiz that opens in 30 minutes. Run the scheduled task "Pre-create attempts". Put a new stage
  in front of the first one and let the quiz open. The students begin with the new stage. (automatic in part)
- [ ] TP-82 Preview a quiz with two pages and look at the first page only. Put a new stage in front in both questions and
  continue the preview. The first question stays where it was, the second one begins with the new stage. (automatic in
  part)
- [ ] TP-76 Duplicate the quiz. The copy has 5 questions and no attempts.
- [ ] TP-77 Back up the course with users and restore it twice. Attempts, marks and recorded answers are the same, also after
  a regrade. (automatic)
- [ ] TP-83 Write a link to the course page, `[runbook](https://your.site/course/view.php?id=...)`, into the scenario text of
  a stage, back up the course and restore it as a new course. The link in the copy leads to the new course. (automatic)
- [ ] TP-78 Reset the course with "Remove all quiz attempts". The questions still work.
- [ ] TP-79 Export and delete the data of one student under *Data requests*. The stages are in the export, afterwards the
  attempts of this student are gone. (automatic)
- [ ] TP-85 Mark a question with an essay stage. The review shows *Marked with the whole question* at this stage. *Automatic: test_marked_by_hand*

## Real test

300 students, 5 questions, one finished attempt each.

1. Run the script. It reports "0 marks not as expected".
2. Work through all questions yourself, once with the mouse, once with the keyboard only, once on a phone.
3. Open every report as teacher, tutor and the teacher without a group.
4. Regrade everything without a change. No mark may differ.
5. Let 60 students save an answer at the same moment, then lock the stage at the same moment. Every student has one stage
   locked.
6. Send the request that locks a stage three times at the same moment for 20 students. One is taken, two are refused.
7. Install the previous release, make attempts, then update. Marks and texts are the same as before.

| Measured with version 1.0.13 | Result | Limit |
|---|---|---|
| Playing 300 attempts through the web service (3,460 actions) | 62 s | 5 minutes |
| Review of 5 questions | 0.2 s, 101 database reads | 1.5 s |
| Editing form | 0.2 s, 140 database reads | 2 s |
| Responses report with all rows | 0.4 s, 85 database reads | 3 s |
| 60 students save or lock at the same moment | median 0.6 s, all after 0.9 s | 3 s |
| 60 students open the quiz at the same moment, caches just purged | median 5.0 s | 10 s |
| Regrading of 1,890 answers | 2 s | 1 minute |
| Backup, and each restore, with 380 attempts | 9 s, 15 s | 3 minutes |

Moodle 5.3, PHP 8.3, PostgreSQL, December 2026, one computer for server, database and browser.

## Tracing a problem

- The path of a student is in the table `question_attempt_step_data`, name `state` (`_state` in the first step), as JSON:
  `history` lists the locked stages with answer and score, `active` is the open stage. The fields are explained in
  [DESIGN.md](DESIGN.md).
- `shadow` in the state is the question usage with the answers of the stages. `qtype_multistage_shadows` connects it with the
  attempt. After a restore it is 0.
- Stages, rules and settings are in `qtype_multistage_stages`, `qtype_multistage_transitions` and
  `qtype_multistage_options`.
- A mark looks wrong: the review shows the score of each stage. Stages that were not reached count with the heaviest path
  that could still follow.
- A variable is empty: the calculation failed or its result was too large. Try the expression with the recorded answer.
- "This question was changed in the meantime": the attempt was open in a second window, or a request arrived twice.
- A stage "cannot be shown": its question was deleted or its question type is not installed. The message says which.
- The logs of the course contain an event for every locked and reopened stage.
- A report needs the version of the plugin, Moodle, PHP and the browser, the scenario as JSON, the state of the attempt, and
  the messages of the browser console.
