# How it works

These are the decisions behind the project and the reasoning for each, in the order you'd explain them in an interview.

## 1. One request, start to finish

Here's what happens when a Support user credits ₱250 to a player:

1. **Vue.** `PlayerDetailView.vue` calls `api("/players/42/adjust", { method: "POST", body: { amount: 250, reason } })`.
2. **Fetch wrapper.** `src/api.ts` adds `Authorization: Bearer <token>` and sends JSON.
3. **Routing.** On Vercel, the rewrite in `vercel.json` sends every `/api/*` request to `api/index.php`. Locally, `php -S` uses `api/router.php`, which does the same thing.
4. **Router.** The route was registered with a permission:
   `$router->add('POST', '/players/{id}/adjust', [Players::class, 'adjust'], 'wallet.adjust');`
   Before the handler runs, `Router::dispatch` checks the token (`Auth::requireStaff`) and the permission (`Auth::requirePermission`).
5. **Handler.** `Players::adjust` validates the input: the amount is a number and not zero, it's within the role's limit, and the balance won't go negative. If anything fails, it returns `422` with one message per field. If everything passes, it updates the balance, adds the ledger row and writes the audit entry inside one database transaction.
6. **Response.** The handler returns the updated player. The modal closes, a toast appears and the page reloads the player.

## 2. Sign-in without server sessions

Vercel runs PHP as a serverless function, so two requests can land on two different instances, and a PHP `$_SESSION` would be lost between them. Instead, the server signs a small token:

```
base64url({"sub": 2, "exp": 1767000000}) + "." + base64url(HMAC-SHA256(payload, APP_SECRET))
```

This is the same idea as a JWT. On each request the server recalculates the signature and compares it with `hash_equals`, which takes the same time whether or not the strings match, so an attacker can't guess the signature from timing. The server also re-reads the staff row on every request, so deactivating someone or changing their role takes effect on their very next click, not when their token expires.

Passwords are stored with `password_hash` (bcrypt) and checked with `password_verify`. A wrong email and a wrong password get the same error message, so the login form doesn't reveal which emails exist.

## 3. Role-based access, checked in two places

`Auth::ROLES` maps each role to a list of permissions. That list is used twice:

- **Server (the real check).** Every route names the permission it needs. A Viewer who calls `POST /players/1/adjust` directly with curl still gets `403`.
- **Browser (for usability).** `/auth/me` returns the staff member's permissions, and `auth.can("wallet.adjust")` decides whether to show the button. The router's `beforeEach` sends someone back to the dashboard, with a message, if they open a page their role can't use.

Hiding a button in the UI is not security, so the server always checks again.

Some rules depend on data rather than just the role, and those live in the handler:
- the adjustment limit per role;
- an admin can't change their own role or deactivate themselves;
- a promo code that has been used can't be deleted.

## 4. SQL safety

All values are bound with PDO prepared statements, never pasted into SQL strings.

Column names for sorting can't be bound, so `?sort=` is checked against a whitelist (`Players::SORTS`) before it goes into `ORDER BY`. Filter values like `status` are checked with `Request::oneOf()`, so unknown values are ignored rather than queried.

## 5. Money changes are all-or-nothing

A balance adjustment touches three tables: `players`, `transactions` and `audit_log`. They're wrapped in `beginTransaction()` / `commit()`, with `rollBack()` if anything throws. That way you can never end up with a balance change that has no ledger entry or audit record.

Withdrawal review uses a conditional update to stop double processing:

```sql
UPDATE transactions SET status = ? WHERE id = ? AND status = 'pending'
```

If two staff members click Approve at the same moment, only the first update changes a row. The second sees `rowCount() === 0` and gets `409 Someone else already reviewed this withdrawal`.

## 6. Lists: server-side paging, filters in the URL

`useList()` (in `src/composables/useList.ts`) is shared by the Players, Transactions and Audit pages:

- **Filters live in the URL** (`/players?kyc=pending&sort=balance`), so a filtered view can be bookmarked, shared, or restored with the Back button.
- **Search waits until typing pauses** (300 ms debounce). Other filters apply immediately.
- **Changing a filter goes back to page 1.**
- **Slow responses can't overwrite newer ones.** Each request gets an id, and an answer that arrives after a newer request has started is ignored. This prevents the classic bug where you type "gar", then "garcia", and the slower "gar" results arrive last.

On the server, `paginate()` runs a `COUNT(*)` with the same `WHERE` clause and returns `{ data, meta: { page, per_page, total, pages } }`.

## 7. Optimistic updates

On the Games page, flipping a switch changes the screen immediately, before the server replies, so it feels instant. If the API returns an error, the switch flips back and an error toast appears. That's safe here because the action is small and easy to reverse.

Balance adjustments, by contrast, wait for the server: the money must never look moved when it wasn't.

## 8. Dashboard numbers come from SQL

KPIs are subqueries over `transactions`. The 30-day chart uses a recursive CTE to generate one row per day, so days with no activity show as zero instead of disappearing from the chart:

```sql
WITH RECURSIVE days(d) AS (
  SELECT date('now', '-29 days') UNION ALL SELECT date(d, '+1 day') FROM days WHERE d < date('now')
)
SELECT days.d, SUM(...) FROM days LEFT JOIN transactions t ON date(t.created_at) = days.d GROUP BY days.d
```

The chart itself (`TrendChart.vue`) is plain SVG. Each value maps to an x/y point, the points join into a path, and a pointer handler finds the nearest day to show in the tooltip.

## 9. Demo data and hosting

`Seed.php` builds 240 players with transactions, the 24 games from the lobby demo, 5 promo codes and some audit history. `mt_srand(2026)` makes the data the same on every rebuild.

On Vercel the database lives in `/tmp` and `Db::get()` rebuilds it when it's missing or more than 6 hours old. Each serverless instance has its own copy, which is fine for a demo but not for a real product. A production version would use MySQL or PostgreSQL. Only the DSN in `Db.php` would change, because all queries go through PDO.

## What I'd add next

- Two-factor sign-in and an IP allowlist for staff accounts.
- Approval rules: for example, adjustments over a limit would need a second admin to approve them.
- CSV export of filtered lists.
- PHPUnit tests for the handlers and Vitest tests for `useList`.
