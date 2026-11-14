# DESIGN_HISTORY.md

**Project:** Sistem Inventaris Aset — Paroki St. Yakobus
**Written for:** a later Claude session picking this work up
**As of:** 28 August 2026
**Current phase:** Architecture v1 frozen. Phase 2 (implementation) authorized but **blocked** — see §9.

---

## 1. What this system is

A multi-tenant church asset inventory system replacing an Excel-based process.
Three tenants: **SY** Paroki St. Yakobus (parent), **JP** Kapel John Paul II,
**AG** Stasi Agustinus. Seven authenticated roles. 114 screens in the blueprint;
Group A+B (7 screens) is the current scope.

Target stack: Laravel 13, Inertia, React, TypeScript, Tailwind v4, shadcn/ui,
Vite, Pest, Vitest, Laravel Boost.

---

## 2. Source documents

Authority order, highest first:

1. **Explicit decisions in the user's prompts** — these have twice revised the MRD.
2. **Master Requirement Document v9.5** (`extracted/Master_Requirement_...txt`) —
   business rules (`BR-*`), functional requirements (`FR-*`), architecture
   decisions (`AD-*`), design decisions (`DD-*`), the role authority matrix
   (Section 8).
3. **UI/UX Blueprint v1.1** (`extracted/UI_Blueprint_...txt`) — screen IDs
   (`SCR-*`), information architecture, navigation, role-to-screen access
   matrix (✓ / L / —), responsive priority (`RP-*`), screen states (ST-P1…P7),
   binding rules K-01…K-10, N-01…N-05, S-01…S-05, user flows (`UF-*`).
4. **Fondasi Desain** — the design foundation this project produced (§4 below).
5. **Approved Group A+B prototype** — visual implementation reference.

Both source documents are Word files; extracted plain text lives in `extracted/`.
The MRD's Section 7.3 schema is explicitly **not** a reference (it is stale v2.0);
Sections 7.1–7.2 govern.

---

## 3. Chronology

| #   | Turn                                                  | Output                                                                                                                            |
| --- | ----------------------------------------------------- | --------------------------------------------------------------------------------------------------------------------------------- |
| 1   | Read both source documents                            | —                                                                                                                                 |
| 2   | Scope questions asked and answered                    | Indonesian UI, foundation sheet first, all three handoff forms, phone frame + bare viewport, real seed data, three tenant colours |
| 3   | **Fondasi Desain** built                              | `Fondasi Desain - Inventaris Aset.dc.html`                                                                                        |
| 4   | **Group A+B prototype** built                         | `Grup A+B - Shell, Login, Dashboard.dc.html`                                                                                      |
| 5   | **Design gate audit** — 18 categories                 | 3 CRITICAL + 5 MAJOR found and fixed                                                                                              |
| 6   | Production-implementation prompt → Phase 1 requested  | Codebase requested; none existed                                                                                                  |
| 7   | **Fase 1** greenfield architecture (multi-database)   | `Fase 1 - Rencana Arsitektur v2.dc.html`                                                                                          |
| 8   | **Architecture correction gate** — single DB mandated | `Arsitektur v1 - Grup A+B.dc.html`                                                                                                |
| 9   | **Architecture freeze** + Phase 2 authorized          | Four ADRs written to `docs/adr/`                                                                                                  |
| 10  | Open questions Q-01…Q-05 answered                     | ADR-002 reversed; `docs/decisions-resolved.md`                                                                                    |

---

## 4. Design foundation — decisions and why

Built on the **Modernist** design system (bound at `_ds/modernist-…/`): Archivo
throughout, zero radius, 2px rules, mono red-on-light, flush-left everything.

### The three signal channels (K-06, FR-20) — the shaping decision

One asset can simultaneously carry an asset status, transaction conditions, and a
record state. K-06 forbids drawing them alike. They were given **structurally
different shapes**, not just different colours, because colour alone fails for
colour-blind users and fails in black-and-white print:

| Channel | Concept                                            | Shape                      | Cardinality  |
| ------- | -------------------------------------------------- | -------------------------- | ------------ |
| 1       | Asset Status (Baik, Rusak Berat, Hilang…)          | **solid badge**            | exactly one  |
| 2       | Transaction Condition (Dalam PO Aktif, Terlambat…) | **outlined chip + icon**   | zero or many |
| 3       | Record State (Draft)                               | **page/card-width banner** | zero or one  |

