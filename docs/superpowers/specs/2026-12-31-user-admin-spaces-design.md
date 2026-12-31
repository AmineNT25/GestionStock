# Employee and admin spaces — design

Date: 2026-12-31 · Status: approved

## Intent
GestionStock (Symfony 6.0, PHP 8.0.30, MySQL) currently has no accounts: every
product page is public. A shop/warehouse team needs logins: employees keep the
stock up to date, the admin also controls who can use the app.

## Goals
- Login page `/connexion` (email + password), logout from the top bar.
- Every page except the login page requires a signed-in user.
- Employee space `/espace`: existing product CRUD (list, add, details, edit, delete).
- Admin space `/admin`: everything employees can do, plus CRUD on employee
  accounts at `/admin/employes` (name, email, role, creation date; set/reset password).
- After login, admins land on `/admin`, employees on `/espace`; `/` sends a
  signed-in user to their space.
- First admin created with a one-off console command.
- Automated functional tests for the access rules.

## Non-goals
- Public self-registration, password-reset by email, profile pages.
- Finer-grained stock permissions (employees keep full product CRUD).
- Symfony upgrade.

## Rules
- Roles: `ROLE_USER` (employee), `ROLE_ADMIN` (inherits `ROLE_USER`).
- An employee opening any `/admin` URL gets 403.
- An admin cannot delete their own account nor remove their own admin role.
- Passwords hashed (`auto` hasher). Email unique (DB + validator).
- Deletes are POST + CSRF, like the existing product delete.
- UI in French, Bootstrap 5, matching existing templates.

## Approaches
1. **One set of product pages behind login, role-based nav (chosen).** Product
   routes live under `/espace/produits` for both roles; `/admin` is a dashboard
   plus the Employés section; the top bar adds links per role. No duplicated
   product code.
2. Duplicate product controllers/templates under `/admin/produits`. Rejected:
   two copies of the same CRUD to keep in sync, no behavioural gain.
3. EasyAdmin bundle for the admin side. Rejected: a new dependency (and version
   juggling on Symfony 6.0) for one small CRUD screen.

## Data
New `user` table via a Doctrine migration: `id`, `email` (unique, 180),
`roles` (JSON), `password`, `full_name` (255), `created_at` (datetime_immutable).
Existing `product` data is untouched.

## Left to the builder
Exact controller/form class names, dashboard content (counts + links), the test
database setup (SQLite for the test env so tests don't touch MySQL).
