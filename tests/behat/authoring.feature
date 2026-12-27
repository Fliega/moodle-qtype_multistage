@qtype @qtype_multistage @javascript
Feature: Teachers build multistage questions
  In order to create branching scenarios
  As a teacher
  I need a builder that checks the stages before saving

  Background:
    Given the following "users" exist:
      | username | firstname | lastname |
      | teacher1 | James     | Carter   |
    And the following "courses" exist:
      | fullname             | shortname |
      | Advanced Networking  | NET2      |
    And the following "course enrolments" exist:
      | user     | course | role           |
      | teacher1 | NET2   | editingteacher |
    And the following "activities" exist:
      | activity | name      | course |
      | qbank    | Net bank  | NET2   |
    And the following "question categories" exist:
      | contextlevel    | reference | name        |
      | Activity module | Net bank  | Scenarios   |
    And the following "questions" exist:
      | questioncategory | qtype     | name          | template |
      | Scenarios        | numerical | Subnet size   | pi       |

  Scenario: Choose a bank question for a stage and save
    When I am on the "Net bank" "core_question > question bank" page logged in as "teacher1"
    And I press "Create a new question ..."
    And I set the field "item_qtype_multistage" to "1"
    And I click on "Add" "button" in the "Choose a question type to add" "dialogue"
    And I set the following fields to these values:
      | Question name | Subnet planning   |
      | Question text | Plan the network. |
    Then I should see "Stage flow"
    And I should see "1 to fix"
    And I press "Choose from bank"
    And I click on "Subnet size" "button" in the ".modal-dialog" "css_element"
    And I should see "Ready"
    And I press "id_submitbutton"
    Then I should see "Subnet planning"

  Scenario: Saving without a question for a stage shows an error
    When I am on the "Net bank" "core_question > question bank" page logged in as "teacher1"
    And I add a "Multistage" question filling the form with:
      | Question name | Empty scenario |
      | Question text | Nothing yet.   |
    And I press "id_submitbutton"
    Then I should see "Choose or create a question for this stage."

  Scenario: The form stays open when the session has ended
    When I am on the "Net bank" "core_question > question bank" page logged in as "teacher1"
    And I press "Create a new question ..."
    And I set the field "item_qtype_multistage" to "1"
    And I click on "Add" "button" in the "Choose a question type to add" "dialogue"
    And I set the field "Question name" to "Subnet planning"
    And the session behind the multistage question ends
    And I press "Choose from bank"
    Then I should see "The session has been logged out or has expired."
    And the field "Question name" matches value "Subnet planning"

  Scenario: Stages with the same title can be told apart in the rules
    When I am on the "Net bank" "core_question > question bank" page logged in as "teacher1"
    And I press "Create a new question ..."
    And I set the field "item_qtype_multistage" to "1"
    And I click on "Add" "button" in the "Choose a question type to add" "dialogue"
    And I press "Presets"
    And I press "Diagnostic branching tree"
    And I should see "Initial decision" in the "[data-qms-canvas]" "css_element"
    Then I should see "Next step (s2a)" in the "select[data-qms-issue='rule-target:0']" "css_element"
    And I should see "Next step (s2b)" in the "select[data-qms-issue='rule-target:0']" "css_element"

  Scenario Outline: The presets do not tell students whether their choice was right
    When I am on the "Net bank" "core_question > question bank" page logged in as "teacher1"
    And I press "Create a new question ..."
    And I set the field "item_qtype_multistage" to "1"
    And I click on "Add" "button" in the "Choose a question type to add" "dialogue"
    And I press "Presets"
    And I press "<preset>"
    And I should see "<stage>" in the "[data-qms-canvas]" "css_element"
    Then I should see "Ready"
    And the branches of the multistage scenario look the same to students

    Examples:
      | preset                            | stage            |
      | Linear three-step problem         | Step 1: Set up   |
      | Diagnostic branching tree         | Initial decision |
      | Error carried forward calculation | Total resistance |
