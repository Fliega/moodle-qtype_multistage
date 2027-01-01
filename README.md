<picture><source media="(prefers-color-scheme: dark)" srcset="docs/images/hero-dark.svg"><img src="docs/images/hero-light.svg" width="100%" alt="Multistage, a Moodle question type. Question 4 of a quiz unfolds into stages. In stage 1 the student answers 500 instead of 600 mg. Stage 2 asks to split the dose, and 125 mg is right because it follows from 500. Stage 3 is an essay marked by a teacher."></picture>

<p align="center">
<a href="https://github.com/Fliega/moodle-qtype_multistage/releases"><img src="docs/images/button-download.svg" width="124" alt="Download"></a>
<a href="docs/json-import.md"><img src="docs/images/button-json.svg" width="160" alt="Write it as JSON"></a>
<a href="docs/DESIGN.md"><img src="docs/images/button-design.svg" width="182" alt="How it works inside"></a>
</p>

One early slip, and every later result is wrong too. In the example above the student loses the mark for the slip once, and not
again: stage 2 is checked against 500 / 4, the student's own number.

**Stages are ordinary questions** from your question bank, of any installed type: multiple choice, numerical, drag and drop,
essay. Each keeps its own look and grading. When a student locks a stage, your rules choose the next one.

<table>
<tr>
<td width="33%" valign="top"><b>A rule can look at</b><br>the score, a pattern in the answer, or a calculation with earlier answers. The first rule that fits is taken.</td>
<td width="33%" valign="top"><b>A text can contain</b><br><code>{{s1.clean}}</code>, the answer to stage 1, or <code>{{= dose / 4}}</code>, worked out on the spot.</td>
<td width="33%" valign="top"><b>Going back is</b><br>not allowed, allowed with a penalty, or free. Feedback comes after each stage or not at all.</td>
</tr>
</table>

You build it on a map of the stages. Rules that are never reached, loops and wrong names are marked there while you edit.

> [!IMPORTANT]
> Multistage needs Moodle 5.1 or later. It does not work in the Moodle app.

<details>
<summary><b>Can a student gain by stopping early?</b> No.</summary>

<br>

Stages that were not reached count as zero, measured against the heaviest path that could still follow. The mark is the weighted
sum of the stages, or only the last one, and you can add a bonus for the best path. Retries, reopened stages and rules with a
penalty cost marks.

</details>

<details>
<summary><b>Which types can carry a mistake forward?</b> Numerical, short answer, calculated and STACK.</summary>

<br>

Numerical and short answer questions get the computed key, calculated questions take variables with the names of their
wildcards, and STACK questions receive numeric variables. All other types can show earlier answers in their texts.

</details>

<details>
<summary><b>Before you rely on it</b>: exports, regrading, statistics</summary>

<br>

- Multistage and random questions cannot be stages.
- Moodle XML carries the structure, not the stage questions. In another question bank the scenario arrives as a draft whose
  stages have to be filled. To move everything, use backup and restore.
- A regrade applies new weights and penalties, but not a changed grading of a stage question.
- The quiz statistics treat the whole question as one. After a restore, old attempts show the recorded answers of locked stages,
  not the full questions.

The [reference](docs/reference.md#known-limitations) has the full list.

</details>

## Quality

<details>
<summary>120 unit tests, and 3,000 random paths compared with a separate calculation. Not tried with STACK or CodeRunner as stages.</summary>

<br>

| What | How much (version 1.1.2) |
|---|---|
| Unit tests (1.1.4) | 120 tests with 469 checks, Moodle 5.3, PostgreSQL and MariaDB |
| Browser tests | 18 scenarios with 307 steps in Chrome on Moodle 5.3, with accessibility checks; in Firefox with version 1.1.1 |
| JavaScript | 28 tests of the scripts of the page with Node, among them slow, silent and refusing servers |
| Grading (1.0.14) | 3,000 random paths through 250 random questions, 750 of them regraded |
| Trial (1.0.14) | 300 students, 5 questions, 3,460 actions, 1,500 marks compared with marks calculated by hand |
| Stage types (1.0.14) | eleven question types of Moodle in one question, answered in the browser |
| Load (1.0.14) | 60 students lock a stage at the same moment: median 0.6 seconds |
| Outages (1.0.14) | server refusing, slow or silent, ended session, lost replies, second window |

The code of 1.1.0 is the same as in 1.0.14. Not tested: Safari, screen readers, STACK and CodeRunner questions as stages, and
more than 60 students who act at the same moment. The [test plan](docs/TEST_PLAN.md) has all cases for a trial on your site.

</details>

**Install** on Moodle 5.1 to 5.3: upload the ZIP under *Site administration > Plugins > Install plugins*, or copy it to
`public/question/type/multistage`. Cron has to run for the daily clean-up.

---

[Reference](docs/reference.md) | [Upgrades](UPGRADING.md) | [Changes](CHANGELOG.md) | [Help](SUPPORT.md) | [Security](SECURITY.md) | [Contribute](CONTRIBUTING.md) | [GPL v3 or later](LICENSE), by [Fliega](http://fliega.com), no warranty
