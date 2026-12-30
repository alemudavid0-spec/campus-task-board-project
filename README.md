# Micro-Internship & Campus Task Board

**Wachemo University — Hossana, Ethiopia**  
**Course:** SEng3132 — Internet Programming  
**Programme:** BSc in Software Engineering, Department of Software Engineering  
**Project type:** Group project

A complete, offline-ready full-stack web application that connects Wachemo University students with campus departments, student clubs, and local Hossana businesses through short, paid micro-tasks. Students discover tasks, pitch with a short note, submit a proof-of-work link or upload a deliverable file with an optional delivery note when accepted, and build a public verified portfolio. Providers post tasks, compare applicants, review submitted links or files, approve deliverables with a 1–5 star review, and an Admin moderates accounts, tasks, and disputes.

Built with **HTML5, CSS3, Vanilla JavaScript, PHP 8.1+ (PDO), and MySQL/MariaDB only** — no frameworks, no libraries, no CDNs, no build step, and no external fonts. Everything runs from the local WAMP/XAMPP server.

---

## Highlights of this version

- **Bento Workspace UI** — a modern dashboard shell with a left icon rail, collapsible sidebar, top search pill, quick actions, and profile pill. Stat cards mix white and obsidian-charcoal surfaces; charts and circular progress rings are pure CSS.
- **Persistent sidebar toggle** — a permanent toggle lives in the top header bar and on the left icon rail, so it stays visible and clickable whether the sidebar is open or collapsed. The `sidebar-collapsed` preference is saved in `localStorage` (`ctb-sidebar`); on narrow screens the header toggle opens the off-canvas drawer instead.
- **Role-specific swipeable photo carousels** — every dashboard opens with a sleek 18px-rounded 3-slide carousel (300px tall on desktop, 220px on mobile) built from local photos in `assets/img/` with exact role-tailored captions for students, providers, and admins. Photos use `object-fit: cover; object-position: center 20%` so faces and heads stay framed away from the top edge. Each slide has an inline SVG gradient fallback, a subtle dark bottom overlay, Prev/Next arrows, clickable dot indicators, touch swipe, mouse drag, and a gentle auto-slide that pauses on hover, touch, drag, focus, or hidden tabs (and never runs for `prefers-reduced-motion` users). Captions are escaped text and all images are local — zero external requests.
- **Role-specific welcome hero cards** — beneath the carousel, each dashboard shows a dark gradient welcome banner tailored to the signed-in role (student, provider, or admin). The greeting, full-width quick-stats row, and quick actions fill the card cleanly; there is no decorative cartoon SVG column because the real photo carousel above already represents each role. Zero external links, fonts, or CDNs.
- **Multi-format submissions** — accepted students can paste an external URL (`http://` or `https://`) **or** upload a deliverable file (`.pdf`, `.png`, `.jpg`, `.jpeg`, `.webp`, `.zip`, `.docx`, up to 5 MB) and add an optional delivery note. Uploaded files are validated on the server (extension + MIME + archive check) and stored under randomized safe names in `uploads/submissions/`; providers and the public portfolio can open the link, preview images/PDFs, or download the file.
- **Light / dark theme** — toggled from the top bar, stored in `localStorage`, and applied before first paint. Built entirely with CSS custom properties.
- **Ethiopian Birr everywhere** — rewards are stored as `DECIMAL(12,2)` and rendered as `ETB 1,500` (or `ETB 750.50` when cents exist).
- **Rich campus profiles** — students have University ID (`WCU/140234/15`), department, dormitory block & room, and skills. Providers have organisation name, provider type, city (default `Hossana`), kebele/specific location, and `+251…` phone.
- **Admin moderation panel** — dedicated dashboard with platform stats (students, providers, open tasks, completed tasks, **Total ETB transacted**), provider approval, account suspension, student/provider editing, task editing/closing/reopening/archiving/restoring, and a dispute resolution desk.
- **Privacy by design** — a student's University ID and block/room stay private to the student, the Admin, and only the specific provider whose pitch they accepted. Public portfolios never expose them.
- **History is never destroyed** — tasks and work are archived, not deleted, so approved portfolios stay intact forever.
- **In-app notifications** — bell menu and sidebar pill counters for pitches, acceptances, submissions, approvals, moderation decisions, and dispute outcomes.
- **One-command demo seeder** — `seed_demo.php` resets the database to a rich, realistic demo state from CLI or browser.

---

## Tech stack

