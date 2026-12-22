# HTTP comparison

Run the same seven workloads against plain PHP, Cicada, Flight 3.19.5 and Slim 4.16.3.
Cicada has three configurations and Slim has two. See the [published measurements](published.csv)
and [charts and interpretation](https://grobmeier.solutions/cicada/benchmarks/).

## Run locally

Use a Git checkout, Docker with Linux containers, a POSIX shell and Python 3.
Allow Docker to read this checkout. The first run downloads images and the two
comparison frameworks. Their Composer lock files belong to these fixtures only.

From the repository root, run these commands on an idle machine.

```sh
cd benchmarks/http
sh install.sh
sh run.sh smoke
sh measure.sh
```

The smoke test checks all 49 cases before you spend time on measurements.
The full run replaces the local files in `runs/`, `results.csv` and `workers.csv`.
Use `python3 analyse.py` to check and summarise the three JSON files again.
Keep the raw files with your machine details, Docker limits and Git revision.

By default, the harness tests the current checkout. To test the original
published revision instead, run these commands from this directory after installation.

```sh
mkdir -p runs/baseline
git -C ../.. archive 3a4ec8bc014c93a21acdd635629e5a9a6778f130 native | tar -xf - -C runs/baseline
CICADA_NATIVE="$PWD/runs/baseline/native" sh measure.sh
```

## Read the results

The containers share an isolated loopback network. Each configuration has four
PHP 8.4.29 FPM workers with OPcache. Four clients send requests through nginx.
The harness warms the applications, checks responses and varies execution order.
Each launch measures seven batches of 300 requests per case. Three launches give
6,300 samples per case and 308,700 measured requests in total.

- `rps` is the median of 21 batch rates. The last three columns show the median for each launch.
- `p50_us` and `p95_us` are client latency percentiles across all samples. `fpm_us` is the median server time.
- `peak_KiB` is the median PHP peak allocation from 36 separate probes. `reserved_MiB` measures memory reserved by PHP.
- `workers.csv` records process memory after the small workloads and again after the full suite. RSS includes shared pages.

The fixtures measure warm HTTP requests. They exclude TLS, databases, external services and first-use cache creation.
Expect different numbers on different machines. Compare frameworks within the same run.
