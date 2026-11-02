# ASATECHUB — Engineering Constitution (AGENTS.md)

**Applies to:** all coding agents, developers, scripts and reviews in the ASATECHUB repository. **Canonical remote:** `https://github.com/iammayana/asatechub.git`. **Production domain:** `asatechub.com` (Cloudflare; already registered). **Project:** ASATECHUB v1.0, Kaduna State, Nigeria.

## 1. Read-before-build contract

Before any phase or material change, read `_reference/CHATGPT-HANDOFF.md`, then `_reference/specifications/MASTER-INDEX.md`, `_reference/specifications/ANTIGRAVITY-HANDOFF.md`, the relevant `_reference/specifications/*-SPEC.md` **and matching HTML prototype in `_reference/mockups/`**, `_reference/specifications/LAUNCH-SETUP-SPEC.md`, `_reference/specifications/DECISIONS-SPEC.md`; read `_reference/specifications/MOBILE-VARIANTS-FUTURE-SPEC.md` when dealing with roadmap/mobile; read `_reference/specifications/FUTURE-FEATURES-SPEC.md` only to enforce v1.0 exclusions unless a future feature is separately authorized.

**Local Reference Package Prerequisite:** All original mockups (23 HTML prototypes, 84 WebP screenshots, 1 reference logo) and 21 Markdown specifications are maintained locally in the `_reference/` directory. They are intentionally excluded from Git tracking and production deployment via `.gitignore`. A fresh clone of this repository without the local reference package does not possess full specification coverage. The authoritative reference archive is `_reference/Asatech-20261102T002611Z-1-001.zip` (SHA-256: `caa107d6c652bc4011592c692e038ea73291e903f7a5b0eb9e8d12e038e6df62`). If missing or damaged, STOP the affected implementation, identify missing sources, and request them; do not recreate requirements from memory.

**Authority and conflict resolution:** Explicit current Product Owner instruction > handoff's documented supersessions > `MASTER-INDEX.md` cross-set rules > matching written `*-SPEC.md` (behavior, permissions, acceptance) > matching `.html` (screens/layout/copy) > images (visual direction only). `MOBILE-VARIANTS-FUTURE-SPEC.md` supersedes the master roadmap **only** for Phase 0 sign-off gate, Phase 7 Mobile Round 2, and future-phase order. `REFUND-EXECUTION-SPEC.md` and the handoff's 2 Nov 2026 confirmed refund rule supersede older refund-role wording. Never silently choose between conflicting authoritative rules: record conflict, conservative behavior and Product Owner decision needed. Decision-pack proposals are NOT signed-off decisions.

**Expanded email prototype:** Reference mockups contain `email.html` (expanded orders/service/quotes/refunds/support/account/staff templates) and `email(1).html` (older five-template set). Use the expanded file in `_reference/mockups/email.html`, verify by refund-reminder and wider template coverage, and report which file was used. All WebP/image data is **non-authoritative**: never copy invented First Bank `0123456789`, support emails, USD prices, Lagos free-delivery promises, incorrect reference formats or other mock figures. Label any examples `SAMPLE — NOT REAL`.

## 2. Product and design fidelity

Official name **ASATECHUB**, never ASA TECH in production. Old logo is reference only; an **approved ASATECHUB wordmark** is a launch blocker. Tagline: *Technology • Reliability • Customer Satisfaction*. Positioning: *Your Partner for Computer Products and ICT Solutions*. Products: laptops, desktops, projectors, printers, computer accessories and other ICT equipment; services: repairs, software installation, ICT support, maintenance and troubleshooting. Do not advertise unapproved categories or capabilities.