Badge colour groups by the status's three behaviour flags
(`dihitung_aset_aktif`, `wajib_diaudit`, `mengunci_transaksi`) — **not** by status
name, because BR-165 makes behaviour flag-driven and Admin can add statuses
(DD-46). Implementation keeps three separate components — `StatusBadge`,
`ConditionChip`, `DraftBanner` — deliberately not sharing code so a later
developer cannot merge them.

### Error vs warning (S-03, BR-178)

Different **shapes**, not different colours: error is a filled box with a 2px
accent border and blocks; warning is a rule-topped-and-bottomed band with no fill
and never blocks. Two more forms exist — a surface-filled panel for permanent
explanatory copy, and an ink-outlined success.

### Tenant colour (K-03) inside a mono system

Modernist is one accent red. Three tenant colours would fight it. Resolution: SY
keeps the system accent; JP and AG use hues built in OKLCH at the **same
lightness and chroma**, so no tenant reads as more important. Tenant colour is
confined to the tenant indicator, the tenant-picker card, and the print tenant
band — never a button, status, or chart.

### Other foundation rules

- Two row densities: 44px desk, 56px touch; 44px minimum touch target throughout.
- Mobile tables become **vertical cards**, never horizontally scrolled tables.
  Fixed information order: asset number (mono) → name → Channel 1 → Channel 2 →
  room and value. Columns drop in order: book value → division → category.
- Semantic token layer over the frozen palette: `--color-primary` maps to accent;
  `danger`, `warning`, `success`, `info` are independent tokens so components ask
  for meaning, not brand.
- **Known debt:** `.text-muted` from the design system measures ≈3.6:1 and is
  used on 11–12px labels — below AA. Overridden locally to `--color-neutral-700`
  (≈5.3:1). The proper fix belongs in the design system, once.

---

## 5. Group A+B design — what exists

`Grup A+B - Shell, Login, Dashboard.dc.html`. A clickable prototype with a dark
scaffolding bar (not product): device toggle, role toggle, entry point, state
tests.

Screens: SCR-A01 Login · SCR-A02 Pemilihan Tenant · SCR-A03 Tenant Switcher ·
desktop shell · mobile shell · SCR-B01 Dashboard · SCR-B02 Tugas Saya ·
Pusat Notifikasi (read-only stand-in).

### Design gate findings — fixed

**CRITICAL** — (1) Auditor dashboard rendered PO, vendor-proposal, and
finding-resolution blocks it has no authority over; Auditor now has its own
composition. (2) The mobile "Tugas Saya" slot showed an empty work queue for
Bendahara; UIB 4.2 specifies notifications for passive roles. (3) The bell
pointed at SCR-B02; it belongs to SCR-N03 — two different screens with different
purposes.

**MAJOR** — sidebar items were `<a>` without `href` (keyboard-invisible; now
`<button>` + `aria-current`) · mobile tenant indicator was 32px but is the
switcher trigger (now 44px) · the disabled-account login state was unreachable
for review · off-scale type at 28/19/17px · muted-text contrast.

### Dashboard hierarchy refactor (later turn)

Requested change from equal-weight FR-18 blocks to three visual levels.

- **Inventaris — action-first.** Level 1 "Butuh Tindakan": top 3 of a mixed queue
  as full-width action rows, then "Lihat semua N pekerjaan". Level 2 operational
  monitoring. Level 3 a quiet four-cell statistics strip.
- **Bendahara — financial-first.** Level 1 acquisition and book value side by
  side. Level 2 the two depreciation tracks (book, residual Rp 1 / tax, residual
  Rp 0) — **never summed into one figure** — plus expense. Level 3 reports.
- **Auditor — audit-first.** Suspended session as one action row, period
  progress, rooms not started. Scan-exclusion detail removed; it belongs to the
  audit-session screen.

Ranking of the top 3 was originally a fixed category order; **that was later
withdrawn** (§7) as an invented business rule.

All BR/K/N/S/SCR identifiers were stripped from user-facing copy in the same
pass — they remain in documents, comments, and test names only.

---

## 6. ADRs — `docs/adr/`

### ADR-001 — Single Database Tenant Isolation

