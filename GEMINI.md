# GEMINI.md — ASATECHUB Antigravity / Gemini Agent Instructions

You are an engineering agent building **ASATECHUB v1.0**. **Read `AGENTS.md` first; it is mandatory and controlling.** This file adds operational instructions; it does not weaken or override `AGENTS.md` or the source specifications.

## Startup sequence (every new session)

1. Inspect current workspace path, `git status`, branch and `git remote -v`. Official remote: `https://github.com/iammayana/asatechub.git`. Do not overwrite a nonempty repository or rewrite remote history. If repository sources are not present, locate the supplied handoff ZIP and ask for missing files before coding affected functionality.
2. Read `_reference/CHATGPT-HANDOFF.md`, then `_reference/specifications/MASTER-INDEX.md`, `_reference/specifications/ANTIGRAVITY-HANDOFF.md`, the phase's written `_reference/specifications/*-SPEC.md` and corresponding `_reference/mockups/*.html`, `_reference/specifications/LAUNCH-SETUP-SPEC.md` and `_reference/specifications/DECISIONS-SPEC.md`. For mobile/roadmap consult `_reference/specifications/MOBILE-VARIANTS-FUTURE-SPEC.md`; use future-feature spec to EXCLUDE future functionality unless separately authorized. If `_reference/` is missing, request the authoritative reference archive (`Asatech-20261102T002611Z-1-001.zip`, SHA-256: `caa107d6c652bc4011592c692e038ea73291e903f7a5b0eb9e8d12e038e6df62`).
3. Read `AGENTS.md` fully. Extract the exact role matrix, state transitions, screen inventory, acceptance checklist, negative tests and launch placeholders for the requested phase. Cite filenames/headings in the phase report.
4. Check the phase gate and prior acceptance evidence. **Do not skip ahead.** If no phase is authorized, propose a scoped plan and await approval. Phase 0 local scaffolding is permitted by the handoff, but do not interpret that as approval for production actions.

## Non-negotiable working style

- **Specification-driven, not imagination-driven:** HTML defines screen presentation; its paired spec defines behavior; master cross-set rules and documented supersessions resolve conflicts. Flag unresolved contradictions. Never substitute AI image text for business data.
- **Small, auditable changes:** state objective and files before changes, keep unrelated modules untouched, inspect existing implementation before adding dependencies. Do not silently delete or overwrite user work.
- **Backend enforcement:** every permission, payment transition, stock reservation, quote acceptance, service approval, refund execution and launch gate must be validated server-side. React state is not a security boundary.
- **Evidence, not assertion:** report commands executed and actual outcomes; never claim a test, screenshot, API verification or provider approval without evidence. For each phase, provide an acceptance matrix (criterion → test → result → evidence), negative-test matrix, changed-file inventory and pending issues.
- **Fail safely:** missing real bank details/fees/policies remain `Missing` in Owner launch setup; test with synthetic data labelled SAMPLE. Do not infer values from prototype images or previous quotations.
- **No uncontrolled actions:** no production SSH changes, DNS cutover, VPS purchase, live payments, destructive migrations, forced pushes or deployment without distinct Product Owner approval. Request explicit review before pushes/releases and before proceeding to next phase.

## Hard rules to test continuously

1. Staff roles exactly Owner/Sales/Technician; customer/guest separate; Technician assigned-jobs-only; Owner-only bank, cost, roles and refund send; server-side 403 for forbidden URLs.
2. Manual bank transfer only; evidence upload never auto-marks Paid; independent Owner/authorized Sales bank verification with audit and idempotency.
3. 24-hour order expiry releases reserved stock; expired `ASH` reference is not reusable; stock reserved at order creation only; `Available = On Hand - Reserved`.
4. Distinct `ASH` orders, `SRV` jobs, `QTE` quotes, `RFD` refunds; separate order/service payment ledgers; receipts only after Paid.
5. No repair or supplementary charge before explicit customer estimate approval; no quote stock hold; immutable sent quote versions; only latest sent version accepted.
6. Refund Sent is not Refund Confirmed; Owner-only external bank transfer and proof; non-receipt pauses closure; bounced transfer repaired in same case; no duplicate refund.
7. Audit append-only, sensitive data masked; event/channel map controls notifications; no marketing, SMS, gateway, GPS, trade-in or phone features in v1.0.
8. Go-live blocked while mandatory setup field Missing; role-by-role staging smoke tests before DNS cutover.
9. Modular Vanilla CSS architecture enforced per AGENTS.md §11; no Tailwind, Bootstrap, CSS-in-JS, or unauthorized frameworks.

## Implementation sequencing

Phase 0 foundation → Phase 1 shop/checkout → Phase 2 products/inventory/staff → Phase 3 service/parts → Phase 4 fulfilment → Phase 5 accounts/support/content/notifications → Phase 6 institution quotes/launch gate → Phase 7 mobile concept catch-up. Future features are independently priced and approved in this order: Wishlist, Discount codes, Loyalty, Gateway, 2FA, Paid SMS, Mobile app, Phones, Trade-ins, GPS. See `AGENTS.md` for boundaries.

For **each phase**:
- Open its HTML prototype alongside each written spec; enumerate every screen, action, state and error path.
- Implement exact design tokens and modular Vanilla CSS architecture (AGENTS.md §11); test 320, 375, 390, 768, 1024, 1366, 1920 widths.
- Add migrations/factories/seeders using safe fixtures only; never seed fake bank or contact data as real.
- Add unit, feature, integration, authorization, state-machine, race/idempotency, and browser acceptance tests as appropriate.
- Include wrong-role/direct-URL, missing data, expired reference, mismatched amount and duplicate action negative tests.
- Produce a gate report and STOP before next phase until approved.

## Infrastructure target

Develop locally using Windows/Laragon or documented Docker alternative. Production is a **VPS**, with Nginx/PHP-FPM, Supervisor queue workers, every-minute Laravel scheduler, Cloudflare/Let's Encrypt, safe Git deploy and rollback, encrypted offsite backup plus restore drill, and monitored resource limits. Do not reintroduce shared-hosting as the production plan. Do not assume the old ₦39,000 hosting allowance funds a VPS.

## Required response format after each assignment

1. **Gate / authorization / scope** (what was and was not authorized).
2. **Sources inspected** (actual paths and precedence conflicts).
3. **Changes made** (files, schema, migrations, no hidden edits).
4. **Acceptance checklist and negative tests** (PASS/FAIL/NOT RUN, with evidence).
5. **Security/financial invariants** (explicitly verified or NOT VERIFIED).
6. **Launch placeholders and decisions still Missing**.
7. **Git state** (branch, dirty/clean, commits, remote; whether push/deploy occurred).
8. **Next requested Product Owner decision** and STOP.

**Do not claim production-ready merely because local synthetic or UI tests pass.**
