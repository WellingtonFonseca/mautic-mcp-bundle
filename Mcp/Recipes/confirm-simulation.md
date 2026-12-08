---
name: confirm-simulation
title: Apply a simulation with the confirmation key
description: How to apply a write tool's dryRun report: show it with its confirmation key, wait for the user's "<key> sim|não" in a later message, then call confirm_action.
---
# Apply a simulation with the confirmation key

## When to use
A write tool (access_*, settings_apply, custom_objects_*) answered a dryRun with a `confirmation` block `{key, expiresAt}`. Use this flow to apply or discard that simulation. Other recipes point here at their "apply" step.

## You need
- The dryRun report and its `confirmation.key` (a UUID, valid 7 days, only for the same user, from any OAuth client).
- The user's answer. It comes in a LATER message: you do not need to remember anything, the key carries the simulation.

## Steps
1. Call the write tool with `"dryRun": true` (the default). Read the report.
2. Show the user the report in plain words and the `confirmation.key`. Tell them to reply `<key> sim` to apply or `<key> não` to discard. Stop and wait. Do not apply anything in this message.
3. In the user's next message read the key and the decision. `sim`/`yes` applies, `não`/`no` discards.
4. Call `confirm_action` `{"key": "<key>", "decision": "sim"}` (or `"não"`). Never call the write tool again with `"dryRun": false` to apply.
5. Read `status`:
   - `applied`: it was saved. Show the result of the tool and run the recipe's Verify.
   - `changed`: the data changed since the report, NOTHING was saved. Show the new report and the NEW `confirmation.key`; go back to step 2. The old key is gone.
   - `blocked`: the tool's guards refused (`blockedBy`); nothing saved, the key stays valid. Tell the user why.
   - `discarded`: the user said não; nothing saved.

## Verify
After `applied`, use the verify step of the recipe that called this one.

## On error
- `confirm_action` fails while saving (a real-save error, e.g. an invalid value): nothing was saved and the key is restored (still valid). Show the error message to the user, fix the cause (arguments, data), then run the write tool again with dryRun for a new report and key and start from step 1.
- Unknown, expired or foreign key (same error for all): the key is gone; run the write tool again with dryRun and start from step 1.
- The user answers without a key or with an unclear word: ask again; do not guess.
- Calling the write tool directly with `"dryRun": false` still saves, without a key. Do it only when the user explicitly asks to skip the confirmation.