**Supersedes MRD AD-04 through AD-08.** One database; tenant-owned tables carry
`tenant_id`; isolation is a query scope, not a connection boundary.

_Why:_ physical separation makes the cross-tenant workflows the requirements
already contain (Pinjam/Hibah Antar Tenant, BR-175/DD-50) genuinely hard, forces
`postgres_fdw` for reports, and requires three databases to migrate in lockstep.

_Cost:_ the structural guard disappears. Isolation now depends on code that must
be right every time, so it must be **tested** rather than assumed. A tenant-bound
query without tenant context must throw, never return all rows.

_Rules whose enforcement moved from structure to code:_ BR-179/180/181 (central
write authority), BR-175/DD-50 (now satisfied by construction), FR-13 ("one PO,
one tenant" was a _forced consequence_ of AD-04 — now a validation rule to
enforce in Group G), BR-60/K-01/K-02.

### ADR-002 — One Role Per User Per Tenant _(revision 2)_

`UNIQUE(user_id, tenant_id)`. Abilities resolve from that one role.

_History worth knowing:_ revision 1 permitted multiple roles with a union of
abilities, and the user's freeze prompt had explicitly frozen it that way.
The user then answered Q-01 with "satu", reversing it. Recorded as a revision
with both positions intact rather than edited quietly.

_Why one:_ MRD Section 8 says "Cabut satu role → akses pengguna ke tenant
tersebut hilang", which is only true under one role per tenant. Under the union
model that sentence was wrong; under this decision it is literally correct.

_Cost to verify before Group M:_ a person who both records assets and audits them
cannot be one account with two roles. They need a role carrying both ability
sets, or two accounts.

`AbilityResolver` is kept as the single computation point precisely so this can
be reversed later without touching call sites.

### ADR-003 — Laravel-Native Tenant-Aware RBAC _(revision 2)_

No permission package. `user_tenant_roles → role → role_permissions →
permissions → AbilityResolver → Gate/Policy · MenuBuilder · Inertia abilities`.

- Session stores `active_tenant_id` **only**; role and abilities resolve per
  request, so revocation takes effect immediately.
- Abilities are **domain capabilities** (`asset.view`, `audit.execute`,
  `po.upload-signed`), never screen IDs. ~30 to start, not hundreds.
- **Two layers.** Ability first; rules depending on tenant or object state go in
  a Gate/Policy. Example needing this: BR-152 — Master Mitra is manageable only
  by Admin of SY, so `master.manage` alone is insufficient.
- Access matrix: **✓** view + mutations rendered · **L** view only, mutating
  actions not rendered · **—** not rendered anywhere, direct URL 403.
- `MenuBuilder` composes navigation server-side; unauthorized items are **never
  sent to the client**. Route `can:` middleware enforces independently.
- Authorization failure is never a disabled control. Business-state blocking is
  the other case: disabled **with a stated reason**.
- `user_tenant_role_events` is append-only (granted / revoked / reactivated /
  role_changed) because re-grants reactivate the current-state row, which would
  otherwise destroy the history SCR-M04 needs.

### ADR-004 — Fixture Provider Boundary

`DashboardDataProvider` and `TaskProvider` interfaces, fixture implementations
now, domain implementations when Group C tables exist. React cannot tell which.

- Selection via `DASHBOARD_DATA_SOURCE` / `TASK_DATA_SOURCE`, **never `APP_ENV`**
  — environment and data source are separate concerns.
- **Fail closed.** Missing value throws; unsupported value throws; `domain` while
  no domain provider exists throws, naming why. No silent fallback.
- **No stub classes.** An empty provider returning zeros fails quietly, which is
  worse than one that does not exist.
- Fixtures live in `database/fixtures/`, indexed per tenant so isolation tests
  are meaningful from day one; a banner marks the data as development while the
  source is `fixture`.
- Guard against fixtures becoming permanent: a test asserts production resolves
  to a domain provider, and fails until the swap happens.

---

## 7. Decisions rejected, and why