Implement every relevant prototype's screens, states, actions, empty/loading/error conditions, keyboard behavior and mobile layouts; map each to written acceptance criteria. Do not substitute generic dashboards or redesign flows. Design tokens: Navy `#050B50`, Blue `#0737A6`, Cyan `#00C8F8`, Ink `#0F172A`, Muted `#64748B`, Surface `#FFFFFF`, Surface-alt `#F8FAFC`, Border `#E2E8F0`; container `1200px`; radii `8/12/20px`. Test at `320/375/390/768/1024/1366/1920px`, product grid `4/3/2/1` columns by breakpoint, touch targets >=44px. Respect accessible labels, focus, contrast, semantic controls, reduced-motion preference, and responsive overflow.

## 3. Technology and environment

Use a **modular Laravel monolith** with React, TypeScript, Inertia, Vite, MySQL, Laravel session authentication and modular vanilla CSS. Verify actual PHP/Laravel compatibility and required extensions rather than assuming version availability. Prefer native Windows/Laragon for local development, Docker as documented alternative. Use queues and Laravel scheduler; production target is **VPS, not shared hosting**. VPS architecture: Nginx, isolated PHP-FPM web workers, Supervisor-managed queue workers, every-minute scheduler, Cloudflare DNS, Let's Encrypt, Git deployment/rollback, encrypted off-VPS backups with isolated restore verification and proportionate monitoring. Do not procure a VPS or change DNS without explicit authorization. The prior ₦39,000 shared-hosting allowance is **not** an approved VPS budget; re-agree commercially before purchase.

## 4. Roles and data boundaries

Exactly **three staff roles**: `Owner`, `Sales`, `Technician`; one staff person, one role. Customer and Guest are actors, **not additional staff roles**. Server-side authorization is mandatory on routes, actions, queries, downloads and background jobs; UI hiding alone is never authorization. Owner alone controls bank details, roles/staff, cost price/margins, stock-count approval and refund execution. Authorized Owner/Sales may independently verify order/service bank transfers. Sales can enter stock counts, not approve stock changes. Technician sees assigned jobs only: no payment verification, bank, cost, stock, quote, refund, fulfilment, reports or settings. No customer-to-staff promotion by URL/API manipulation. Never deactivate the last active Owner. Deactivation blocks login but preserves history. Reports and exports must be role-safe, date-ranged, and Paid-order based where specified; do not fabricate zero metrics for no-data periods.

## 5. Financial and transactional invariants

- **v1.0 payment method: manual bank transfer ONLY.** No Paystack/Flutterwave, cards, payment links or auto-paid webhook flows. Transfer screenshot/reference is **evidence, not verification**. Only authorized staff after independently checking bank records can mark Paid; record actor, time, verified amount, order/service reference and audit event. Handle mismatched, duplicate, stale and late transfers without auto-matching.
- Guest checkout and optional customer accounts. Collection and delivery, with Owner-configured fees. Order payment deadline **24 hours from order creation** (including quote-converted order creation); expire server-side and release reservation; old reference cannot be reused for payment. Awaiting Payment customer cancellation releases stock; Verification Pending cancellation is a staff-reviewed request; after Paid use refund workflow, not Cancel.
- Reference namespaces **never mixed**: orders `ASH-…`, service `SRV-…`, quotes `QTE-…`, refunds `RFD-…`. Quote-converted order bank narration uses **ASH order reference**. Keep product-order and service-payment ledgers, receipts and exports separate. Receipts only after Paid.
- Stock `Available = On Hand − Reserved`; reserve atomically **only when an order is created**, never on cart, service booking, quote request or quote send. Prevent oversell with DB transactions/locks and idempotency. Customers see stock badges, never counts, reservations, costs or internal notes.
- **Refunds:** `Requested → Under Review → Approved → Refund Sent → Refund Confirmed` or `Rejected` (reason and appeal). `Forwarded to Owner` is an internal Under Review stage. Sales forwards only; Owner verifies original Paid, eligibility, cumulative amount <= paid, destination and duplicates, executes real transfer **outside** app, then records mandatory transfer reference/date/amount/masked destination/proof. `Refund Sent ≠ Refund Confirmed`. Customer non-receipt pauses auto-closure; bounced transfer corrected **within same case**. Only after configured, approved 24–72-hour reminder/confirmation policy may scheduled auto-closure occur. Confirmed refund is locked; no duplicate case/second refund. Full/partial labels `Refunded`/`Partially Refunded`. Do not implement unspecified reminder cadence or fixed-vs-per-case window without sign-off.
- **Services:** `Received → Diagnosing → Estimate Sent → Approved/Declined → In Repair/Support → Awaiting Parts → Ready → Paid → Receipt Issued → Collected/Delivered → Completed`, with permitted branches per spec. No work or extra charge before customer approval; supplementary estimate needs fresh approval. Decline does not authorize work. Completed job is not reopened; returning fault is a new `SRV` case referencing prior job. Service payment timing and diagnosis fee are **open decisions**, not assumptions.
- **Quotes:** request/review/versioned send/accept/revise/decline/expire/convert per spec. Sent quote versions immutable; only latest sent version may be accepted. No stock reservation until conversion to order; recheck availability and lock accepted prices for that order; insufficient stock requires staff/customer resolution, never silent short-ship.
- **Fulfilment:** Paid-only processing; collection verification, delivery timing/fees and courier details must come from signed-off setup. Delays require reason, new ETA and customer communication. Never auto-ship or auto-refund from problem triage.