| Layer | Technology |
| --- | --- |
| Markup | HTML5, semantic landmarks, inline SVG icons, local photos in `assets/img/` |
| Styling | One hand-written CSS file (`assets/style.css`) with CSS variables, grid/flexbox, container-free workspace shell |
| Behaviour | Two vanilla JS files (`assets/site.js` for shell, carousels, modals, alerts/dropdowns and `assets/app.js` for forms/dashboards), loaded with `defer` |
| Server | PHP 8.1+ with PDO (`pdo_mysql`), native prepared statements |
| Database | MySQL 8 / MariaDB 10.4+ (`utf8mb4`, InnoDB, foreign keys, CHECK constraints) |
| Fonts, icons & media | Native system font stack; 60 inline SVG icons in `includes/icons.php`; 9 local carousel photos; zero network requests |

---

## Demo accounts

| Role | Name | Email | Password | Notes |
| --- | --- | --- | --- | --- |
| Admin | Bereket Tadesse | `admin@wcu.edu.et` | `admin123` | Moderation panel at `admin/dashboard.php` |
| Provider (active, verified) | Selam Bekele | `provider@campus.edu` | `123456` | Campus Innovation & Partnerships Office (University Department), owns 11 demo tasks |
| Provider (pending) | Meron Alemu | `club@hossana.org` | `123456` | Hossana Youth Tech Club (Student Club) — must be approved by Admin before posting |
| Student | Hanna Tesfaye | `hanna@campus.edu` | `123456` | `WCU/140234/15` · Software Engineering · Block 12, Room 204 |
| Student | Dawit Mekonnen | `dawit@campus.edu` | `123456` | `WCU/140567/15` · Information Systems · Block 9, Room 112 |

The login page also has one-click demo-fill buttons for these accounts.

---

## Getting started with WAMP (primary setup)

This project was developed and tested on WAMP on Windows: Apache serves the site and WAMP's MariaDB listens on port **3307**.

1. **Copy the project** into your WAMP web root as `C:\wamp64\www\campus_task_board` (the folder must contain `index.php`, `config/`, `assets/`, etc. directly).
2. **Start WAMP** — click the tray icon and start **Apache** and **MariaDB**. The tray icon should turn green.
3. **Check PHP extensions** — `pdo_mysql`, `mbstring`, `openssl`, and `json` are enabled by default in WAMP's PHP. No Composer, npm, or other installs are needed.
4. **Create the database** in either of two ways:
   - **One command (recommended):** open a terminal in the project folder and run
     ```powershell
     C:\wamp64\bin\php\php8.2.29\php.exe seed_demo.php
     ```
     This recreates the `campus_task_board` database from `schema.sql`, loads all demo data, verifies every demo password hash, and prints a summary.
   - **phpMyAdmin or CLI import:** open `http://localhost/phpmyadmin`, go to **Import**, choose `schema.sql`, and click **Import / Go**. Or run:
     ```powershell
     C:\wamp64\bin\mariadb\mariadb11.4.9\bin\mysql.exe --protocol=TCP -h 127.0.0.1 -P 3307 -u root -e "source C:/wamp64/www/campus_task_board/schema.sql"
     ```
   `schema.sql` uses `CREATE DATABASE IF NOT EXISTS` and drops/recreates its own six tables, so it is safe to re-import on top of an existing install.
5. **Check the database settings** in `config/db.php` (defaults match the WAMP setup above):

   | Setting | Default | Environment variable |
   | --- | --- | --- |
   | Host | `127.0.0.1` | `DB_HOST` |
   | Port | `3307` (WAMP MariaDB) | `DB_PORT` |
   | Database | `campus_task_board` | `DB_NAME` |
   | User | `root` | `DB_USER` |
   | Password | *(empty)* | `DB_PASS` |

   If your WAMP MariaDB listens on `3306`, edit the default in `config/db.php` (`define('DB_PORT', ...)`) or set the `DB_PORT` environment variable. If your `root` user has a password, edit the `DB_PASS` default or set the environment variable.
6. **Open the site:** `http://localhost/campus_task_board/`
7. **Log in** with any demo account from the table above.

### Alternative: XAMPP

1. Start **Apache** and **MySQL** from the XAMPP Control Panel.
2. Copy the `campus_task_board` folder into `C:\xampp\htdocs\campus_task_board`.
3. Create and seed the database: open `http://localhost/phpmyadmin` and import `schema.sql`, or run `php seed_demo.php` from the project folder.
4. XAMPP MySQL normally listens on port **3306**, so set `define('DB_PORT', '3306')` in `config/db.php` (or set the `DB_PORT` environment variable) and adjust `DB_USER` / `DB_PASS` if needed.
5. Open `http://localhost/campus_task_board/`.

