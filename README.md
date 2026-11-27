# AstraSpin Back Office

An admin dashboard for the [AstraSpin casino lobby demo](https://astraspin-demo.vercel.app): the screens staff use to manage players, review withdrawals, switch games on and off and run promo codes. Every change is recorded in an audit log, and each role only gets what it's allowed to do.

**Live demo:** https://astraspin-admin.vercel.app. Sign in with one of the demo roles on the login page (password `demo1234`).

> Portfolio project by Alfie Deligero. The brand, games, players and money are all made up. The demo database resets every few hours.

## Stack

| Part | Tools |
| --- | --- |
| Front end | Vue 3 (Composition API, `<script setup>`), TypeScript, Pinia, Vue Router, Tailwind CSS 4, Vite |
| API | PHP 8 with no framework, PDO + SQLite, JSON REST endpoints |
| Hosting | Vercel: the static Vue build, plus the API as a PHP serverless function |

No UI kit, chart library or icon pack is used. The chart, modal, table paging and icons are written in the project.

## Features

- **Role-based access.** There are three roles: Admin, Support and Viewer. Every API route declares the permission it needs and the server checks it on every request. The Vue app reads the same permission list to hide menu items and buttons a role can't use.
- **Dashboard.** Shows deposits, withdrawals, gross gaming revenue and player counts, plus a 30-day chart, a deposit-method split, top games and recent staff activity. Everything is calculated in SQL.
- **Players.** Search, filters, sorting and paging are all done on the server, and the filters are kept in the URL so a view can be bookmarked or shared. Each player page shows the wallet, totals and recent transactions, plus a history of changes made by staff.
- **Account actions.** Staff can change a player's status or KYC status, with a required reason. Balances can be adjusted (credit or debit) up to a per-role limit: ₱5,000 for Support and ₱100,000 for Admin. The balance change, its ledger entry and the audit record are written in one database transaction.
- **Withdrawal review.** Staff approve or reject pending withdrawals. A rejection returns the money to the player. A second reviewer can't act on the same withdrawal twice.
- **Games.** Each game can be switched on or off or featured in the lobby. Changes show on screen immediately and are undone if the server refuses them.
- **Promo codes.** Codes can be created, edited, paused or deleted, with validation on every field. A code that has already been used can be paused but not deleted.
- **Staff and roles.** Admins can change a staff member's role or deactivate them, but not their own account. A matrix shows which permissions each role has.
- **Audit log.** Every change is recorded with who made it, what changed and when.
- **Responsive and accessible.** The sidebar becomes a slide-in menu on phones. Dialogs close with Escape and keep keyboard focus inside them. Toggles are real switches, and sortable columns report their sort order to screen readers.

## Run it locally

You need Node 20+ and PHP 8.1+ with `pdo_sqlite`.

```bash
npm install
npm run api   # PHP API on http://127.0.0.1:8000 (creates dev.sqlite with demo data)
npm run dev   # Vue app on http://localhost:5173, forwards /api to the PHP server
```

## Project layout

```
api/
  index.php            Entry point: registers every route with its permission
  lib/Http.php         Request, router, JSON responses, paging helper
  lib/Auth.php         Signed tokens, roles and permissions, audit logging
  lib/Db.php           PDO connection; rebuilds the demo database when it's missing or old
  lib/Seed.php         Made-up demo data (same every time)
  lib/schema.sql       Tables
  lib/handlers/        Players, Transactions, Catalog (games + promos), Reports (dashboard, staff, audit)
src/
  api.ts               fetch wrapper: token, JSON, errors with per-field messages
  stores/auth.ts       Signed-in staff member and can(permission)
  composables/useList.ts  Server-side lists with filters kept in the URL
  router.ts            Routes declare the permission they need
  views/               One file per page
  components/          Layout, chart, modal, badges, paging, icons
```

See [HOW-IT-WORKS.md](HOW-IT-WORKS.md) for a walkthrough of the main design decisions.
