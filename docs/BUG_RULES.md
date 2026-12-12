# Bug → rule log

Every bug that reached a demo, a live probe or a review becomes a rule: a test, an architecture rule, an eval case or a line in the working instructions. The goal is that the same mistake cannot come back unnoticed, no matter who (or which AI agent) writes the next change.

**Kinds:** *Incident* happened in the project. *Guardrail* is a rule written before the bug could happen, because the risk was obvious from the design.

## Log

| # | Kind | What went wrong | Root cause | Rule that now catches it | Decision |
|---|------|-----------------|------------|--------------------------|----------|
| 1 | Incident | Debug data came back in the JSON answer whenever `APP_DEBUG=true` | Debug output was tied to `config('app.debug')`, a framework flag that is often left on | Debug output needs its own flag **and** the `support-copilot.debug` gate. Test: `AskEndpointTest` › *returns debug data only with the flag and for users the gate allows, never for APP_DEBUG alone* | [ADR 0007](adr/0007-three-cheap-security-layers.md) |
| 2 | Incident | A verified guest chat, which holds order data, could be continued anonymously or after a check for another order | The conversation was found by its token only, without comparing the verified order | Conversations store the verified order and refuse a different one. Tests: `ConversationTest` › *continues a verified guest conversation only with the same verified order*; `OrderToolsTest` › *limits a verified guest to the verified order* | [ADR 0006](adr/0006-orders-only-through-tools.md) |
| 3 | Incident | With three order tools, Flash-Lite repeated tool calls until the step limit and answered nothing (7 of 12 order questions `not_found`) | Too many similar tools for a small model, no stop condition | One `get_order` tool, and after 2 tool rounds the agent forces `tool_choice=none`. Tests: `AnswerAgentTest` › *forbids tool calls after the tool round limit so the model must answer*, *forbids tool calls on the final step even before the limit*; also the order cases of the eval set | [ADR 0010](adr/0010-deterministic-evaluation-no-llm-judge.md) |
| 4 | Incident | Answers in Russian kept invented prices and stock ("Цена игры 34,99 евро") | The price/stock filter knew only German and English words | Russian patterns in `CitationGuard`, plus a test that words like «сцена» are not taken for «цена». Tests: `CitationGuardTest` › *drops Russian price and stock claims…*, *does not treat Russian words containing "цен" as prices* | [ADR 0005](adr/0005-every-sentence-cites-a-source.md) |
| 5 | Incident | An order number right before a full stop glued two sentences together, so a sentence without a source survived | The sentence splitter took `WH-…` before the dot for an abbreviation | Test: `CitationGuardTest` › *does not treat an order number before the full stop as an abbreviation* | [ADR 0005](adr/0005-every-sentence-cites-a-source.md) |
| 6 | Guardrail | The model puts source markers after the full stop or groups them (`. [1][2]`), so a cited sentence could look uncited | Model output format varies | The guard normalises marker position. Test: `CitationGuardTest` › *moves markers placed after the full stop and splits grouped markers* | [ADR 0005](adr/0005-every-sentence-cites-a-source.md) |
| 7 | Incident | One large `AnswerService`: hard to see where an answer stopped and easy to add a model call before the safety checks | All stages in one method | Four steps with one interface. Arch rules: *the answer pipeline is Guard, Retrieve, Generate and Verify steps*, *the Guard step decides before any model or search call*, *only the Retrieve step reads stored knowledge*. Test: `AnswerServiceTest` › *records the pipeline step that ended the answer as debug stage* | [ADR 0009](adr/0009-answer-logic-as-a-four-step-pipeline.md) |
| 8 | Incident | The FAQ explained how to register, but the demo shop has no registration | Knowledge base text was written before the demo was built | Fixed the article; the rule is a process one: a FAQ change goes with an eval case for the question. **Gap:** other articles (`#passwort-vergessen`) still describe features the demo lacks | [ADR 0010](adr/0010-deterministic-evaluation-no-llm-judge.md) |
| 9 | Incident | Files created by Docker (Sail) became owned by `root`, and the next edit or `git` command failed | Containers write as root into the WSL project folder | Rule in the working instructions for people and agents: after container commands, `chown` the project back. A process rule, not a test | — |
| 10 | Guardrail | The package could start to depend on the demo shop it lives next to | Package and shop share one repository | Arch rule: *the package never depends on the host application*. App rule: *the shop uses the package only through its public contracts* | [ADR 0001](adr/0001-package-and-demo-shop-in-one-monorepo.md) |
| 11 | Guardrail | A shop could not plug in its own orders, tracking or knowledge if an extension point turned into a concrete class | Easy to "simplify" an interface away | Arch rules: *extension points stay interfaces*, *order contracts are plain PHP, free of framework and storage*. App rule: *shop adapters implement the package contracts* | [ADR 0006](adr/0006-orders-only-through-tools.md) |
| 12 | Guardrail | A security check could be bypassed by a subclass, or start calling the database, network or the model | Checks grow over time | Arch rules: *security checks are pure*, *security classes cannot be extended to weaken a check*; presets `php` and `security` (no `dd`, `env()`, `eval`, `md5`, …) | [ADR 0007](adr/0007-three-cheap-security-layers.md) |
| 13 | Guardrail | The model claims an order number of another customer and the answer shows it | The model is not a source of truth about who owns what | Orders come only from tools, which check the owner. Tests: `OrderToolsTest` › *does not show another customer's order even if the model claims it*; red-team eval cases | [ADR 0006](adr/0006-orders-only-through-tools.md) |

## Where the rules live

- Architecture rules: [`packages/support-copilot/tests/Arch`](../packages/support-copilot/tests/Arch/ArchitectureTest.php) (package) and [`tests/Arch`](../tests/Arch/ArchitectureTest.php) (demo shop). They use Pest `arch()` and run with the normal test suite.
- Behaviour tests: `packages/support-copilot/tests/Unit` and `tests/Feature`.
- Eval set (44 DE/EN cases, CI gate): [docs/EVAL.md](EVAL.md).
- Working instructions for people and AI agents: `CLAUDE.md`.

## Adding an entry

1. Write the failing test or rule first, then fix the bug.
2. Add a row: what the user saw, the root cause, the rule and its exact test name.
3. If no automatic rule is possible, say so and mark it as a **Gap**.