## 6. Operational state, notifications and safety

Use **exact state labels and transitions** from `CHATGPT-HANDOFF.md` §5.4 and each governing spec; do not casually rename or collapse states. Low stock uses Available <= threshold, one open alert/product, auto-resolve only; parts and shop inventory separate with audited transfers and receipt inspection. Content: `Draft → Awaiting Approval → Published/Rejected → Unpublished`; testimonials require recorded permission; only one active homepage banner, expired banners deactivate. Until content approver is signed off, Owner handles approval.

Notification centre links to source queues and never performs their actions; per-user read state. Email sends **only** for events in `NOTIFICATIONS-SPEC.md` Event → Channel Map; refund reminders are scheduled exception. No marketing email, paid SMS or daily digest without authorization. Use expanded `email.html`, responsive 600px table emails, text fallback, one primary CTA, reference on transactional mail, no full bank details/passwords/margins/stack traces. Preserve exact error behavior in `ERRORS-MAINTENANCE-SPEC.md` (notably 401 vs 403, 419, field-level 422, 429, safe 500 incident reference, 503).

## 7. Secrets, audit, files and security

Use `.env.example` with placeholders; `.env`, secrets, personal data, database dumps and backups must never be committed. Mask bank details outside Owner bank-management screen, and do not place full account numbers in email, notifications, logs, exports or support replies. Audit log is append-only, immutable to all roles, with actor/action/entity/timestamp and safe metadata. Enforce validation, CSRF, authorization, safe file types/sizes, private storage, download permissions, rate limits, secure cookies, and sanitized error messages. Do not promise data preservation after session expiry without implementation proof. Test duplicate submissions and idempotency for checkout, payments, refunds, stock and quotes.

## 8. Placeholders and launch gate

Any `[CLIENT TO SUPPLY]`, `[TO BE CONFIRMED BY ASATECHUB]`, missing bank/contact data, fees, courier, delivery ETA, warranty, hours, refund terms, file limits, bin locations, collection method, social links or wordmark remains an **Owner-entered launch-setup field with Missing status**, never invented. Decisions in `DECISIONS-SPEC.md` require actual sign-off. Scaffold and test with clearly labelled synthetic fixtures; do not silently promote sample values to production. **Go-live gate fails while any launch blocker is Missing**. Staging acceptance and role smoke tests (Owner, Sales, Technician, Customer, Guest) precede DNS cutover.

## 9. Phase boundaries and delivery gates

