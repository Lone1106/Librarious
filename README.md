# Librarious – lightweight library management

**Built to run on the cheapest shared hosting.** Librarious is a library management for clubs and small libraries:
a book catalogue, loans and reservations, and the members who borrow. It needs nothing but PHP and Apache – upload the
files via FTP and you're done.

| Needs | Doesn't need |
|---|---|
| PHP ≥ 8.1 with `pdo_sqlite` | MySQL / database server – data lives in one SQLite file |
| Apache with `.htaccess` | Composer, Node, build step, framework |
| A writable folder | Cron jobs – housekeeping runs automatically during normal use |
| Mail via PHP `mail()` or SMTP | CDNs, Google Fonts, tracking – browsers only talk to your server |
| cURL or `allow_url_fopen` (for the ISBN lookup) | |

## Features

- **Catalogue:** add books by ISBN (typed or scanned) – title, authors, publisher, description and cover are fetched
  from [Open Library](https://openlibrary.org); manual entry for books without ISBN; several copies per title, each with
  its own inventory number; a genre per book (members browse by genre on the start page); search by title/author/ISBN (scanning an ISBN or inventory number opens the book directly)
- **Lending:** members reserve online → staff hand over at the counter → return; direct lending at the counter;
  extend; configurable loan period, pickup period and limit per member; overdue list
- **Automatic e-mails:** reservation confirmation, reminder before the due date, overdue notice; reservations that are
  not picked up expire
- **Member accounts:** administrators invite members from their page. Members sign in with their e-mail address and a
  code sent to it – no password – and can stay signed in on their device for 30 days. They see the catalogue, can
  reserve, cancel and see their loans. Their name and e-mail address are changed by administrators only, on the
  member's page. Staff accounts can be linked to a member too.
- **Members:** create, edit, search, filter, sort; auto-assigned member numbers; exit date; privacy policy consent date
- **CSV import & export** (Excel-compatible, preview with row-by-row validation before anything is saved)
- **Staff login with 2FA** (password + e-mail code) · roles **Administrator**, **Read-only** (staff) and **Member**
- **GDPR helpers:** recycle bin (30 days), retention period with anonymisation of former members, change log
- **Duplicate warning**, **backup download**, dashboard with statistics
- **English / German**, dark mode, library name/logo/accent colour via the settings, accessible (WCAG 2.2 AA)

## Installation on a webhost

1. Upload all files except `.ddev/` and `config.php`.
2. Copy `config.sample.php` to `config.php`, enter your mail settings (SMTP or PHP `mail()`) and a `setup_password`.
3. Make `data/` and `uploads/` writable for PHP (SQLite also needs to write to the *folder*, not just the file).
4. Open the site and complete the setup with the setup password from `config.php`.
5. Check that `https://your-domain/data/librarious.sqlite` and `/config.php` return **403**.
   If not, your host ignores `.htaccess` → set `data_dir` in `config.php` to a folder outside the web root
   (move `librarious.sqlite` **and** `encryption.key` there). The dashboard also warns administrators if the database
   can be downloaded.
6. *Settings → Send test e-mail* – without working mail nobody can sign in.

## Configuration (`config.php`)

| Key | Meaning |
|---|---|
| `setup_password` | Required for the initial setup (min. 10 characters) – can be removed afterwards |
| `force_https` | Redirect to HTTPS (recommended) |
| `data_dir` | Folder for database, encryption key, sessions and logs – ideally outside the web root (default: `data/`) |
| `client_ip_header` | Only behind a proxy/CDN: header with the visitor's IP, e.g. `CF-Connecting-IP` (for the sign-in limits; also makes the proxy's `X-Forwarded-Proto` count) |
| `mail.transport` | `mail` (PHP mail()) or `smtp` with `mail.smtp.host/port/encryption/username/password` |
| `mail.smtp.timeout` | Optional: seconds to wait for the SMTP server before giving up (default: 15) |
| `base_url` | Public address, e.g. `https://library.example.org` – for links in e-mails, the HTTPS redirect and the default sender. Recommended (default: taken from the request) |
| `timezone` | Time zone for due dates, reminders and the change log (default: `Europe/Berlin`) |
| `pretty_urls` | Optional: force short addresses (`/books`, `/book/12`) on (`true`) or off (`false`). Default: used automatically when the rewrite rules in `.htaccess` work; otherwise `index.php?p=…` |
| `mail.from`, `mail.from_name` | Sender (default: `noreply@<domain>` / library name) |

