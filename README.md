# Chhapa

Chhapa is a Laravel application for commercial printing. Customers can browse printer catalogues, create designs, manage artwork versions and palettes, preview saved artwork on supported products, and approve version-specific proofs. Printer staff manage their own catalogue and can inspect artwork attached to their orders.

## Directory structure

| Directory | Responsibility |
| --- | --- |
| `app/Models` | Eloquent records, relationships, and domain rules |
| `resources/views` | Blade views grouped by feature |
| `app/Http/Controllers` | Request coordination and responses |
| `app/Http/Requests` | Input validation |
| `app/Policies` | Permissions and business ownership |
| `routes/web.php`, `routes/features` | Shared routes and middleware, plus route files grouped by feature |
| `database/migrations`, `database/seeders` | Database schema and local demo data |
| `public/css`, `public/js`, `public/models`, `public/vendor` | Browser assets, 3D models, and bundled browser libraries |
| `storage` | Runtime files and private artwork |
| `tests/Workflows` | HTTP and database workflow tests |
| `docs/srs`, `docs/sprint-*`, `docs/evidence` | Requirements, sprint notes, and verification evidence |

This layout follows Section 6 of the revised CSE470 project outline and the Week 4 MVC lecture. For example, the mockup route dispatches to `MockupController`. `ArtworkPolicy` checks access, `SaveMockupRequest` validates placement inputs, and `PrintableArea` checks whether the rotated artwork fits. The Blade view and browser script render the preview and controls.

See the [Sprint 2 team guide](docs/sprint-2/README.md) for feature ownership, source links, and dependencies.

## Local setup

Install PHP and Composer 2. Enable the extensions required by Laravel and PHPUnit, including PDO MySQL, PDO SQLite, and GD. Use MySQL or MariaDB and create a dedicated database such as `chhapa_dev`.

```powershell
composer install
Copy-Item .env.example .env
php artisan key:generate
```

Set the database connection in `.env` and set `CHHAPA_DEMO_PASSWORD` to a local-only password between 12 and 72 bytes. Then run:

```powershell
php artisan migrate
php artisan db:seed
php artisan serve
```

Open [the local app](http://127.0.0.1:8000). When using Apache, set the document root to `public/` and enable URL rewriting.

| Demo role | Email |
| --- | --- |
| Ink & Clay administrator | ink@example.test |
| Ink & Clay prepress designer | designer@example.test |
| Threadline administrator | thread@example.test |
| Customer | customer@example.test |

For the existing Windows workspace, the local XAMPP MariaDB instance uses port 3307 and keeps its configuration in `storage/catalogue-local-db/my.ini`. Start it from the checkout that contains that directory and use its existing `.env`.

```powershell
& C:\xampp\mysql\bin\mysqld.exe "--defaults-file=$PWD\storage\catalogue-local-db\my.ini" --console
```

## Tests and coursework

Run `composer test` for the feature suite on in-memory SQLite. Use the seeded MySQL or MariaDB app for browser checks.

- [Sprint 1 SRS and screenshots](docs/srs/Chhapa_CSE470_SRS_Sprint1_EVIDENCED.docx) and [verification record](docs/evidence/sprint-1/TEST_RESULTS.md)
- [Sprint 2 SRS](docs/srs/Chhapa_CSE470_SRS_Sprint2.docx), [implementation notes](docs/sprint-2/member-03-mockup/README.md), and [combined verification](docs/evidence/sprint-2/README.md)
- [Sprint 1 GitHub publication record](docs/sprint-1/PUBLICATION.md)

The SRS records AI assistance and member contributions. OpenAI Codex assisted with implementation, testing, and documentation.
