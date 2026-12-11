# ADR-0001: Package and demo shop in one monorepo

- **Status:** Accepted
- **Recorded:** 2026-12-11
- **Origin:** Moved from [DECISIONS.md](../DECISIONS.md), where it was first written as Decision / Why / Trade-off.

## Context

A real shop would install a support assistant, not fork a demo app. At the same time the project needs a believable shop to demo the assistant, and one repository is easier to develop, test and show.

## Decision

All assistant logic lives in `packages/support-copilot` (namespace `Krivbass3d\SupportCopilot`). The demo shop in `app/` provides knowledge sources, orders, tracking and live product facts through interfaces. The package is developed as a Composer path repository in the monorepo, mirrored by a split workflow into the read-only repository `krivbass3D/laravel-support-copilot` and published on Packagist as `krivbass3d/support-copilot`.

## Consequences

**Positive**

- Clean boundaries: the package has no idea what Lunar is; everything shop-specific lives in `app/Shop`.
- The package is a reusable product, installable with `composer require`.

**Negative**

- More interfaces and wiring than a single app would need.
- Releases need a prefixed tag (`package-v1.0.0` in the monorepo becomes `v1.0.0` in the split repository).

## Alternatives considered

- A single Laravel app: faster to start, but nothing reusable and no enforced boundary.
- Two separate repositories from day one: cleaner history, but every change to the package and the demo would need two pull requests.
