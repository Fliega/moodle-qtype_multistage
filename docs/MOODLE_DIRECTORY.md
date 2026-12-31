# Listing for the Moodle Marketplace

## Name

Multistage: branching scenario question type

## Short summary

Question type for branching scenarios, clinical cases and multi-step calculations in Moodle 5.1 to 5.3 quizzes. Link questions from the question bank into stages, branch on the answer or score, and carry errors forward.

## Description

600 mg in four doses is 150 mg each. A student has calculated 500 instead of 600 in the first step, divides correctly by four and writes 125. In a normal quiz both answers are wrong. On paper you would have given the mark for the second step.

Multistage is a quiz question that consists of several steps. The student answers a step and locks it, and the next one appears. It can depend on what was answered before, both the question and its right answer. Teachers use it for calculations like this one, for clinical cases, and for faults that have to be found step by step.

**The dose, with marks**

You make three stages. The first asks for the daily dose and counts 1. The second asks for the single dose and counts 1. You enter its right answer as "result of stage 1 divided by 4". The third is a short essay on what to watch for in this patient, and it counts 2.

The student from above gets nothing for stage 1. In stage 2 the plugin expects 500 / 4, so 125 is right and earns its mark. You read the essay and give it full marks. That makes 3 of 4. The slip has cost one mark, once.

If you would rather be strict, for example because a wrong dose is a wrong dose, switch this off and only 150 counts.

**When the case takes another turn**

A patient comes with chest pain. Whoever orders an ECG goes on to the result. Whoever sends the patient home gets a phone call two hours later. You write such rules for each stage: by the score, by a word in the answer, or by a calculation. The first rule that fits is used.

While you build, a map shows all stages and their connections. It marks loops and stages that nobody can reach. Walk through every path in the preview yourself before you use the case in an exam. The map finds broken connections, not a story that makes no sense.

**What can be a stage?**

An ordinary question from your question bank: multiple choice, numerical, drag and drop, essay and most others. They look and are marked as always. Random questions and another multistage question are not possible. Carrying a mistake forward works with numerical, short answer, calculated and STACK questions. I have not tried STACK and CodeRunner as stages, so test these well.

**Is it clever to stop early?**

No. Stages that were not reached count as zero.

For practice, show the points after each step and allow another try. For an exam, show nothing until the end. Going back can be forbidden, free, or cost some marks.

**Things you may run into later**

- To move questions to another site, use backup and restore. Moodle XML holds the stages only as references.
- If you change how a stage question is marked, a regrade does not change locked answers. New weights are applied.
- The quiz statistics see one question, not its stages.
- After restoring a course, old attempts show a summary of each stage.

**Your first scenario**

Check your version first: Moodle 5.1 is the minimum, and the Moodle App is not supported. There is nothing else to install, except the question types you want to use as stages. Upload the plugin and make sure cron runs, for a daily clean-up. Then create a question of the type Multistage and load one of the three presets. The one called "Error carried forward calculation" is close to the example above.

Whoever may write questions can build scenarios. There are no new permissions.

**A full room, and the data**

When 60 students locked a stage at the same moment, half of them waited 0.6 seconds or less. I also compared 1,500 marks of a trial with 300 students with marks calculated separately. Safari and screen readers are still missing.

The answers to the stages are saved on your site as question attempts. Moodle exports and deletes them for a person through the Privacy API, together with the form defaults of teachers. No other server is asked for anything.

## Pictures

The first picture is the header drawing of the README as a still PNG. The others are screenshots of a running Moodle, in this order:

1. Multistage, a Moodle question type. Question 4 of a quiz unfolds into stages. In stage 1 the student answers 500 instead of 600 mg. Stage 2 asks to split the dose, and 125 mg is right because it follows from 500. Stage 3 is an essay marked by a teacher.
2. A quiz question about a man with chest pain. The student has sent him home in stage 1, so stage 2 is a phone call two hours later: he is pale and the pain now reaches his arm.
3. Review of a dose calculation. The daily dose of 500 mg is wrong and gets 0 of 1. The single dose of 125 mg fits that result, counts as right and gets 1 of 1. The question has 3 of 4 marks.
4. The scenario builder for teachers. On the left a map shows how the first decision leads to three different stages. On the right are the three rules that choose the next stage.
5. The builder with the stage Single dose open. The right answer is entered as the daily dose of the student divided by 4, and the text repeats the value the student calculated.
6. A teacher reads the short essay from the third stage of the question, writes a comment about the first step, and enters 3 out of 4 marks.

## Tags

branching scenario, case study, multi-step question, question type, error carried forward, clinical reasoning, quiz

## Privacy field

Answers to the stages are stored as question attempts in the Moodle database. The Privacy API exports and deletes them for each person, and shows marks and feedback only as far as the quiz shows them to the student. The form defaults a teacher last used are stored as user preferences. Nothing is sent to other servers.

## Links

- Source code: https://fliega.github.io/#plugin=moodle-qtype_multistage
- Documentation: https://github.com/Fliega/moodle-qtype_multistage#readme
- Issue tracker: https://github.com/Fliega/moodle-qtype_multistage/issues
