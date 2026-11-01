"""Build a Stata file that exercises every frequency-limit outcome.

Each variable is shaped to land on exactly one branch of the rule in
`src/utils/categorical.py`, so importing this file into a project shows all of
them side by side. With the default limits (auto 5,000, max 10,000):

    variable    distinct  labelled  on import              if Frequencies ticked
    --------------------------------------------------------------------------
    urbrur             2         2  computed               -
    region             8         8  computed               -
    occup            400       400  computed               -
    age              100         3  labels_did_not_cover   computed
    income         7,000         1  over_auto_limit        computed
    hhid_lbl      11,000         2  over_max_limit         still refused
    hhid          12,000         0  over_max_limit         still refused
    weight       ~12,000         0  over_max_limit         still refused

`over_max_limit` wins over `not_labelled` when both apply: the absolute
ceiling matters more than the missing labels. `not_labelled` alone is
silent in the UI (ordinary unlabelled variables).

Run with the FastAPI venv, which already has pyreadstat:

    _symlinks/metadata-editor-fastapi/venv313/bin/python \
        tests/fixtures/make_frequency_limits_fixture.py
"""

import os

import pandas as pd
import pyreadstat

ROWS = 12000
OUTPUT = os.path.join(
    os.path.dirname(os.path.abspath(__file__)),
    "microdata",
    "frequency_limits_test.dta",
)

# Values are assigned cyclically rather than at random so every intended value
# actually occurs: the distinct counts above are exact, not approximate.
rows = range(ROWS)

df = pd.DataFrame(
    {
        "hhid": [i + 1 for i in rows],
        "hhid_lbl": [(i % 11000) + 1 for i in rows],
        "income": [99999 if i % 7000 == 0 else 1000 + (i % 6999) for i in rows],
        "age": [i % 100 for i in rows],
        "occup": [(i % 400) + 1 for i in rows],
        "region": [(i % 8) + 1 for i in rows],
        "urbrur": [(i % 2) + 1 for i in rows],
        "weight": [round(0.5 + (i % 11987) * 0.0137, 4) for i in rows],
    }
)

column_labels = {
    "hhid": "Household identifier (unlabelled, over the maximum)",
    "hhid_lbl": "Household identifier (labelled, over the maximum)",
    "income": "Monthly income (over the automatic limit)",
    "age": "Age in years (labels cover only the missing codes)",
    "occup": "Occupation code (fully labelled, 400 categories)",
    "region": "Region of residence",
    "urbrur": "Urban / rural",
    "weight": "Sampling weight (continuous, unlabelled)",
}

value_labels = {
    "hhid_lbl": {1: "First household", 11000: "Last household"},
    "income": {99999: "Refused to answer"},
    "age": {97: "Do not know", 98: "Refused", 99: "Not applicable"},
    "occup": {code: "Occupation %d" % code for code in range(1, 401)},
    "region": {
        1: "North",
        2: "North East",
        3: "East",
        4: "South East",
        5: "South",
        6: "South West",
        7: "West",
        8: "North West",
    },
    "urbrur": {1: "Urban", 2: "Rural"},
}

pyreadstat.write_dta(
    df,
    OUTPUT,
    file_label="Frequency limit test file",
    column_labels=[column_labels[name] for name in df.columns],
    variable_value_labels=value_labels,
)

print("wrote %s (%d rows, %d variables)" % (OUTPUT, len(df), len(df.columns)))
for name in df.columns:
    print(
        "  %-10s %7d distinct  %5d labelled"
        % (name, df[name].nunique(), len(value_labels.get(name, {})))
    )