- **Phase 0:** repo/environment, Laravel/React/Inertia scaffolding, design tokens, auth, roles, audit foundation, launch placeholders, decision sign-off model; **no feature screens**.
- **Phase 1:** shop, product detail, cart, manual bank transfer, order tracking, 24-hour expiry/stock release, guest checkout, paid-only receipts.
- **Phase 2:** products, inventory, counts, staff/permissions, audit viewer, role-safe reporting.
- **Phase 3:** services, estimates/supplements, payments, parts/receiving and receipts.
- **Phase 4:** paid-only fulfilment, delivery/collection, exceptions and reports.
- **Phase 5:** accounts, support, testimonials, content, notifications, expanded emails, errors/maintenance.
- **Phase 6:** institution quotes, launch setup/go-live gate, staging acceptance.
- **Phase 7:** Mobile Round 2 **concept/layout catch-up only**; future features remain disabled and unbuilt.
- **Future, separate authorization and price for EACH:** Wishlist → Discount codes → Loyalty → Gateway → authenticator 2FA → Paid SMS → Mobile app → Phones/repairs → Trade-ins → Live GPS. Gate must be explicitly cleared before any implementation.

At the end of **every** phase, run the corresponding spec's complete acceptance checklist and negative tests, including direct forbidden URL, wrong role, expired reference, amount mismatch, duplicate verification, race/idempotency, responsive/mobile and accessibility tests. A screen passing visually does not mean the phase passed. Record coverage, unresolved issues, screenshots, migrations, files changed and regression results. Stop for Product Owner review before starting the next phase. Local build is authorized; **production deployment, DNS changes, paid procurement and destructive actions require separate explicit approval**. Git pushes and releases require review of diff and approved scope; never force-push or erase uncommitted work.

## 10. Change protocol

1. Inspect source/spec/current repository and `git status` before editing; identify target phase and acceptance checklist.
2. Write an implementation plan and conflict/open-decision register; keep unknowns as placeholders.
3. Make smallest phase-scoped changes, migrations backward-compatible where possible; never change historical financial records casually.
4. Run automated tests and negative tests, review security and role isolation, verify mockup fidelity at required viewports.
5. Produce a concise evidence report: sources read, exact changed files, tests and failures, pending launch blockers, Git state and next gate. Never claim tests or provider facts that were not actually verified.

**Commercial boundary:** earlier proposed development fee ₦350,000 (milestones ₦175k/₦105k/₦70k), domain already purchased. VPS cost requires new agreement; institution quote feature's inclusion in original fee is unresolved. Engineering agents may not revise pricing or commit the business to costs.

## 11. Frontend Styling Architecture & ASATECHUB Brand Design System

### 11.1 Mandatory Styling Framework
ASATECHUB v1.0 frontend must strictly use:
- **Vanilla CSS (CSS3 / modern standards-based CSS)** with native Grid, Flexbox, custom properties, logical properties, and media queries.
- **React + TypeScript + Inertia.js** for frontend application logic and server-driven page rendering.
- **Vite** for frontend asset bundling and compilation.
- **CSS Custom Properties (CSS variables)** for all shared tokens, semantic colors, spacing, and layout dimensions.
- **Reusable CSS classes** and component-specific stylesheets; no utility-first framework.
- **Mobile-first responsive layouts** across all customer and administrative screens.

**Prohibitions:**
- Do **NOT** install or introduce Tailwind CSS, Bootstrap, Bulma, Foundation, Material UI, Chakra UI, Ant Design, or any other third-party CSS/UI framework without explicit Product Owner authorization.
- Do **NOT** add Sass, Less, CSS-in-JS, `styled-components`, or `emotion` as styling dependencies.
- Native modern CSS satisfies all design requirements while eliminating external runtime overhead and framework churn.

### 11.2 Required Modular CSS Architecture
All frontend styling must be organized under `resources/css/` following this modular hierarchy:

