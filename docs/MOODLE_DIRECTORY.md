# Listing for the Moodle plugins directory

## Name

Multistage: branching scenario question type

## Short summary

Multi-step quiz question for case studies and calculations in Moodle 5.1 to 5.3: link question bank items into stages, branch on the answer or score, and carry errors forward. Beta release.

## Description

A patient arrives with chest pain. What do you ask first? Which test do you order? The second question only makes sense once the first is answered, and a wrong decision should lead somewhere else than a right one. A normal quiz shows the same questions to everybody.

Multistage puts such a case into a single quiz question. The student answers one stage and locks it, and your rules pick the next stage.

### How a scenario is built

Each stage is an ordinary Moodle question: multiple choice, numerical, short answer, essay, drag and drop or another installed type. Take it from the question bank or create it while you build. A flow map shows all stages and the paths between them.

A rule can send the student on when

- the score of the stage is at least, or below, a value
- the answer matches a pattern
- a calculation with earlier answers gives a certain result

The first rule that matches applies. Three presets give you a start: a linear problem in three steps, a diagnostic branching tree, and a calculation with errors carried forward. The builder marks missing questions, loops and stages nobody can reach.

### Fair marks for follow-on errors

In a long calculation, one slip at the beginning makes every later result wrong. A stage can work out its correct answer from what the student entered earlier, so the slip costs marks once. This is available for numerical, short answer, calculated and STACK questions.

### What Moodle marks, and what you mark

Every stage is marked by its own question type. If all stages are of automatically marked types, so is the whole question. A stage with an essay sends the question to manual grading. The total can be

- the weighted sum of the stages
- the score of the final stage only
- the weighted sum with a bonus for the best path

Stages a student did not reach count as zero, so stopping early brings no advantage.

### Practice or exam

For practice, show the score and feedback after each stage and allow further tries. For an exam, choose silent progression, which shows no result between stages. You also decide whether a locked stage stays locked, can be reopened for a penalty, or can be reopened freely.

### Try it

1. Install the plugin on a test site and make sure that cron runs. A daily task removes leftover data.
2. Set the defaults for new questions under Site administration > Plugins > Question types > Multistage.
3. In a question bank, create a question of the type Multistage and add a preset.
4. Adjust the stages and rules, save, and go through each path in the preview.
5. Add the question to a quiz.

### Roles and personal data

The plugin brings no permissions of its own. Whoever may add questions can build scenarios. To pick existing questions, a person also needs the right to use them. Students answer with the normal right to attempt the quiz.

Answers to the stages are stored as question attempts in the database of your site. The Privacy API exports and deletes them for each person, and also exports the form defaults a teacher last used. The export shows marks and feedback only as far as the quiz shows them to the student. Nothing is transmitted to other servers.

### Limits of this beta

- Test it on a staging site before you use it with students, especially for graded exams.
- Moodle 5.0 and earlier are not supported.
- Scenarios work in quizzes and in the question preview. Other activities are refused.
- Random questions, random short-answer matching and further multistage questions cannot be stages.
- Quiz statistics count the scenario as one question.
- After restoring a course, old attempts keep their marks, but show a summary of each stage in place of the full question.
- The Moodle App is not supported.

## Tags

branching scenario, case study, multi-step question, question type, error carried forward, clinical reasoning, quiz

## Links

- Source code: https://github.com/Fliega/moodle-qtype_multistage
- Documentation: https://github.com/Fliega/moodle-qtype_multistage#readme
- Issue tracker: https://github.com/Fliega/moodle-qtype_multistage/issues
