# ADR-0002: Lunar as the shop engine

- **Status:** Accepted
- **Recorded:** 2026-12-11
- **Origin:** Moved from [DECISIONS.md](../DECISIONS.md), where it was first written as Decision / Why / Trade-off.

## Context

The demo needs a believable Laravel shop with products, orders and an admin panel that can host the handoff queue.

## Decision

Lunar 1.5 core and its Filament admin panel. The storefront is a small custom Livewire app without cart or checkout.

## Consequences

**Positive**

- Laravel-native, with a real admin panel for the operator queue and logs.

**Negative**

- No checkout, so orders are seeded. That is enough for order-status questions.

## Alternatives considered

- Lunar's Livewire starter kit: no stable release for Laravel 12 at the time.
- Aimeos: brings its own stack.
- Bagisto: Vue storefront, further from the Laravel + Livewire stack.
