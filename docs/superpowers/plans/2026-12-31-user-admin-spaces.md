# Employee and Admin Spaces Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Put the app behind a login, with an employee space (product CRUD) and an admin space (product CRUD + employee account CRUD).

**Architecture:** Symfony Security with a Doctrine `User` entity and form_login. One set of product pages under `/espace/produits` for both roles (`ROLE_ADMIN` inherits `ROLE_USER`); `/admin` dashboard + `/admin/employes` CRUD guarded by `ROLE_ADMIN`. A login success handler sends each role to its space.

**Tech Stack:** Symfony 6.0.20, PHP 8.0.30 (XAMPP), Doctrine ORM 2.20, MySQL (dev), SQLite (test), PHPUnit 9.6 + BrowserKit, Twig + Bootstrap 5 (CDN).

**Spec:** `docs/superpowers/specs/2026-12-31-user-admin-spaces-design.md`

## Global Constraints
- Run every PHP command with XAMPP PHP 8.0.30 (`php` on PATH). Never Herd 8.4.
- Don't edit `vendor/`. No new Composer dependencies.
- Routes use docblock `@Route` annotations, like existing controllers.
- UI copy in French; Bootstrap 5 classes like existing templates.
- Roles: `ROLE_USER` (employé), `ROLE_ADMIN` (inherits `ROLE_USER`).
- Password hasher: `auto`. Email unique (DB index + `UniqueEntity`).
- Deletes are POST with CSRF token, like `product_delete`.
- Keep product route **names** unchanged (`product_index`, `product_new`, `product_edit`, `product_show`, `product_delete`); only paths change.
- Tests use SQLite `var/test.db`; tests must never touch the MySQL database.
- The only MySQL change is one new migration creating the `user` table; product data untouched.
- Don't commit: the user hasn't asked for commits. Leave changes in the working tree.

## Review Focus
1. Admin editing an employee without typing a new password must keep the old password (not blank it). → test in Task 4.
2. Admin trying to delete themself or drop their own ROLE_ADMIN must be refused with a flash, account unchanged. → tests in Task 4.
3. Creating an employee with an email already in use shows a form error, not a 500. → test in Task 4.
4. Anonymous visitor to any product URL is redirected to `/connexion`, not shown a 403 page. → test in Task 3.
5. Wrong password on login shows "Identifiants invalides." and stays on `/connexion`. → test in Task 2.

---

### Task 1: User entity, migration, test database, admin console command

**Files:**
- Create: `src/Entity/User.php`, `src/Repository/UserRepository.php`, `migrations/Version<timestamp>.php` (generated), `src/Command/CreateAdminCommand.php`, `tests/DatabaseTestCase.php`, `tests/Command/CreateAdminCommandTest.php`
- Modify: `.env.test` (add `DATABASE_URL="sqlite:///%kernel.project_dir%/var/test.db"`)

**Interfaces:**
- Produces: `App\Entity\User implements UserInterface, PasswordAuthenticatedUserInterface` with `getId(): ?int`, `getEmail()/setEmail(string)`, `getFullName()/setFullName(string)`, `getRoles(): array` (always includes `ROLE_USER`), `setRoles(array)`, `isAdmin(): bool`, `getPassword()/setPassword(string)`, `getCreatedAt(): \DateTimeImmutable`, `getUserIdentifier(): string` (email). Table `user`, columns `email` VARCHAR(180) unique, `roles` JSON, `password`, `full_name` VARCHAR(255), `created_at`. `#[UniqueEntity('email', message: 'Cet email est déjà utilisé.')]`.
- Produces: `App\Tests\DatabaseTestCase extends WebTestCase` — `setUp()` boots a client into `$this->client`, drops/creates the schema with `SchemaTool`; helper `createUser(string $email, string $password, array $roles = [], string $fullName = 'Test'): User` (hashes via `security.user_password_hasher` / `UserPasswordHasherInterface`), helper `login(User $u): void` = `$this->client->loginUser($u)`.
- Produces: command `app:create-admin <email> <password> <fullName>` creating a user with `['ROLE_ADMIN']`; fails (exit 1, message "Un utilisateur avec cet email existe déjà.") if email exists.

