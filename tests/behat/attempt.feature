@qtype @qtype_multistage @javascript @accessibility
Feature: Students work through the stages of a multistage question
  In order to solve a problem step by step
  As a student
  I need to lock each stage and continue on the path my answers lead to

  Background:
    Given the following "users" exist:
      | username | firstname | lastname |
      | student1 | Lena      | Müller   |
    And the following "courses" exist:
      | fullname                  | shortname |
      | Grundlagen der Datenbanken | DB1      |
    And the following "course enrolments" exist:
      | user     | course | role    |
      | student1 | DB1    | student |
    And the following "activities" exist:
      | activity | name           | course | preferredbehaviour | grade |
      | quiz     | Outage drill   | DB1    | deferredfeedback   | 10    |
    And the multistage sample question is in quiz "Outage drill"

  Scenario: Lock two stages, see the piped variable and finish
    When I am on the "Outage drill" "mod_quiz > View" page logged in as "student1"
    And I press "Attempt quiz"
    Then I should see "Triage"
    # The first visit syncs the stage state; the button must still be usable afterwards.
    And the "Lock answer and continue" "button" should be enabled
    And I set the field "Answer" to "45"
    And I press "Lock answer and continue"
    And I click on "Lock answer and continue" "button" in the ".modal-dialog" "css_element"
    Then I should see "Data recovery"
    And I should see "You have $1800 left."
    And the page should meet accessibility standards
    And I set the field with xpath "//*[@data-qms-active]//input[contains(@name, '_answer')]" to "54000"
    And I press "Lock answer and continue"
    And I click on "Lock answer and continue" "button" in the ".modal-dialog" "css_element"
    And I should see "You have completed all stages of this question."
    And I press "Finish attempt ..."
    And I should see "Summary of attempt"
    And I press "Submit all and finish"
    And I click on "Submit all and finish" "button" in the "Submit all your answers and finish?" "dialogue"
    Then I should see "10.00 out of 10.00"

  Scenario: An unlocked answer is kept when the page is left
    When I am on the "Outage drill" "mod_quiz > View" page logged in as "student1"
    And I press "Attempt quiz"
    And I set the field "Answer" to "45"
    And I press "Finish attempt ..."
    And I should see "Summary of attempt"
    And I press "Submit all and finish"
    And I click on "Submit all and finish" "button" in the "Submit all your answers and finish?" "dialogue"
    Then I should see "3.33 out of 10.00"

  Scenario: The page can be left with one click when the draft is already saved
    When I am on the "Outage drill" "mod_quiz > View" page logged in as "student1"
    And I press "Attempt quiz"
    And I set the field "Answer" to "45"
    And I should see "Answer saved"
    # The same answer again: the stage counts as changed, but there is nothing new to save.
    And I set the field "Answer" to "45"
    And I press "Finish attempt ..."
    Then I should see "Summary of attempt"

  Scenario: A page that is out of date does not lock the next stage
    When I am on the "Outage drill" "mod_quiz > View" page logged in as "student1"
    And I press "Attempt quiz"
    And I should see "Triage"
    And the stage of "student1" is locked with "45" in another window
    And I set the field "Answer" to "40"
    And I should see "This question was changed in the meantime"
    And I should not see "Answer saved"
    And I press "Lock answer and continue"
    And I click on "Lock answer and continue" "button" in the ".modal-dialog" "css_element"
    Then I should see "Data recovery"
    And I should not see "You have completed all stages of this question."

  Scenario: An answer that cannot be saved is not lost without a warning
    When I am on the "Outage drill" "mod_quiz > View" page logged in as "student1"
    And I press "Attempt quiz"
    And I should see "Triage"
    And the session behind the multistage question ends
    And I set the field "Answer" to "45"
    And I should see "Not saved: "
    And I press "Finish attempt ..."
    Then I should see "It is lost if you leave this page."
    And I click on "Cancel" "button" in the "Not saved" "dialogue"
    And the field "Answer" matches value "45"
    And I press "Finish attempt ..."
    And I click on "Leave without saving" "button" in the "Not saved" "dialogue"
    And I should see "Log in"

  Scenario: Who stays on the page after a warning also stays there after locking
    When I am on the "Outage drill" "mod_quiz > View" page logged in as "student1"
    And I press "Attempt quiz"
    And I should see "Triage"
    And the multistage question is offline
    And I set the field "Answer" to "45"
    And I should see "Not saved: "
    And I click on "Finish attempt ..." "link" in the "Quiz navigation" "block"
    And I click on "Cancel" "button" in the "Not saved" "dialogue"
    And the multistage question is online again
    And I press "Lock answer and continue"
    And I click on "Lock answer and continue" "button" in the ".modal-dialog" "css_element"
    Then I should see "Data recovery"
    And I should not see "Summary of attempt"
    And I click on "Finish attempt ..." "link" in the "Quiz navigation" "block"
    And I should see "Summary of attempt"

  Scenario: The quiz page can be saved after the reply to locking an answer was lost
    When I am on the "Outage drill" "mod_quiz > View" page logged in as "student1"
    And I press "Attempt quiz"
    And I set the field "Answer" to "45"
    And I should see "Answer saved"
    And the next reply to the multistage question gets lost
    And I press "Lock answer and continue"
    And I click on "Lock answer and continue" "button" in the ".modal-dialog" "css_element"
    And I click on "Close" "button" in the "Error" "dialogue"
    And I press "Finish attempt ..."
    Then I should see "Summary of attempt"
    And I press "Return to attempt"
    And I should see "Data recovery"

  Scenario: An earlier answer that is typed again after a lost reply counts
    When I am on the "Outage drill" "mod_quiz > View" page logged in as "student1"
    And I press "Attempt quiz"
    And I set the field "Answer" to "45"
    And I should see "Answer saved"
    And the next reply to the multistage question gets lost
    And I set the field "Answer" to "40"
    And I should see "Not saved: "
    And I set the field "Answer" to "45"
    And I press "Finish attempt ..."
    And I should see "Summary of attempt"
    And I press "Submit all and finish"
    And I click on "Submit all and finish" "button" in the "Submit all your answers and finish?" "dialogue"
    Then I should see "3.33 out of 10.00"

  Scenario: The quiz page can be saved after the reply to reopening a stage was lost
    When I am on the "Outage drill" "mod_quiz > View" page logged in as "student1"
    And I press "Attempt quiz"
    And I set the field "Answer" to "45"
    And I press "Lock answer and continue"
    And I click on "Lock answer and continue" "button" in the ".modal-dialog" "css_element"
    And I should see "Data recovery"
    And the next reply to the multistage question gets lost
    And I press "Reopen Triage"
    And I click on "Reopen" "button" in the ".modal-dialog" "css_element"
    And I click on "Close" "button" in the "Error" "dialogue"
    And I press "Finish attempt ..."
    Then I should see "Summary of attempt"
    And I press "Return to attempt"
    And I should not see "Data recovery"
    # The same after the last stage, when there is no answer to type any more.
    And I set the field "Answer" to "45"
    And I press "Lock answer and continue"
    And I click on "Lock answer and continue" "button" in the ".modal-dialog" "css_element"
    And I set the field with xpath "//*[@data-qms-active]//input[contains(@name, '_answer')]" to "54000"
    And I press "Lock answer and continue"
    And I click on "Lock answer and continue" "button" in the ".modal-dialog" "css_element"
    And I should see "You have completed all stages of this question."
    And the next reply to the multistage question gets lost
    And I press "Reopen Triage"
    And I click on "Reopen" "button" in the ".modal-dialog" "css_element"
    And I click on "Close" "button" in the "Error" "dialogue"
    And I press "Finish attempt ..."
    And I should see "Summary of attempt"

  Scenario: An answer is saved by itself after it could not be locked
    When I am on the "Outage drill" "mod_quiz > View" page logged in as "student1"
    And I press "Attempt quiz"
    And I set the field "Answer" to "45"
    And I lock the multistage answer while the server is out of reach
    And I should not see "Answer saved"
    And I wait "11" seconds
    Then I should see "Answer saved"

  Scenario: Every question on the page can be used after the student stays for one that is not saved
    Given the following "activities" exist:
      | activity | name         | course | preferredbehaviour | grade | questionsperpage |
      | quiz     | Double drill | DB1    | deferredfeedback   | 10    | 0                |
    And the multistage sample question is in quiz "Double drill"
    And the multistage sample question is in quiz "Double drill"
    When I am on the "Double drill" "mod_quiz > View" page logged in as "student1"
    And I press "Attempt quiz"
    And the multistage question in slot "2" cannot be saved
    And I set the field with xpath "(//*[@data-qms-active])[2]//input[contains(@name, '_answer')]" to "40"
    And I set the field with xpath "(//*[@data-qms-active])[1]//input[contains(@name, '_answer')]" to "45"
    And I click on "(//button[@data-action='qms-commit'])[1]" "xpath_element"
    And I click on "Lock answer and continue" "button" in the ".modal-dialog" "css_element"
    And I click on "Cancel" "button" in the "Not saved" "dialogue"
    Then the "(//button[@data-action='qms-commit'])[1]" "xpath_element" should be enabled
    And the "(//button[@data-action='qms-commit'])[2]" "xpath_element" should be enabled
    # The first question is locked already: its button loads the page with the next stage.
    And I click on "(//button[@data-action='qms-commit'])[1]" "xpath_element"
    And I click on "Lock answer and continue" "button" in the ".modal-dialog" "css_element"
    And I click on "Leave without saving" "button" in the "Not saved" "dialogue"
    And I should see "Data recovery"
