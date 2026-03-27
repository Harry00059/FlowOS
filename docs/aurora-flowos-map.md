# Aurora (ThemeWagon) ↔ FlowOS mapping

Reference: [Aurora on ThemeWagon](https://themewagon.com/themes/aurora/). Aurora is a **React + MUI** admin template; FlowOS is **Laravel + Blade**. Use this doc for **layout, hierarchy, and component patterns**—not as a feature checklist to ship one-to-one.

## FlowOS surface area (summary)

| Area | Notes |
|------|--------|
| Admin | Dashboard, jobs, customers, invoices redirect, today’s approval, checklists, employees, password resets, reports, expenses, settings |
| Employee | Dashboard, my jobs (create/edit/list/show, CP view, Flowchat, AI assists), invoices, my expenses, customers |
| Accountant | Dashboard, customers, invoices |
| Shared | Invoice list/create/CP/quick bill/export, CRM `crm/customers/{customer}`, CCTV quotations (`cctv` middleware), account password change |

---

## Landing and dashboards

| Aurora page | FlowOS tie-in | Verdict |
|-------------|----------------|---------|
| [pages/landing/maintenance](https://aurora.themewagon.com/pages/landing/maintenance) | Static maintenance/downtime page | **Optional** — not core app UI |
| [dashboard/ecommerce](https://aurora.themewagon.com/dashboard/ecommerce) | Admin dashboard: KPI cards, charts | **Use** — same *role* as admin home; ignore “ecommerce” copy |
| [dashboard/project](https://aurora.themewagon.com/dashboard/project) | Jobs: active work, timelines, ownership | **Use** |
| [dashboard/crm](https://aurora.themewagon.com/dashboard/crm) | Customers + CRM summary | **Use** — align labels to FlowOS language |
| [dashboard/analytics](https://aurora.themewagon.com/dashboard/analytics) | Reports and metrics-heavy views | **Use** |
| [dashboard/hrm](https://aurora.themewagon.com/dashboard/hrm) | Employees (admin/HR) | **Use** |
| [dashboard/time-tracker](https://aurora.themewagon.com/dashboard/time-tracker) | No dedicated time-tracking module | **Skip** unless you add it |
| [dashboard/hiring](https://aurora.themewagon.com/dashboard/hiring) | No recruiting module | **Skip** |

---

## E-commerce admin (Aurora naming; FlowOS is not a shop)

| Aurora page | FlowOS tie-in | Verdict |
|-------------|----------------|---------|
| [apps/ecommerce/admin/product-list](https://aurora.themewagon.com/apps/ecommerce/admin/product-list) | Not a product catalog; closest is CCTV quotation lines or generic searchable tables | **Optional** — table UX only |
| [apps/ecommerce/admin/create-order](https://aurora.themewagon.com/apps/ecommerce/admin/create-order) | Quick bill / multi-step invoice or CP invoice flows | **Use** — flow and review, not “orders” |
| [apps/ecommerce/admin/invoice](https://aurora.themewagon.com/apps/ecommerce/admin/invoice) | Invoice show (`invoices.show`) | **Use** |
| [apps/ecommerce/admin/invoice-list](https://aurora.themewagon.com/apps/ecommerce/admin/invoice-list) | Invoice list (`invoices.index`) | **Use** |

---

## CRM app

| Aurora page | FlowOS tie-in | Verdict |
|-------------|----------------|---------|
| [apps/crm/deals](https://aurora.themewagon.com/apps/crm/deals) | Optional pipeline/board for job or deal stages | **Optional** |
| [apps/crm/lead-details](https://aurora.themewagon.com/apps/crm/lead-details) | CRM customer screen (`CustomerCrmController` / `crm/customers/show`) | **Use** |

---

## Invoice, events, productivity

| Aurora page | FlowOS tie-in | Verdict |
|-------------|----------------|---------|
| [apps/invoice/invoice-preview](https://aurora.themewagon.com/apps/invoice/invoice-preview) | PDF / print / public share preview for invoices | **Use** |
| [apps/events/create-event](https://aurora.themewagon.com/apps/events/create-event) | No events product area | **Skip** |
| [apps/events/event-detail](https://aurora.themewagon.com/apps/events/event-detail) | Same | **Skip** |
| [apps/kanban](https://aurora.themewagon.com/apps/kanban) | Jobs by status (backlog board) | **Optional** |
| [apps/chat](https://aurora.themewagon.com/apps/chat) | Flowchat is job-scoped, not global team chat | **Low** — shell/layout only |

---

## Account and notifications

| Aurora page | FlowOS tie-in | Verdict |
|-------------|----------------|---------|
| [pages/account](https://aurora.themewagon.com/pages/account) | Account settings; change password exists | **Use** — extend if you add profile fields |
| [pages/notifications](https://aurora.themewagon.com/pages/notifications) | No global notification center in nav today | **Optional** — future inbox |

---

## Suggested steal list (high impact, small set)

1. Admin home + reports — `dashboard/analytics`, `dashboard/project` for card layout and chart rhythm.
2. Invoices — ecommerce `invoice-list`, `invoice`, and `apps/invoice/invoice-preview`.
3. Customers / CRM — `apps/crm/lead-details`, light inspiration from `dashboard/crm`.
4. Jobs — `dashboard/project`, optionally `apps/kanban`.
5. Staff — `dashboard/hrm`.

---

## Why not ship every Aurora screen?

- Many demos (hiring, shop catalog, events, global chat) do not match FlowOS domains; wiring them would add navigation and maintenance without real data.
- The commercial template includes **100+ pages**; this doc tracks **URLs relevant to FlowOS** and marks the rest as low value until product scope changes.

---

## Implementation note

Match **FlowOS** routes and roles (`AdminSidebarNav`, `EmployeeSidebarNav`, `AccountantSidebarNav`, `routes/web.php`). Rebuild patterns in Blade and existing CSS—do not embed Aurora’s React bundle.

## Unified UI system (all app pages)

- **Design tokens** live in `resources/css/flowos-themes.css` (`--radius-*`, `--shadow-*`, surfaces, accents).
- **Global app content rules** (typography rhythm, focus rings, optional `.flowos-surface` / `.flowos-table-wrap`) are in `resources/css/flowos-ui-system.css`, imported from `resources/css/app.css`.
- **Authenticated shell:** `resources/views/layouts/admin.blade.php` wraps main content in `<div class="admin-page flowos-page">` so every admin/employee/accountant page using this layout inherits the same baseline.
- **Public share:** `resources/views/layouts/public.blade.php` uses `theme-init.js`, `theme.css`, and `body.flowos-public` so the invoice share chrome respects light/dark like the rest of the app.
- **Tailwind:** `app.css` `@theme` uses **Plus Jakarta Sans** to match the admin shell font.