Everything else (library name, logo, colour, language, links to imprint and privacy policy, loan period, pickup period, limit per member, reminders, retention period, book data services) is set in the app under *Settings*.

## Book data services and privacy

Book data and covers come from the German National Library (DNB) and Open Library. They are requested **by the server**,
only when an administrator adds or edits a book, and the request contains nothing but the ISBN (or the title and author
searched for). Covers are stored in `uploads/covers/`, so visitors' browsers never contact these services. Each service
can be switched off under *Settings → Book data*; with both off, books are entered manually.
Reading histories are personal data: returned loans are detached from the member after 365 days, and immediately when a
member is anonymised. Lending entries in the change log are deleted after 365 days as well.

## Local development

```bash
ddev start && ddev launch    # https://librarious.ddev.site
ddev launch -m               # Mailpit – login codes arrive here
```

## Good to know

- **Backup:** *Settings → Backup* downloads the complete database – or copy `data/librarious.sqlite` and `uploads/`.
- **IBAN:** optional per member, stored encrypted with the key in `data/encryption.key` (created automatically, not part
  of the backup). **Keep a copy of this key in a safe place** – without it, IBANs can't be restored from a backup.
  If the key goes missing while IBANs are stored, Librarious does not create a new one – restore the file instead.
  IBANs are shown masked, never exported or written to the change log. Librarious does no payment processing.
- **Error log:** `data/logs/error-YYYY-MM.log` – readable via SFTP, blocked from the web.
- **Third-party code:** the members' book sliders use [Swiper](https://swiperjs.com) (MIT), bundled in
  `assets/vendor/swiper/` – no CDN. To update it, replace `swiper-bundle.min.js` and `swiper-bundle.min.css` there.
- **Lost access:** another admin can recreate your account. Otherwise reset it on the server:
  ```bash
  php -r 'echo password_hash("NewPassword123", PASSWORD_DEFAULT);'
  sqlite3 data/librarious.sqlite "UPDATE users SET password_hash='<hash>', role='admin', failed_logins=0, locked_until=NULL WHERE id=1; DELETE FROM login_throttle;"
  ```
- **Security:** bcrypt passwords, e-mail 2FA, brute-force protection and limits for login-code e-mails (per IP address,
  per account and in total – if members request more than 50 codes an hour, member sign-in pauses for an hour and the
  error log says so; staff can still sign in), CSRF protection, strict Content-Security-Policy,
  prepared statements, safe uploads, no web access to `data/`, `src/` and `config.php`.

## Customising

```
src/pages/        one file per page          assets/css/tokens.css      all colours (+ tokens-dark.css)
src/members.php   member fields              assets/css/*.css           one file per area, no build step
src/lang/de.php   German translations        src/view/email.php         e-mail template
```

- **Add a member field:** add a migration in `src/db.php` (next number, e.g. `6 => 'ALTER TABLE members ADD COLUMN birthday TEXT;'`),
  an entry in `member_field_definitions()` in `src/members.php` and the German label in `src/lang/de.php`.
  Form, validation and CSV import/export pick it up automatically.
- **Add a language:** copy `src/lang/de.php` (e.g. to `fr.php`), translate it and add it to `LANGUAGES` in `src/i18n.php`.
- **Change the design:** edit the CSS variables in `assets/css/tokens.css` – changes apply everywhere, no build needed.

---

Made by Jan – [janrei.de](https://janrei.de)
