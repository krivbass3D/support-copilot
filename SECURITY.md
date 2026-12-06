# Security policy

Support-Copilot is a portfolio project with a demo shop that uses synthetic data only. Security is a core topic of the project (prompt injection, cross-customer data access, PII masking), so reports are welcome.

## Reporting a vulnerability

Please report vulnerabilities privately via [GitHub security advisories](https://github.com/krivbass3d/support-copilot/security/advisories/new), not in public issues. Include the steps to reproduce and, for prompt-injection findings, the exact question and the observed answer.

Especially interesting:

- a question that makes the assistant reveal another customer's order;
- a prompt injection that passes the detector and changes the assistant's behaviour or leaks its instructions;
- personal data (e-mail, phone, IBAN, card, address) that reaches the model, the database or the request log unmasked.

## Scope

The `main` branch. The demo credentials in `.env.example` and in the README are intentionally public and belong to synthetic accounts.

## Design

How the assistant is protected is described in [docs/DECISIONS.md](docs/DECISIONS.md#6-three-cheap-security-layers) and [docs/GDPR.md](docs/GDPR.md).