- [ ] **Step 1:** Write `tests/Command/CreateAdminCommandTest.php`: `testCreatesAdmin` runs the command via `CommandTester` with `admin@test.fr secret123 "Admin Test"`, asserts exit 0, user exists, `isAdmin()` true, password verifies with the hasher. `testRefusesDuplicateEmail` runs twice, second exit code 1 and display contains "existe déjà".
- [ ] **Step 2:** Run `php bin/phpunit tests/Command` → FAIL (class/command missing).
- [ ] **Step 3:** Implement entity, repository (standard maker shape, plus `upgradePassword`), `.env.test` URL, `DatabaseTestCase`, command.
- [ ] **Step 4:** Run `php bin/phpunit tests/Command` → PASS.
- [ ] **Step 5:** Generate the MySQL migration: `php bin/console make:migration`; read it — it must only `CREATE TABLE user ...` (and its DROP in `down`). Run `php bin/console doctrine:migrations:migrate -n`; then `php bin/console doctrine:schema:validate` → mapping OK and DB in sync.

### Task 2: Login, logout, role-based landing

**Files:**
- Create: `src/Controller/SecurityController.php`, `templates/security/login.html.twig`, `src/Security/LoginSuccessHandler.php`, `tests/Controller/SecurityControllerTest.php`
- Modify: `config/packages/security.yaml`, `src/Controller/HomeController.php`, `templates/base.html.twig`, `templates/home/index.html.twig` (delete if unused)

**Interfaces:**
- Consumes: `User`, `DatabaseTestCase` (Task 1).
- Produces: routes `app_login` (`/connexion`, GET/POST), `app_logout` (`/deconnexion`); `home` (`/`) redirects admin → `admin_dashboard`, others → `product_index`. Route `admin_dashboard` is created in Task 4; until then the handler may target the path `/admin`.
- security.yaml: provider `app_user_provider` (entity `App\Entity\User`, property `email`); `main` firewall `form_login` (`login_path: app_login`, `check_path: app_login`, `enable_csrf: true`, `success_handler: App\Security\LoginSuccessHandler`), `logout: { path: app_logout, target: app_login }`; `role_hierarchy: { ROLE_ADMIN: ROLE_USER }`; access_control in order: `^/connexion` PUBLIC_ACCESS, `^/admin` ROLE_ADMIN, `^/` ROLE_USER.
- base.html.twig: when `app.user` — links Produits, Nouveau produit, plus Tableau de bord & Employés if `is_granted('ROLE_ADMIN')`; user's full name and Déconnexion. Keep the `app.flashes` loop.

- [ ] **Step 1:** Write tests: `testLoginPageIsPublic` (GET `/connexion` → 200, has `input[name=_username]`); `testEmployeeLandsOnProducts` (submit form for a ROLE_USER → redirect followed ends on `/espace/produits`); `testAdminLandsOnAdmin` (→ `/admin`); `testWrongPasswordShowsError` (→ stays on `/connexion`, text "Identifiants invalides."); `testLogout` (logged-in GET `/deconnexion` then `/` → redirects to `/connexion`).
- [ ] **Step 2:** Run `php bin/phpunit tests/Controller/SecurityControllerTest.php` → FAIL.
- [ ] **Step 3:** Implement. Map the bad-credentials error to "Identifiants invalides." in the template (`error.messageKey == 'Invalid credentials.'`) or a `translations/security.fr` override.
- [ ] **Step 4:** Run the test file → PASS (the admin-landing test may assert redirect to `/admin` without following until Task 4).

### Task 3: Move product pages into the employee space

**Files:**
- Modify: `src/Controller/ProductController.php` (paths only), `tests/Controller/ProductAccessTest.php` (create)