| Rejected                                                                | Reason                                                                                                                                                                                |
| ----------------------------------------------------------------------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| **Database per tenant** (MRD AD-04)                                     | Project decision ADR-001.                                                                                                                                                             |
| `stancl/tenancy`                                                        | Brings a whole tenancy model; the need is only a query scope.                                                                                                                         |
| `spatie/laravel-permission`                                             | Second vocabulary over ground the documents already define; team-scope model is a looser fit than `user_tenant_roles`.                                                                |
| Breeze / Jetstream / Fortify                                            | All bring public registration, which FR-21 forbids — accounts are Admin-created.                                                                                                      |
| Redux / Zustand / react-query                                           | No global state; tenant, menu, and abilities arrive from the server each page visit.                                                                                                  |
| Axios                                                                   | Inertia deferred props cover per-block loading; nothing left to call.                                                                                                                 |
| Chart libraries                                                         | Distributions are div + grid; libraries bring their own radius, colours, tooltips.                                                                                                    |
| Bootstrap / MUI / Ant / Chakra                                          | Explicitly forbidden; would fight the zero-radius foundation.                                                                                                                         |
| SPA + separate REST API                                                 | Would require enforcing tenant scope twice. Inertia keeps it in one place.                                                                                                            |
| `DashboardBlockController` + `GET /dashboard/blocks/{key}`              | Inertia deferred props already satisfy independent block loading. Endpoints only if a concrete limitation appears.                                                                    |
| `DomainDashboardProvider` as a stub                                     | Fails quietly. Withheld until real.                                                                                                                                                   |
| `APP_ENV`-based provider selection                                      | Conflates environment with data source.                                                                                                                                               |
| **Fixed task category order** (findings → loans → vendor → PO → drafts) | Was proposed and accepted in one turn, then withdrawn: no source document defines it, so it was an invented business rule. Replaced by priority → due date/age → stable ID tie-break. |
| Yellow/green for warning and success                                    | Would add two colours outside the mono foundation and weaken the shape-based distinction that already works.                                                                          |
| Route placeholders for future modules                                   | A menu entry pointing at an empty page is worse than an absent entry.                                                                                                                 |

---

## 8. Unresolved

| #        | Issue                                                                                                                                                                                                                                                                                                              |
| -------- | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------ |
| **Q-06** | Who updates the MRD, and at what version, so AD-04…AD-08, BR-179/180/181, BR-175/DD-50, and FR-13 stop reading as current architecture. ADR-001 records the deviation but cannot amend the MRD.                                                                                                                    |
| **A**    | Dashboard block visibility per role is _inferred_. UIB Section 7 grants SCR-B01 ✓ to all seven roles; FR-18 lists twelve items with no role attribution. The compositions were derived from the Section 8 authority matrix and the ✓/L/— rule. Not written anywhere as such. **Catatan 16 September 2026 — sudah selesai.** Pemetaan blok per role ditulis dan di-ratifikasi di `docs/design/DASHBOARD_BLOCK_MAPPING.md` (28 Agustus 2026; konflik C7/C8 di `docs/CONTEXT_VALIDATION_CONFLICTS.md` ditutup). Sejak 16 September 2026 isinya naik ke `docs/prd/11-dashboard-laporan.md`, dan berkas pemetaan berkedudukan di bawah PRD dan di atas Blueprint (`docs/INDEX.md`). Dasar: keputusan H-19 (catatan bertanggal untuk butir ini) dan H-18 (kedudukan pemetaan) |
| **B**    | **Romo and Sekretariat dashboard compositions** — deferred, but both roles can log in and reach SCR-B01. Needs at least a minimal composition before release. Their stated needs (high-level summary + printable documents; notifications + search) suggest a different block order, not a subset of Inventaris's. **Catatan 16 September 2026 — sudah selesai.** Komposisi Romo (antrian Perlu Tanda Tangan) dan Sekretariat (notifikasi ringkas) di-ratifikasi 28 Agustus 2026 di `docs/design/DASHBOARD_BLOCK_MAPPING.md`, dan kedua isinya kini tercatat sebagai kebutuhan dashboard di `docs/prd/11-dashboard-laporan.md`. Dasar: keputusan H-19 (catatan bertanggal untuk butir ini) |
| **C**    | Whether a person performing two functions on one tenant exists in practice — see ADR-002's cost. A role-definition question, not a schema one.                                                                                                                                                                     |
| **D**    | Vendor portal visual language: structural separation only (K-07/N-04 already require it), or visually distinct too. Deferred since the first scoping round.                                                                                                                                                        |
| **E**    | Whose queue holds a PO awaiting signed-scan upload — Sarpras signs, Inventaris uploads. Currently Inventaris.                                                                                                                                                                                                      |

