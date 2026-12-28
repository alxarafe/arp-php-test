# Contributing to ARP-PHP-Test

Read [AGENTS.md](AGENTS.md), the [architecture](docs/architecture/README.md)
and the [documentation index](docs/README.md) before changing the application.

## Development workflow

Work on a focused branch from the intended integration branch. Follow
`.editorconfig` and the existing style configuration. Review the diff and run
`git diff --check`. Add targeted regression tests for behavior changes.

Consume public ARP APIs rather than copying engine internals. Engine and contract
changes belong in their respective repositories. Preserve the locked engine
revision unless a dependency update is explicitly part of the task.

## Local verification

Use a fresh development checkout and follow the
[getting-started guide](docs/public/en/getting-started/getting-started.md).
Use a unique Compose project name and an unused loopback port if another stack
is running. For example, from a fresh checkout:

```sh
cp .env.example .env
export COMPOSE_PROJECT_NAME=arp-php-test-review
# If needed, set an unused APP_PORT in .env before starting.
docker compose up --build -d
```

Wait for the health endpoint at the configured port before running:

```sh
docker compose exec -T app composer validate --strict --no-check-publish
docker compose exec -T app composer check-platform-reqs
./bin/check
```

See the [quality index](docs/qa/README.md) and [CI workflow](.github/workflows/ci.yml)
for the individual checks. Integration tests modify the dedicated integration
database; never run them concurrently or against application data.
Stop your stack with `docker compose down`. Remove volumes only when you have
verified that they belong to your disposable review stack and need not be retained.

## Documentation and review

Keep the English and Spanish README equivalent and maintain Spanish essentials.
Advanced guides may remain English-only. Update relevant guides and the Unreleased
changelog, preserve historical records and verify links and examples from an
independent checkout. Report checks run, results and limitations in the pull request.
Do not claim a release or complete ARP conformance without evidence.