```
resources/
└── css/
    ├── app.css              # Main entry point importing all layers in prescribed order
    ├── tokens.css           # Raw design tokens: brand colors, scale, typography, radii, containers
    ├── variables.css        # Semantic aliases, surface roles, contextual state variables
    ├── assets.css           # Logo treatments, image containers, media display, asset sizing
    ├── base.css             # CSS reset/normalization, element defaults, baseline accessibility
    ├── typography.css       # Headings, body copy, link treatments, labels, text scale
    ├── layout.css           # Layout containers, main grid wrappers, sections, shell layout
    ├── utilities.css        # Documented, restrained utility classes (display, alignment helpers)
    ├── components/          # Reusable UI component stylesheets
    │   ├── buttons.css      # Primary, secondary, danger, outline, and disabled button states
    │   ├── forms.css        # Inputs, textareas, selects, checkboxes, inline validation states
    │   ├── cards.css        # Product cards, summary cards, stat cards, elevation styling
    │   ├── navigation.css   # Header, sticky nav, mobile drawer, bottom mobile bar, breadcrumbs
    │   ├── tables.css       # Data tables, responsive card-table transformation, sticky headers
    │   ├── modals.css       # Dialog overlays, confirmation modals, slide-in drawers
    │   └── notifications.css# Toast alerts, inline banners, status badges
    └── pages/               # Screen-specific overrides only where genuinely non-reusable
        ├── storefront.css   # Homepage, product catalog, product detail specific layouts
        ├── checkout.css     # Single-page checkout steps, bank instruction panel
        ├── account.css      # Customer dashboard, address book, order history
        ├── services.css     # Service booking form, repair timeline, estimate card
        └── admin.css        # Staff dashboard grids, payment verification queue, fulfilment queue
```

**Architectural Rules:**
- `app.css` is the sole entry point bundled by Vite; all layer imports must maintain cascade order: `tokens` → `variables` → `base` → `typography` → `layout` → `components` → `pages` → `utilities`.
- Design tokens must be defined once in `tokens.css`; never redeclare raw token values across component or page stylesheets.
- These rules govern Phase 0 setup and subsequent feature phases. **Do not create or edit CSS source files during governance-only tasks.**

### 11.3 Approved ASATECHUB Color Theme & Tokens
The approved design specifications from the mockups and handoff are:

| Token Name | Hex Value | Semantic Role in ASATECHUB Application |
| :--- | :--- | :--- |
| **Navy** | `#050B50` | Primary brand identity, dark headers, footers, high-contrast surfaces |
| **Blue** | `#0737A6` | Primary interactive elements, primary action buttons, links |
| **Cyan** | `#00C8F8` | Brand accent, active indicators, focus rings, call-out highlights |
| **Ink** | `#0F172A` | Primary text color, high-contrast headings, body typography |
| **Muted** | `#64748B` | Secondary text, field labels, metadata timestamps, table headers |
| **Surface** | `#FFFFFF` | Primary card background, dialog surfaces, clean light containers |
| **Surface Alt** | `#F8FAFC` | Page body background, table alternating rows, secondary panels |
| **Border** | `#E2E8F0` | Structural dividers, input borders, card boundaries, table rules |

**Prescribed Token Definition (`tokens.css`):**
```css
:root {
  /* Brand Identity Palette */
  --color-navy: #050B50;
  --color-blue: #0737A6;
  --color-cyan: #00C8F8;

  /* Typography & Neutral Palette */
  --color-ink: #0F172A;
  --color-muted: #64748B;

  /* Surface & Boundary Palette */
  --color-surface: #FFFFFF;
  --color-surface-alt: #F8FAFC;
  --color-border: #E2E8F0;

  /* Semantic Feedback Palette (from approved specifications) */
  --color-success: #15803D;
  --color-warning: #B45309;
  --color-danger: #B91C1C;

  /* Layout, Radii & Interaction Dimensions */
  --container-max: 1200px;
  --radius-sm: 8px;
  --radius-md: 12px;
  --radius-lg: 20px;
  --touch-target-min: 44px;
}
```

