# Bloom: Your Little Productivity Space

_Small steps. Beautiful growth._

Bloom is a personal productivity web app that combines task management, habit tracking, a Pomodoro focus timer, a daily journal and a virtual garden that grows as you stay productive. It is built with plain PHP, MySQL, HTML, CSS and JavaScript, with no frameworks, and runs locally on XAMPP.

![Dashboard](docs/screenshots/dashboard.png)

## Features

- **Accounts:** registration, login, logout, profile editing, password change, light and dark themes and an accent colour, all saved per user.
- **Tasks:** add, edit and delete tasks with priority, category, due date and time, subtasks, daily or weekly repeats, search, filters, sorting, custom categories and drag-and-drop ordering.
- **Calendar:** month, week and day views built from real tasks, with priority dots, upcoming deadlines and adding a task on any date.
- **Habits:** daily check-ins, current and best streaks, a weekly strip, a 4-week heatmap, 30-day completion percentage and streak badges.
- **Focus room:** a Pomodoro timer (25, 5 and 15 minutes) that stays accurate across tabs and refreshes, with an optional sound and focus statistics.
- **Garden:** points turn into levels, flowers that grow through four stages and unlockable decorations.
- **Journal:** one entry per day with a mood, a mood calendar and search by keyword, mood or date.
- **Analytics:** Chart.js charts for tasks, habits and focus time for this week, this month or all time.
- **Notifications:** an in-app notification centre for deadlines, overdue tasks, habit reminders, focus sessions and garden unlocks, with preferences.

## Tech stack

| Layer     | Technology                                              |
| --------- | ------------------------------------------------------- |
| Frontend  | HTML5, CSS3, vanilla JavaScript                         |
| Backend   | PHP 8 (PDO)                                             |
| Database  | MySQL / MariaDB                                         |
| Libraries | Chart.js, Lucide icons, SortableJS (all stored locally) |
| Fonts     | Nunito and Fraunces (stored locally)                    |
| Server    | Apache through XAMPP                                    |

## Setup

1. Install [XAMPP](https://www.apachefriends.org) (PHP 8 or newer) and start **Apache** and **MySQL**.
2. Copy this project into `C:\xampp\htdocs\bloom`. The folder must be named `bloom`.
3. Open `http://localhost/phpmyadmin`, click **Import**, choose `database/bloom_db.sql` and click **Import**. This creates the `bloom_db` database and all tables.
4. Copy `config/database.example.php` to `config/database.php`. The XAMPP defaults (user `root`, no password) work as they are.
5. Make sure these libraries are in `assets/vendor/`: `lucide.min.js`, `Sortable.min.js` and `chart.umd.js`. They are included in this repository.
6. Make sure the fonts `nunito.ttf` and `fraunces.ttf` are in `assets/fonts/`. They are also included.
7. Open `http://localhost/bloom/` and create an account.

The app assumes the folder is `/bloom`. If you use another folder name, change `BASE_URL` in `includes/functions.php`. The time zone is `Asia/Kolkata`, set in `config/config.php`.

## Database

Thirteen tables, all linked to `users` with foreign keys:
`users`, `user_settings`, `task_categories`, `tasks`, `subtasks`, `habits`, `habit_completions`, `focus_sessions`, `journal_entries`, `notifications`, `reward_transactions`, `garden_items`, `user_garden_items`.

Unique constraints enforce the important rules inside the database itself: one completion per habit per day, one journal entry per day, one reward per event and one notification per event.

## Security

- Passwords are stored with `password_hash()` and checked with `password_verify()`.
- Every query uses PDO prepared statements.
- Output is escaped to prevent XSS, and every state-changing request needs a CSRF token.
- Sessions use HttpOnly cookies and the session ID is regenerated on login.
- Every read and write checks that the record belongs to the logged-in user.
- Points are calculated only on the server and the browser cannot send them. Duplicate rewards are blocked by a unique key.
- Focus sessions are timed by the server, so a session cannot be completed early.
- Technical errors are written to the server log and never shown to visitors.
- The `config`, `includes` and `database` folders are blocked from direct browser access by `.htaccess`.

## Project structure

```
bloom/
├── index.php, login.php, register.php, logout.php, dashboard.php
├── config/          settings and database connection
├── includes/        shared logic: auth, csrf, layout, rewards, streaks, notifications
├── api/             JSON endpoints used by the pages
├── tasks/ calendar/ habits/ focus/ garden/ journal/ analytics/ notifications/ settings/
├── assets/          css, js, vendor libraries, fonts
├── database/        bloom_db.sql
└── docs/            testing checklist and screenshots
```

## Known limitations

- There is no password reset by email, and login has no rate limiting yet.
- Notifications are created when you use the app, because there is no background scheduler.
- Habits are daily only, and can only be marked for today.
- Categories can be created but not renamed or deleted yet.
- Tasks show their details on the task card, and there is no separate task details page.
- The default database login (`root`, no password) is for local development only.

## Screenshots

| Tasks                                                                                | Calendar                                                                                |
| ------------------------------------------------------------------------------------ | --------------------------------------------------------------------------------------- |
| ![Tasks]("C:\xampp\htdocs\bloom\docs\schreenshots\Screenshot 2026-12-13 201537.png") | ![Calendar]("C:\xampp\htdocs\bloom\docs\schreenshots\Screenshot 2026-12-13 201557.png") |

| Habits                                                                                | Garden                                                                                |
| ------------------------------------------------------------------------------------- | ------------------------------------------------------------------------------------- |
| ![Habits]("C:\xampp\htdocs\bloom\docs\schreenshots\Screenshot 2026-12-13 201626.png") | ![Garden]("C:\xampp\htdocs\bloom\docs\schreenshots\Screenshot 2026-12-13 201701.png") |

| Journal                                                                                | Analytics                                                                                |
| -------------------------------------------------------------------------------------- | ---------------------------------------------------------------------------------------- |
| ![Journal]("C:\xampp\htdocs\bloom\docs\schreenshots\Screenshot 2026-12-13 201716.png") | ![Analytics]("C:\xampp\htdocs\bloom\docs\schreenshots\Screenshot 2026-12-13 201730.png") |

| Focus room                                                                                | Mobile                                                                                |
| ----------------------------------------------------------------------------------------- | ------------------------------------------------------------------------------------- |
| ![Focus room]("C:\xampp\htdocs\bloom\docs\schreenshots\Screenshot 2026-12-13 201649.png") | ![Mobile]("C:\xampp\htdocs\bloom\docs\schreenshots\Screenshot 2026-12-13 202058.png") |

## Author

**Ayushi Singh**, BTech CSE portfolio project.
GitHub: [ayushisingh-29](https://github.com/ayushisingh-29)
