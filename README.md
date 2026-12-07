# Leadership-Portal

The 7th Cavalry Regiment's leadership portal: roll call signatures, Section Practice attendance and the weekly
reports that roll up from sections to the regiment, built on the live Cav roster. Everyone signs in with their
7cav.us forum account.

## Requirements

- PHP 8.3 or later (the Docker image runs 8.4) with the `intl`, `bcmath`, `gd`, `pdo_mysql` and `pdo_sqlite` extensions
- MySQL 8.4
- Node 22 to build the front end
- A queue worker and the Laravel scheduler running next to the app

## Where to go next

| You want to | Read |
| --- | --- |
| Run it on a server with Docker Compose | [docker/README.md](docker/README.md) |
| Deploy without Docker, run the queue and scheduler, first install, demo data | [docs/operations.md](docs/operations.md) |
| Set up a dev box and contribute | [CONTRIBUTING.md](CONTRIBUTING.md) |
| Know what each page does, or who can see and change what | [docs/](docs/README.md) |
| Know what must never be committed to this public repo | [docs/sensitive-information.md](docs/sensitive-information.md) |

Every environment key is documented in `.env.example` (development) and `.env.production.example` (Docker).
All times in the portal are UTC.
