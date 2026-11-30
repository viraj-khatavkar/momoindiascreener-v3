---
paths:
  - 'app/Actions/AdminProcess/**'
---

# Admin Process

## Apply the import order for the process date
From 2024-03-01, run Import market cap and then Import price to earnings after Apply corporate action adjustments and before Mark ETFs. From 2026-02-17, require `index.csv` and insert Import indices (`nse:import-indices --date=...`) immediately before Import market cap. Apply each change to eligible unfinished runs. Preserve existing step IDs, results, and output. Leave completed checklists as saved.

## Update shared assumed delistings as the final daily step
Append Update assumed delistings (backtest:update-assumed-delistings --date=...) after Copy instruments. It must wait for every earlier step, including daily calculation jobs. Add it to unfinished saved checklists without replacing existing step IDs, output, or status. Completed checklists stay unchanged; the command also runs directly for initial builds and historical repairs. Backtests reuse the shared market-data tables instead of calculating gaps for each run.

## Repeat the index and F&O imports from the daily process page
Admins apply replacement uploads manually with Import indices again or Import F&O membership again in the existing command block, including on completed runs. Reuse the queue action, append to the output history and restart live updates. Require all prior steps to be complete and the run to have no queued or running step. Keep the other completed commands locked.