### Resetting the demo data

- **Command line:** `php seed_demo.php` (always allowed; drops and recreates the six tables with fresh demo data).
- **Browser:** `http://localhost/campus_task_board/seed_demo.php` shows a warning gate; open `http://localhost/campus_task_board/seed_demo.php?confirm=1` to actually reset.
- `seed_demo.php` is standalone (it does not include `config/db.php`) and reads the same `DB_*` environment variables / defaults. The report tells you how many statements ran and confirms every demo password hash with `password_verify()`.

---

## What each role can do

### Visitors (not logged in)

- Browse all **open, non-archived** tasks on the homepage with live search (title, description, provider, category) and category pills (`All`, `Web/IT`, `Design`, `Research`, `Admin`). Filters update the URL so views can be shared.
- Open a task detail page (`task.php?task_id=…`) with full description, reward in ETB, deadline, provider info, and a prompt to log in and apply.
- View any student's **public portfolio** (`portfolio.php?student_id=…`): verified work, ETB earned, average rating, and provider feedback — never private data.
- Register as a student or provider, log in, and switch light/dark theme.

### Students

- **Dashboard:** 3-slide student carousel banner at the top, then the role-specific hero card with the student's name, department, and quick stats (total pitches, in progress, verified, ETB earned); progress ring, active work, pending pitches, submitted work waiting for approval, and dispute history with admin responses.
- **Pitch:** apply to an open task once with a pitch note (20–1,000 characters). Closed, completed, archived, or expired tasks cannot be pitched on.
- **Submit work:** once a provider accepts the pitch, choose **Paste a link** (`http://` or `https://`, max 500 characters) or **Upload a file** (`.pdf`, `.png`, `.jpg`, `.jpeg`, `.webp`, `.zip`, `.docx`, max 5 MB), and optionally add a delivery note (up to 1,000 characters) describing the submitted design or file. Each accepted task allows one submission.
- **Portfolio:** public verified portfolio plus a private profile editor (name, email, University ID, department, block & room, skills, password).
- **Disputes:** report a problem on one of their applications; the admin's resolution or dismissal appears on the dashboard next to that application.
- **Notifications:** read, mark read, mark all read, and deep-link to the relevant item.

### Providers

- **Registration & approval:** new provider accounts start as `pending`. They can log in and see a gate card, but cannot post or manage tasks until an Admin approves them.
- **Dashboard:** 3-slide organization carousel banner at the top, then the role-specific hero card with the organization name, provider name, quick stats (open tasks, pending pitches, work ready to approve, ETB transacted), and quick actions; task management cards with applicants, submissions, disputes, and reviews.
- **Post a task (`post_task.php`):** title (5–150 chars), category, ETB reward (1–1,000,000, up to 2 decimals), deadline (today or later), and description (30–2,000 chars).
- **Manage applicants:** accept one applicant per task (task becomes `in_progress` and other pending applicants are automatically rejected and notified) or reject applicants individually.
- **Review work:** open the submitted link, or preview an uploaded image/PDF and download ZIP/DOCX files, read the delivery note, then approve with a 1–5 star rating and 5–1,000 character feedback (the application becomes `approved`, the task becomes `completed`, and the review plus approved link/file/note appear on the portfolio). Pending applicants can be rejected individually; accepting one applicant automatically rejects the others.
- **Close / reopen / archive / restore:**
  - *Close* an `open` task (pending pitches are auto-rejected and students notified).
  - *Reopen* a `closed` task only if its deadline has not passed.
  - *Archive* (soft-delete) is blocked for `in_progress` tasks and for tasks with pending pitches; archived tasks keep all applications and history and can be restored.
- **Disputes:** report an issue on one of their tasks.
- **Profile:** edit organisation name, provider type, city, kebele/location, phone (`+251` + 9 digits), email, and password.

### Admin (`admin/dashboard.php`)

