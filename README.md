# Librarious

Lightweight library management for clubs and small libraries: a book catalogue, loans and reservations, and the
members who borrow. Built on [CodeIgniter 4](https://codeigniter.com), made for the cheapest shared hosting – PHP and
Apache, upload via FTP, done.

## Requirements

| Needs | Doesn't need |
|---|---|
| PHP ≥ 8.3 with `sqlite3`, `intl`, `mbstring` | A database server – everything lives in one SQLite file |
| Apache with `.htaccess` | Node, a build step, cron jobs (optional, see below) |
| Writable `writable/` and `public/uploads/` | Composer or a command line on the server |
| | Composer, a command line, CDNs, Google Fonts, tracking |
| Mail via PHP `mail()` or SMTP | |
| cURL or `allow_url_fopen` (ISBN lookup) | |

## Features

- **Catalogue** – add books by ISBN (typed, barcode scanner or phone camera); data and cover come from DNB / Open Library. Several copies
  per title, genres with their own icon and colour, search by title, author, ISBN or inventory number.
- **Lending** – members reserve online, staff hand out and take back at the counter; extend, overdue list, configurable
  loan period, pickup period and limit.
- **Automatic e-mails** – reservation confirmation, due-date reminder, overdue notice; unclaimed reservations expire.
  Administrators can get a mail for every new reservation (*Settings → Users*, checkbox per admin).
- **Members** – sign in with an e-mail code (no password), stay signed in for 30 days, browse, reserve, see their loans.
  Members' start page shows up to 7 genre tiles chosen by administrators.
- **Staff** – password + e-mail code (2FA); roles *Administrator* and *Read-only*.
- **Admin tools** – CSV import/export with preview, duplicate warning, backup download, dashboard, change log.
- **GDPR** – recycle bin (30 days), anonymisation of former members, encrypted IBANs, nothing sent to third parties
  from visitors' browsers.
- **UI** – English / German, dark mode, own name/logo/accent colour, accessible (WCAG 2.2 AA).

## Setup

**Local (DDEV)**

```bash
cp .env.example .env                                 # set librarious.setupPassword
ddev start && ddev composer install
ddev exec php spark key:generate                     # IBAN encryption key → .env
ddev launch                                          # https://librarious.ddev.site → setup page
ddev launch -m                                       # Mailpit – login codes arrive here
ddev exec vendor/bin/phpunit                         # tests
```

**Webhost**

1. Download `librarious-<version>.zip` from the [latest release](https://github.com/Lone1106/Librarious/releases/latest)
   and unpack it – it already contains everything (`vendor/` included).
2. Copy `.env.example` to `.env`; set `app.baseURL`, `librarious.setupPassword` and the mail settings (`email.*`).
3. Upload the folder's contents to your webspace (including `.env`).
4. Point the domain's web root to `public/` (if you can't, the root `.htaccess` forwards there).
5. Make `writable/`, `public/uploads/` and – for the first setup – `.env` writable for PHP.
6. Open the site and finish setup with the setup password. The setup creates the encryption key and writes it into
   `.env` (if it can't, it shows the line to add yourself). **Then download a copy of `.env` and keep it safe** – without
   its key, stored IBANs are lost.
7. Check that `/.env` and `/writable/data/librarious.sqlite` return 403/404.
8. *Settings → Send test e-mail* – without working mail nobody can sign in.

**From source** – instead of step 1: clone the repository, run `composer install --no-dev --optimize-autoloader`, and
upload everything except `.ddev/`, `tests/`, `writable/data/`.

**Updating:** upload the new release over the old files. The zip contains no `.env` and no data, so yours stay as they
are; database migrations run automatically with the first request after the update.

### Cron job (optional, recommended)

Reminders, overdue notices, expiring reservations and clean-up run in an hourly housekeeping. Without a cron job it
is started by signed-in visitors – at most once an hour, so when nobody visits, mails go out late (never skipped).
A cron job makes them punctual:

| Host | Set up |
|---|---|
| Command line / crontab | `0 * * * * php /path/to/app/spark librarious:maintenance` |
| Hetzner (konsoleH → *Cronjob-Manager*) | Interpreter: PHP (same version as the site), script: `/usr/www/users/<ftp-user>/<app folder>/bin/cron.php`, hourly |
| Other cron managers that run a script file | the same `bin/cron.php` |

`bin/cron.php` lies outside `public/` and refuses to run from the web. A run is skipped if the housekeeping ran less than
5 minutes before; the visitor-triggered runs keep working alongside.

### Test version

Set `librarious.testMode = true` in `.env` (set it back to `false` – don't delete the line) for a public dummy of the app:
no e-mails are sent – login codes and links appear on screen – and every page says it's a test version. Use test data
only: anyone can sign in as any member.

Because the demo sign-ins are public, a test version can only be looked at:

- Nothing can be changed or deleted – books, members, loans, reservations, settings, users, the demo accounts
  themselves. Every such form is disabled and says so; the server refuses them too. Signing in and out, the member
  view and showing an IBAN still work.
- Book data is not looked up online (DNB / Open Library), so nobody can use the copy to flood those services. Books
  are found by ISBN in the catalogue only.
- The hourly housekeeping leaves the data alone: no reservations expire, no reminders, nothing leaves the recycle bin,
  no status changes. Only expired sign-in blocks, "stay signed in" tokens and old log files are cleaned up.

So fill the test copy with its data *before* setting `testMode = true` (or switch it off briefly to make changes).

The sign-in pages then show the demo accounts below the form:

| Sign-in | E-mail | Password |
|---|---|---|
| Member | `login@user.de` | – (code appears on screen) |
| Administrator | `login@admin.de` | `Admin12345` |

Create these accounts in the test copy yourself – the app doesn't add them.

## Configuration

Server settings live in `.env` (template: `.env.example`): `app.baseURL` (required), `app.forceGlobalSecureRequests`,
`app.indexPage` (`index.php` without URL rewriting), `app.appTimezone`, `email.*`, `encryption.key`,
`librarious.setupPassword`, `librarious.testMode`, `librarious.hsts`, `librarious.dataDir`,
`librarious.trustedProxies` / `librarious.clientIpHeader` (behind a proxy/CDN). Leave `CI_ENVIRONMENT` out on the
server – `development` shows error details to everyone.

Everything else (name, logo, colour, language, legal links, loan rules, reminders, retention, book data services) is
under *Settings* in the app.

## Folder structure

```
app/
  Config/Routes.php      addresses and who may open them
  Controllers/           one controller per page
  Models/                database access, one model per table
  Libraries/             sign-in, mail, book data, CSV, genre styles, housekeeping …
  Commands/              spark commands (librarious:maintenance)
  Views/                 templates (layouts/, pages/, reader/, auth/, emails/)
  Cells/                 reusable view components
  Database/Migrations/   database schema (runs automatically)
  Language/de/App.php    German translations
public/                  web root
  assets/css/            one file per area; colours in tokens.css (+ tokens-dark.css)
  assets/js/             small standalone scripts, no build
  uploads/               logo and book covers
writable/
  data/                  SQLite database
  logs/                  error log (12 months)
tests/                   PHPUnit tests
bin/cron.php             cron job entry for hosts that run a script file
```

## Good to know

- **Backup:** *Settings → Backup*, or copy `writable/data/librarious.sqlite` and `public/uploads/`. Keep `.env` too.
- **Lost admin access:** another admin can recreate your account, or reset it on the server:
  ```bash
  php -r 'echo password_hash("NewPassword123", PASSWORD_DEFAULT);'
  sqlite3 writable/data/librarious.sqlite "UPDATE users SET password_hash='<hash>', role='admin', failed_logins=0, locked_until=NULL WHERE id=1; DELETE FROM login_throttle;"
  ```
- **Add a member field:** a migration (`ALTER TABLE members ADD COLUMN …`), an entry in `MemberModel::FIELDS`, the
  label in `app/Language/de/App.php` – form, validation and CSV pick it up.
- **Add a language:** copy `app/Language/de/App.php`, translate, add it to `LANGUAGES` in `app/Config/Constants.php`.
- **Third-party code:** CodeIgniter 4 (MIT), [Swiper](https://swiperjs.com) (MIT, bundled), [ZXing](https://github.com/zxing-js/library)
  (Apache-2.0, bundled – barcode scanning where the browser can't), [Lucide](https://lucide.dev) icons (ISC) – no CDN.

---

Made by Jan – [janrei.de](https://janrei.de)
