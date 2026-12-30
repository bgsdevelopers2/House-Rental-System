# House Rental Management System (Render + Cloudflare D1)

PHP House Rental Management System configured to run on **Render** (Docker + PHP 8.2 Apache) with **Cloudflare D1** as the database backend.

## Environment Variables

Configure these environment variables in Render (or in a local `.env` file, which is gitignored):

- `CF_ACCOUNT_ID` — Cloudflare Account ID
- `CF_DATABASE_ID` — Cloudflare D1 Database UUID
- `CF_API_TOKEN` — Cloudflare API Token with D1 edit/query permissions

## 1. Initialize Cloudflare D1 Schema & Seed Data

Run the migration script with your Cloudflare credentials set in environment variables:

```bash
python scripts/migrate_d1.py
```

The SQL schema and seed data live at `house_rental/house_rental/database/house_rental_d1.sql`.

Default admin login (seeded):
- **Username:** `admin`
- **Password:** `admin123`

## 2. Deploy on Render

1. Push this repository to GitHub.
2. In Render, create a new **Web Service** (or **Blueprint** using `render.yaml`) connected to this repo.
3. Render automatically builds using `Dockerfile` and runs health checks against `/health.php`.
4. Add `CF_ACCOUNT_ID`, `CF_DATABASE_ID`, and `CF_API_TOKEN` under **Environment Variables** in Render.