**Interfaces:**
- Produces paths: `product_index` `/espace/produits`, `product_new` `/espace/produits/nouveau`, `product_show` `/espace/produits/{id}`, `product_edit` `/espace/produits/{id}/modifier`, `product_delete` `/espace/produits/{id}/supprimer` (methods POST). All `{id}` routes get `requirements={"id"="\d+"}` so `/nouveau` doesn't match `product_show`. Plus route `employee_space` `/espace` redirecting to `product_index` (in `ProductController` or `HomeController`).

- [ ] **Step 1:** Write tests: `testAnonymousIsRedirectedToLogin` for `/espace/produits` and `/espace/produits/nouveau` → 302 to `/connexion`; `testEmployeeCanCreateEditDeleteProduct` (log in employee, submit new form, see it in list, edit name, delete with the CSRF form → gone); `testAdminCanListProducts` → 200.
- [ ] **Step 2:** Run → FAIL.
- [ ] **Step 3:** Change the paths; no template changes needed (they use route names).
- [ ] **Step 4:** Run the whole suite `php bin/phpunit` → PASS.

### Task 4: Admin dashboard and employee CRUD

**Files:**
- Create: `src/Controller/Admin/DashboardController.php`, `src/Controller/Admin/EmployeeController.php`, `src/Form/EmployeeType.php`, `templates/admin/dashboard.html.twig`, `templates/admin/employee/{index,new,edit}.html.twig`, `tests/Controller/Admin/EmployeeControllerTest.php`

**Interfaces:**
- Consumes: `User`, `UserRepository`, `DatabaseTestCase`.
- Produces routes: `admin_dashboard` `/admin` (counts of products, employees; links); `admin_employee_index` `/admin/employes`; `admin_employee_new` `/admin/employes/nouveau`; `admin_employee_edit` `/admin/employes/{id}/modifier`; `admin_employee_delete` `/admin/employes/{id}/supprimer` (POST, CSRF id `delete_employee{id}`).
- `EmployeeType` fields: `fullName` (Nom complet, NotBlank), `email` (EmailType, NotBlank, Email), `isAdmin` (CheckboxType "Administrateur", unmapped or via `isAdmin`/`setAdmin(bool)` on User), `plainPassword` (RepeatedType PasswordType, unmapped). Option `require_password` (bool): true on new (NotBlank + Length min 8), false on edit (blank = keep current).
- Index table columns: Nom, Email, Rôle (Administrateur/Employé), Créé le (d/m/Y), actions Modifier / Supprimer.

- [ ] **Step 1:** Write tests: `testEmployeeGetsForbidden` (ROLE_USER → `/admin` and `/admin/employes` 403); `testAdminCreatesEmployee` (then that employee can log in); `testDuplicateEmailShowsError` (form re-rendered 422/200 with "Cet email est déjà utilisé."); `testEditWithoutPasswordKeepsPassword` (password hash unchanged after edit with blank password); `testEditWithPasswordChangesIt`; `testAdminDeletesEmployee`; `testAdminCannotDeleteSelf` (flash "Vous ne pouvez pas supprimer votre propre compte.", user still exists); `testAdminCannotRemoveOwnAdminRole` (flash "Vous ne pouvez pas retirer votre propre rôle administrateur.", still admin).
- [ ] **Step 2:** Run → FAIL.
- [ ] **Step 3:** Implement controllers, form, templates; add Tableau de bord / Employés links in base nav (Task 2 left slots).
- [ ] **Step 4:** Run full suite `php bin/phpunit` → all PASS.

### Task 5: End-to-end check in the running app

- [ ] **Step 1:** `php bin/console cache:clear`; `php bin/console about` exits 0.
- [ ] **Step 2:** Create the real first admin: `php bin/console app:create-admin <email> <password> "<name>"` — ask the user for the email/password to use, or create a clearly temporary one and tell them.
- [ ] **Step 3:** With the server on PHP 8.0.30 (port 8002): `/` anonymous → `/connexion`; admin login → `/admin`; create an employee; log in as them → `/espace/produits`; `/admin` → 403; no "Deprecated" text in any page.
