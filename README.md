# FF ARENA

Futsal tournament management system built with Laravel.

> **Demo version.** All people, organisations' records and accounts in this repository are fictional. Production keys, uploads and logs are not included. The interface is mainly in Bahasa Melayu.

## Overview

FF ARENA covers a futsal tournament from registration to results: eligibility rules, payments, squads, QR player cards, fixtures, standings and discipline. It is bilingual, has light and dark themes, and can be installed as a PWA.

## Screenshots

**Public home page**

![FF ARENA home page](docs/screenshots/home.jpg)

**Captain dashboard with registration progress and squad indicators**

![Captain dashboard](docs/screenshots/captain-dashboard.jpg)

## Features

- Team and player registration with eligibility checks
- Payment and receipt review, squad approval and amendments
- Player cards with QR check-in on match day
- Groups, fixtures, results, standings and discipline
- Role-based access for super admin, admin, marshal and captain, with multi-factor login for admins
- Encrypted personal data, retention rules and encrypted backups
- Automated test suite, described in `docs/TESTING_REPORT.md`

## Tech stack

| Layer | Technology |
|---|---|
| Framework | Laravel 13, PHP 8.3+ |
| Database | MySQL / MariaDB |
| Frontend | Blade, Tailwind CSS 4, Vite |
| Private data | Google Sheets and Drive (AES-256-GCM), or encrypted local storage |

## Project structure

```
fiestav2.my/
  app/         models, services, controllers
  database/    migrations and seeders
  deploy/      deployment notes
  docs/        requirements, architecture, API, user guides, testing
  resources/   Blade views and assets
  tests/       feature and unit tests
```

## Run locally (Windows + XAMPP)

The setup scripts use fixed local paths, so clone into this exact folder:

```bash
git clone <repository-url> C:\xampp\htdocs\zz_ffarena
```

1. Start **MySQL** in the XAMPP Control Panel. You also need PHP 8.3 or later. If your XAMPP has an older version, put a newer PHP in `C:\xampp\php86` with `pdo_mysql` enabled.
2. In `fiestav2.my`, run `composer install`, then `npm ci`, then `npm run build`. You need Composer and Node.js.
3. Run `zz_setup.bat` in the main folder. It creates the `zz_ffarena` database, new local keys and fictional data.
4. Run `zz_start.bat` and open <http://127.0.0.1:8002>.

## Demo accounts

These work only on your local copy.

| Role | Login | Password |
|---|---|---|
| Super admin | `superadmin@ffarena.test` | `Demo-FFArena-2027!` |
| Marshal | `marshal@ffarena.test` | `Demo-FFArena-2027!` |
| Captain | `kapten@ffarena.test` | `Demo-FFArena-2027!` |

## Author

Muhammad Taufiq bin Rosdan