- **Dashboard:** 3-slide moderation & campus carousel banner at the top, then the role-specific admin hero card (system administrator, security/analytics/approval quick stats and actions), Total Students, Total Providers, Open Tasks, Completed Tasks, **Total ETB Transacted** (sum of rewards on approved applications), pending provider approvals, open disputes, and recent moderation activity.
- **Users (`admin/users.php`):** filter by role/status and search by name, email, organisation, or student ID. Approve pending providers (also marks them verified and notifies them), activate/suspend accounts (suspension immediately invalidates an active session on the next request), toggle verification, and edit provider fields (name, email, organisation, type, city, kebele, phone) or student fields (name, email, department, University ID, block & room, skills). Admin accounts cannot be edited or suspended from this list, and self-suspension is blocked.
- **Tasks (`admin/tasks.php`):** filter by status, category, archive state, or search text. Edit any task (title, category, reward, deadline, description — editing a closed task's past deadline is allowed so it can be extended), close/reopen, and archive/restore using the same safety rules as providers. The owning provider is notified of admin changes.
- **Disputes (`admin/disputes.php`):** filter by status and resolve or dismiss with a required admin response (10–2,000 characters). The reporter is notified with a deep link to the related application or task.

---

## Privacy & moderation rules

- **Private student fields:** `student_id_num` and `block_number` are stored on `users` but shown only to:
  1. the student themselves (profile/dashboard),
  2. the Admin (`admin/users.php`), and
  3. the specific provider **after** that provider accepts the student's pitch for one of their tasks.
  The provider dashboard SQL masks those columns (`CASE WHEN a.status IN ('accepted','submitted','approved') THEN … END`). Pending or rejected applicants show a "private until you accept" hint instead. Public portfolios (`portfolio.php`) never select these columns or the student's email.
- **Pending providers:** `account_status = 'pending'` until an Admin approves. Pending providers can log in but are redirected away from `post_task.php` and blocked from provider dashboard POST actions.
- **Suspended accounts:** on the next request, `refresh_session_user()` detects the suspension, logs the user out with a clear message, and blocks future logins.
- **Soft delete only:** tasks are archived (`is_archived = 1`, `archived_at`), never deleted. Approved applications, reviews, and portfolios remain intact.
- **Reward currency:** all amounts are Ethiopian Birr. `etb()` formats `1500` as `ETB 1,500` and `750.5` as `ETB 750.50`; the database column is `reward_amount DECIMAL(12,2)`.
- **Uploaded submissions:** files are stored in `uploads/submissions/` under random 32-hex names (the original client filename is never used on disk). Only `.pdf`, `.png`, `.jpg`, `.jpeg`, `.webp`, `.zip`, and `.docx` are accepted, the detected MIME type (`finfo`) must match the extension, ZIP/DOCX archives must really open (DOCX must contain `word/document.xml`), and files over 5 MB are rejected. The `uploads/` folder ships with `.htaccess` rules that disable directory listing, script execution, and direct access to executable/HTML/SVG files. Stored paths are re-validated before rendering any link, so only files inside `uploads/submissions/` can be served.
- **Carousel banners:** the role carousels read local 1600×900 JPEGs `assets/img/{student,provider,admin}-{1,2,3}.jpg`. Photos use `object-fit: cover` with `object-position: center 20%` so people's faces stay visible at the pre-cropped 16:9 framing. Each slide embeds an inline SVG gradient fallback that stays visible until the photo loads, and remains as the background if a file is missing or fails to decode (no broken-image icons). Slide captions/titles are plain text escaped with `e()`. The markup lives in `includes/carousel.php` (`render_role_carousel('student'|'provider'|'admin')`) and behaviour in `assets/site.js`; auto-slide is skipped for `prefers-reduced-motion: reduce` and paused on hover, touch, drag, focus, and hidden tabs.

---

## Project structure

```text
campus_task_board/
├── config/
│   └── db.php                 # PDO connection, session bootstrap, URL helper (url()),
│                              # auth/role guards, CSRF, flash, notify(), upload validation/storage,
│                              # submission_work_html() renderer, validation & formatting helpers
├── includes/
│   ├── icons.php              # 60 inline SVG icons (icon('name'))
│   ├── carousel.php           # Role carousel config/markup + inline SVG gradient fallbacks
│   ├── header.php             # <head>, theme boot, workspace shell (icon rail, sidebar, top bar) / public header
│   └── footer.php             # Footer, confirm modal, script includes
├── assets/
│   ├── style.css              # Complete design system: light/dark tokens, Bento workspace, components, carousel
│   ├── site.js                # Theme toggle, sidebar/shell, carousels (swipe/drag/dots/auto-slide), confirm modal, alerts, dropdowns
│   ├── app.js                 # Form validation mirroring server rules, counters, rating inputs, password match
│   ├── img/                   # Local carousel photos: student-1..3.jpg, provider-1..3.jpg, admin-1..3.jpg (1600x900 JPEG)
│   └── favicon.svg            # Inline SVG favicon
├── admin/
│   ├── _common.php            # Shared admin helpers (find user, apply action, badges)
│   ├── dashboard.php          # Stats, ETB transacted, previews
│   ├── users.php              # Approve/suspend/edit/verify students & providers
│   ├── tasks.php              # Moderate all tasks
│   └── disputes.php           # Resolve/dismiss disputes
├── student/
│   └── dashboard.php          # Student workspace (pitches, active work, submit, disputes)
├── provider/
│   └── dashboard.php          # Provider workspace (tasks, applicants, reviews, disputes)
├── index.php                  # Public task board with search/category filters
├── task.php                   # Task detail + apply form
├── portfolio.php              # Public verified portfolio (?student_id=…) and own portfolio
├── post_task.php              # Provider task creation form
├── profile.php                # Role-aware profile & password editor
├── notifications.php          # Notification inbox with mark read / mark all read
├── login.php                  # Login with demo-fill buttons
├── register.php               # Student & provider registration
├── logout.php                 # Session destruction
├── uploads/
│   ├── .htaccess              # Denies script execution, directory listing and executable file types
│   ├── index.html             # Blank directory guard
│   └── submissions/           # Student uploads stored here with randomized names (auto-created)
│       └── index.html
├── .htaccess                  # Raises PHP upload limits on Apache (upload_max_filesize 6M, post_max_size 12M)
├── schema.sql                 # Authoritative schema + demo data (6 tables)
├── seed_demo.php              # One-command database seeder (CLI / browser ?confirm=1)
└── README.md
```

---

## Database schema (`schema.sql`)

Six normalized InnoDB tables, all `utf8mb4_unicode_ci`, with foreign keys and CHECK constraints:

- **users** — `user_id` PK, `full_name`, `email` UNIQUE, `password` (bcrypt hash), `role` ENUM(`student`,`provider`,`admin`), `student_id_num` UNIQUE nullable, `department`, `block_number`, `organization_name`, `provider_type` ENUM(`University Department`,`Student Club`,`Local Business`), `city` (default `Hossana`), `kebele`, `phone`, `skills`, `account_status` ENUM(`pending`,`active`,`suspended`), `is_verified`, `created_at`.
- **tasks** — `task_id` PK, `provider_id` FK → `users`, `title`, `description`, `category` ENUM(`Web/IT`,`Design`,`Research`,`Admin`), `reward_amount` DECIMAL(12,2) CHECK ≥ 0, `deadline` DATE, `status` ENUM(`open`,`in_progress`,`completed`,`closed`), `is_archived`, `archived_at`, `created_at`.
- **applications** — `application_id` PK, `task_id` FK → `tasks`, `student_id` FK → `users`, `pitch_note`, `submission_link` nullable, `submission_file` nullable (relative path `uploads/submissions/<random>.<ext>`), `submission_note` nullable (optional delivery note), `status` ENUM(`pending`,`accepted`,`rejected`,`submitted`,`approved`), `applied_at`, UNIQUE `(task_id, student_id)`.
- **reviews** — `review_id` PK, `application_id` FK → `applications` UNIQUE, `rating` TINYINT CHECK 1–5, `feedback`, `created_at`.
- **disputes** — `dispute_id` PK, `task_id` FK → `tasks`, `application_id` FK → `applications` nullable, `reporter_id` FK → `users`, `subject`, `message`, `status` ENUM(`open`,`resolved`,`dismissed`), `admin_response`, `resolved_by` FK → `users`, `created_at`, `resolved_at`.
- **notifications** — `notification_id` PK, `user_id` FK → `users`, `title`, `message`, `link`, `is_read`, `created_at`.

Demo data includes 5 users, 11 tasks (8 open, 1 in progress, 1 completed, 1 closed + archived), 6 applications, 1 review, 1 open dispute, and 7 notifications. Task deadlines are generated relative to `CURDATE()` so the demo always looks current after seeding.

---

## Security notes

- **Prepared statements everywhere:** every query uses PDO prepared statements with native prepares (`PDO::ATTR_EMULATE_PREPARES = false`). No user input is concatenated into SQL.
- **Passwords:** hashed with `password_hash()` (bcrypt) and verified with `password_verify()`. Passwords are 6–72 characters.
- **CSRF:** every state-changing POST form carries `csrf_field()`; tokens are verified with `hash_equals()` and rotated on login/logout. Failed checks stop the request before any state change.
- **XSS:** every dynamic value is escaped with `e()` (`htmlspecialchars` with `ENT_QUOTES | ENT_SUBSTITUTE`, UTF-8), and dynamic UI messages in JavaScript are written with `textContent`. Links are validated to `http(s)://` before rendering with `rel="noopener noreferrer"`.
- **Access control:** `require_role()` guards each role's pages; POST handlers re-check ownership/role server-side (students can only act on their own applications, providers only on their own tasks, admin pages require `role = 'admin'`). `return_to`/redirect targets pass through `safe_redirect_target()` to prevent open redirects.
- **Transactions & locks:** accept, reject, approve, close, archive, and dispute resolution run inside transactions with `SELECT … FOR UPDATE` row locks and re-check the current state before writing, so double-clicks or parallel requests cannot corrupt state.
- **Sessions:** `HttpOnly`, `SameSite=Lax`, `secure` when HTTPS is detected, session ID regenerated on login, and completely destroyed on logout.
- **Input validation:** server-side rules are the source of truth; client-side validation in `assets/app.js` mirrors them for convenience and accessibility. Validation highlights fields inline, preserves entered values, and reopens the relevant editor after a failed admin edit.
- **Upload security:** submissions use `enctype="multipart/form-data"` with server-side extension allowlist, `finfo` MIME verification, ZIP/DOCX container checks, `is_uploaded_file()`, size limits (5 MB), randomized filenames, and `submission_file_url()` / `submission_file_absolute_path()` path validation. Delivery notes and file details are escaped with `e()`; upload `.htaccess` blocks PHP/CGI execution and directory listing. If the database update fails after a file is moved, the new file is unlinked.
- **Local-only database credentials:** WAMP/XAMPP's `root` with an empty password is for local learning only. Use a dedicated least-privilege database user and strong password in production, and keep `seed_demo.php` unreachable or deleted there.

---

## Testing performed

- `php -l` passes for every PHP file; `node --check` passes for both JS files.
- End-to-end HTTP suite (693 assertions, all passing on WAMP Apache at `http://localhost/campus_task_board/`) covering guest pages, role guards, pending-provider gating, student pitching, privacy masking, accept/submit/approve flows, close/reopen/archive/restore rules, disputes, admin user/task moderation, notifications, profile/XSS escaping, registration, password changes, CSRF rejection, suspended-session invalidation, permanent sidebar toggles (header bar + rail, `sidebar-collapsed`, `ctb-sidebar`), full-width welcome hero cards (student/provider/admin greeting, stats row, actions, offline, and zero leftover cartoon SVG illustration markup or CSS), multi-format submissions (URL, PNG, 3+ MB PDF, DOCX, randomized filenames, MIME/extension/archive/oversize/note-length rejections, delivery-note XSS escaping, HTTP file serving, provider preview/download actions, public portfolio display, and `uploads/` script-execution denial), and role carousels (nine local 1600×900 JPEGs served over HTTP, exact student/provider/admin slides and captions, 18px radius with 300px/220px heights, `object-fit: cover` with `object-position: center 20%`, inline SVG gradient fallbacks, Prev/Next buttons, three dots, offline check, top-of-dashboard placement, and touch/drag/auto-slide/hover-pause/reduced-motion logic in `assets/site.js`).
- Carousel interactions and the updated hero layout were also checked in the browser: arrows, dots, mouse drag, touch swipe, keyboard arrows, auto-slide pause on hover and resume on leave, missing-photo fallback, full-width hero cards with a 4-column stats row, and desktop/mobile layouts (390px and 320px) without horizontal overflow or clipped slides.
- `seed_demo.php` verified via CLI and through the browser (`?confirm=1`), confirming all five demo password hashes with `password_verify()`.
- After testing, the database was reset with `seed_demo.php`, so the demo state is pristine.

---

## Troubleshooting

- **"We could not connect to the database"** — make sure MariaDB/MySQL is running in WAMP/XAMPP, `schema.sql` has been imported (or `seed_demo.php` run), and the port in `config/db.php` matches your server (`3307` for WAMP MariaDB, `3306` for XAMPP/MySQL).
- **Blank page or 500 error** — check `C:\wamp64\logs\php\php_error.log` (WAMP) or `C:\xampp\apache\logs\error.log` and confirm `pdo_mysql` is enabled.
- **Styles or scripts missing** — make sure the folder is served as `http://localhost/campus_task_board/` and that `assets/` sits next to `index.php`. All links and assets are generated with the root-aware `url()` helper, so the app also works if served from a different sub-folder.
- **Demo deadlines look stale after weeks** — re-run `php seed_demo.php` to regenerate dates relative to today.
