# Local performance protocol

The workload is authenticated, read-only and restricted to an authorized loopback fixture. It samples the order entry and daily dashboard paths in a 2:1 mix. Each virtual user waits 100–300 ms between requests. The shared login fixture exercises web and database response time, with login and browser render time outside the measurement.

Levels: 1 user as baseline, 5 users as the existing operational scenario, and 10 users as a stress case. Run each level three times against the same seed, executable and host with a separate warm-up. Use a 12-second measurement and spawn all virtual users at the start. Report aggregate and per-route p95, throughput, error rate and total requests for every run.

Acceptance gates established before execution: every repeat has p95 ≤ 2,000 ms and error rate < 1%. Treat this short experiment as a local fixture benchmark. Report whether the gates were reached for each level and preserve the CSV output.

## Reproduce

Start a separate local CQMS testing instance seeded by the guarded test seeder. Load the synthetic history with `python3 scripts/load-fixtures.py` and point it only at that isolated test database. Sign in as the seeded cashier using Playwright and save the cookie array from the browser context to a private temporary file. Set `CQMS_LOCUST_COOKIE_FILE` to that path. Keep the file out of Git and remove it after use.

For each value of USERS (1, 5 and 10), execute three runs under comparable host conditions:

```bash
locust -f scripts/csc411/locustfile.py --headless --host http://127.0.0.1:8104 \
  --users "$USERS" --spawn-rate "$USERS" --run-time 12s --csv "$RUN_NAME" --only-summary
```

The nine trial results are indexed in [execution evidence](evidence/csc411/README.md).
