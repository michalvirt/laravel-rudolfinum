---
paths:
    - '**'
---

# General

## Run the full checks before returning changes

As the last step after any code change, before returning the work to the user, run `composer ci:check` and `composer test:browser`. Both must pass; fix every failure (do not skip or suppress checks) and rerun them. If a check cannot run, tell the user which one and why.
