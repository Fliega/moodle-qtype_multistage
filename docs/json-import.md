# JSON import and export

The scenario builder exports the stages of a question as JSON and imports a JSON blueprint. Questions of the types
multichoice, truefalse, shortanswer, numerical and essay are created during the import. Other stages can refer to an
existing question with `childquestionid`.

## Example

```json
{"stages": [
  {"key": "s1", "title": "Triage", "initial": 1, "weight": 1,
   "question": {"qtype": "multichoice", "name": "Immediate action", "text": "Choose your first action.",
                "answers": [{"answer": "Fail over to the replica", "fraction": 1},
                            {"answer": "Scale up the primary", "fraction": 0}]},
   "transitions": [{"to": "s2", "type": "response_regex", "value": "fail ?over",
                    "setvars": [{"name": "budget_left", "expr": "1800"}]},
                   {"to": "s2", "type": "always", "penalty": 0.1}]},
  {"key": "s2", "title": "Recovery", "weight": 2, "ecf": "45 * 1200",
   "intro": "You have ${{budget_left}} left.",
   "question": {"qtype": "numerical", "name": "Orphaned transactions", "text": "How many?",
                "answers": [{"answer": "54000", "fraction": 1, "tolerance": 1000}]}}
]}
```

After the import, check the stages in the builder and save the question.
