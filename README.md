# Tomas Oppus MDRRMO — Emergency Reporting PHP REST API (AUGIS WORK).

Dockerized PHP 8.3 + Apache + PostgreSQL/PostGIS REST API for the **Municipality of Tomas Oppus, Southern Leyte** MDRRMO Emergency Reporting & Command Center system.

## Endpoints
- `GET /` — API health check and endpoint directory
- `POST /api/incidents/create.php` — Receives `multipart/form-data` (or JSON) emergency reports from the Constituents Website (`https://mdrrmo-constituents-ehuy.hatchable.site`)
- `GET /api/incidents/list.php` — Retrieves latest emergency reports for the Command Center (`https://tomas-oppus-mdrrmo.hatchable.site`)
- `GET /api/incidents/view.php?id=<incident_id>` — Retrieves a single emergency report by ID

## Render Deployment Setup
1. Create or connect a **Docker Web Service** on Render pointing to `ervinaugis0-maker/mdrrmo-api` (`Dockerfile` at repo root).
2. Set the `DATABASE_URL` environment variable to your Render PostgreSQL External/Internal connection URL.
3. Optional: set `ALLOWED_ORIGIN` to add extra comma-separated CORS origins (defaults already allow `https://mdrrmo-constituents-ehuy.hatchable.site` and `https://tomas-oppus-mdrrmo.hatchable.site`).
4. Run `sql/schema.sql` against your Render PostgreSQL database to initialize `public.emergency_incidents` and `photo_path`.