**Token Usage Standards:**
- All components must reference CSS variables directly:
  ```css
  .primary-button {
    background-color: var(--color-blue);
    color: var(--color-surface);
    border-radius: var(--radius-md);
    min-height: var(--touch-target-min);
  }
  ```
- Never hardcode raw hex values (`#050B50`, `#0737A6`, etc.) in individual component or page stylesheets.

### 11.4 Branding & Visual Identity Rules
- **Official Brand Name:** **ASATECHUB** (never ASA TECH).
- **Domain:** `asatechub.com`.
- **Positioning Statement:** *Your Partner for Computer Products and ICT Solutions*.
- **Tagline:** *Technology • Reliability • Customer Satisfaction*.
- **Brand Aesthetic:** Professional, clean, accessible, and dependable. Avoid decorative gradients, excessive animations, or generic AI artwork.
- **Logo Integrity:** The original "ASA TECH" logo is strictly reference-only and must never appear in production assets, favicons, emails, or receipts. The approved ASATECHUB wordmark is a launch blocker and must be signed off by the Product Owner in Launch Setup.

### 11.5 Responsive Design & Grid Behavior
The application must be verified at the following seven mandatory responsive test widths:
- **320px** (Mobile Small / Stress test: wrapping chips, stacked actions, no horizontal scroll)
- **375px** (Mobile Standard)
- **390px** (Modern Mobile)
- **768px** (Tablet / Two-column card grids)
- **1024px** (Desktop Small / Three-column grids)
- **1366px** (Desktop Standard / Four-column product grids)
- **1920px** (Wide Desktop / Constrained within 1200px container)

**Product Grid Rules:**
- Desktop ($\ge 1024\text{px}$): 4 columns.
- Medium Tablet ($769\text{px} - 1023\text{px}$): 3 columns.
- Mobile ($361\text{px} - 768\text{px}$): 2 columns.
- Small Mobile ($\le 360\text{px}$): 1 column.

**Accessibility & Operability Standards:**
- Minimum interactive touch target: **44px $\times$ 44px** on all clickable and tappable elements.
- Visible focus indicators: Outline using `--color-cyan` via `:focus-visible` on all interactive controls.
- Color contrast: WCAG AA compliance ($4.5:1$ for normal text, $3:1$ for large text).
- Responsive overflow: No horizontal scrollbars on viewports down to 320px (except intentional, touch-friendly table scrolling with sticky first column).
- Reduced motion: Respect user system settings via `@media (prefers-reduced-motion: reduce)`.
- Explicit UI states: Comprehensive visual handling for default, hover, active, focus, disabled, loading (skeleton), and empty conditions.

### 11.6 CSS Engineering Constraints & Prohibitions
1. **No default inline styling:** All styles must live in modular CSS files; inline styles are forbidden except for dynamically calculated server values (e.g., progress percentages).
2. **No raw color literals:** All colors must resolve through CSS custom properties.
3. **No duplicate component definitions:** Reusable UI components (buttons, badges, modals) must have one canonical styling file in `components/`.
4. **No unjustified `!important`:** Specificity must be managed by stylesheet order and class composition.
5. **No uncontrolled global selectors:** Style application through class names; do not style raw HTML tags (`div`, `span`, `input`) globally outside `base.css`.
6. **No unauthorized UI frameworks:** Tailwind, Bootstrap, and CSS-in-JS are strictly forbidden.
7. **No mock data from AI images:** Never extract fictional branding, addresses, or prices from mockup images into stylesheets.
8. **No CSS-only security boundaries:** UI hiding via CSS (`display: none`) is presentation only; server-side authorization is mandatory on every route, action, and query.
9. **No prototype flow alteration:** CSS styling must accurately reflect the screens, states, and steps in the authoritative HTML prototypes.
10. **Preserve full operational states:** Beautiful design must never replace or omit documented error, empty, or loading states.