**Resolved** (`docs/decisions-resolved.md`): Q-01 one role per tenant ·
Q-02 moot under Q-01 · Q-03 session expiry returns to login and re-derives tenant
selection · Q-04 notification read state per user · Q-05 Laravel Boost yes.

---

## 9. Current phase and the blocker

Architecture v1 is **approved and frozen**. Phase 2 (repository scaffold,
frontend stack, design foundation, infrastructure migrations, auth, tenant
selection/switching, shell, dashboard, Tugas Saya, 403/404, tests, quality
checks) is **authorized but not started**.

**Blocker:** the environment that produced everything above is a design tool — a
filesystem that renders HTML. No shell, PHP, Node, Git, or database. So
`composer create-project`, framework-version verification, `git init`,
`npm install`, the shadcn CLI, `artisan migrate`, Pest, Vitest, typecheck, lint,
Pint, and the production build cannot be run.

Files could be typed out as text, but nothing would be installed, migrated, or
executed, and every test result and quality-check line in the completion report
would be fabricated. That report was refused rather than invented.

**Recommended route:** a Claude Code handoff package — ADRs, schema, ability
vocabulary, provider contracts, component inventory, frozen tokens, prototype as
visual reference, test list — executed in a real environment. Offered; not yet
requested.

---

## 10. Files

| Path                                         | What                                                                    |
| -------------------------------------------- | ----------------------------------------------------------------------- |
| `Fondasi Desain - Inventaris Aset.dc.html`   | Design foundation, 9 sections, incl. Tailwind config and shadcn mapping |
| `Grup A+B - Shell, Login, Dashboard.dc.html` | Approved interactive prototype                                          |
| `Arsitektur v1 - Grup A+B.dc.html`           | Frozen architecture, 15 sections + MRD-deviation section                |
| `Fase 1 - Rencana Arsitektur v2.dc.html`     | Superseded (multi-database). Kept for provenance                        |
| `Fase 1 - Rencana Arsitektur.dc.html`        | Superseded, first draft                                                 |
| `*-print.dc.html`                            | Print copies for PDF export                                             |
| `docs/adr/ADR-00{1,2,3,4}-*.md`              | The four ADRs                                                           |
| `docs/decisions-resolved.md`                 | Q-01…Q-05 answers with reasoning                                        |
| `extracted/*.txt`                            | Plain text of both source Word documents                                |
| `_ds/modernist-…/`                           | Bound design system                                                     |

---

## 11. Notes for whoever continues

- **Do not reopen** ADR-001 (single database) or ADR-002 rev 2 (one role per
  tenant). Both were decided explicitly, and ADR-002 was already reversed once —
  a third position would cost more than it buys. If a requirement conflicts,
  report the conflict; do not change the architecture quietly.
- **Do not merge** `StatusBadge`, `ConditionChip`, `DraftBanner`. They look
  similar and are three different concepts. K-06 is the rule; separate
  implementations are the enforcement.
- **The visual foundation is frozen.** Archivo, zero radius, Ground/Surface/Ink/
  Accent, tenant colours for tenant identity only, ST-P1…P7, the accessibility
  rules. Mechanism may change (Tailwind v3 config → v4 `@theme`); appearance may
  not.
- **When a source document doesn't answer something, say so.** Two invented
  rules were caught and withdrawn in this project's history (the fixed task
  category order, and dashboard block visibility per role — the latter is still
  an open inference). Flag rather than fill.
- **Isolation is now testable, not structural.** Under ADR-001 the tenant scope
  is the only thing standing between tenants. Write those tests first.
- **Portal Vendor work screens (6.8c, 12 Nov 2026).** SCR-H02/H03/H04/H06 follow
  the foundation unchanged (Archivo, zero radius, four colour ramps, neutral
  panels for status, no success colour) with one mechanism constraint: the
  portal CSP allows no inline styles and no `blob:`/`data:` images, so the
  screens use native `<dialog>`, no Radix portals, no toasts and no photo
  preview before upload. Blueprint wording ("keranjang", "field data
  pemeliharaan", H06 list) was amended, not the foundation.
