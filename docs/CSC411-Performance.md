# Local performance protocol

The workload is authenticated, read-only and restricted to an authorized loopback fixture. It samples the order entry and daily dashboard paths in a 2:1 mix. Each virtual user waits 100–300 ms between requests. The shared login fixture exercises web and database response time, with login and browser render time outside the measurement.

Levels: 1 user as baseline, 5 users as the existing operational scenario, and 10 users as a stress case. Run each level three times against the same seed, executable and host with a separate warm-up. Use a 12-second measurement and spawn all virtual users at the start. Report aggregate and per-route p95, throughput, error rate and total requests for every run.

Acceptance gates established before execution: every repeat has p95 ≤ 2,000 ms and error rate < 1%. Treat this short experiment as a local fixture benchmark. Report whether the gates were reached for each level and preserve the CSV output.
