# Listing for the Moodle Marketplace

## Name

Multistage: branching scenario question type

## Short summary

Question type for branching scenarios, clinical cases and multi-step calculations in Moodle 5.1 to 5.3 quizzes. Link questions from the question bank into stages, branch on the answer or score, and carry errors forward.

## Description

`Question type` `question/type/multistage`

One question with several steps, in which the next step depends on the last answer. Multistage is a Moodle question type for calculations, clinical cases and fault finding. It is built from questions you already have and needs no other plugin.

**Highlights**

- **Mistakes carried forward**: a slip in step 1 costs marks once, not in every step
- **Branches**: the wrong decision leads to another situation
- **Your own questions**: multiple choice, numerical, drag and drop, essay and most others can be a step
- **A map**: see all steps and their connections, with loops and dead ends marked
- **Practice or exam**: show points after each step, or nothing until the end
- **Going back**: forbidden, free, or with a deduction
- **Three presets**: start from a working example and change it

*Limits: Needs Moodle 5.1 or later. Not available in the Moodle app. Random questions cannot be a step. STACK and CodeRunner steps, Safari and screen readers are not yet tried.*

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
