"""Push house_rental_d1.sql schema and seed data to Cloudflare D1 via HTTP API."""

import json
import os
import sys
import urllib.error
import urllib.request
from pathlib import Path


def split_sql_statements(sql_text: str) -> list[str]:
    statements: list[str] = []
    current: list[str] = []
    in_single_quote = False
    i = 0
    n = len(sql_text)

    while i < n:
        ch = sql_text[i]
        if ch == "'" and not in_single_quote:
            in_single_quote = True
            current.append(ch)
        elif ch == "'" and in_single_quote:
            if i + 1 < n and sql_text[i + 1] == "'":
                current.append("''")
                i += 1
            else:
                in_single_quote = False
                current.append(ch)
        elif ch == "-" and not in_single_quote and i + 1 < n and sql_text[i + 1] == "-":
            while i < n and sql_text[i] != "\n":
                i += 1
        elif ch == ";" and not in_single_quote:
            stmt = "".join(current).strip()
            if stmt:
                statements.append(stmt)
            current = []
        else:
            current.append(ch)
        i += 1

    tail = "".join(current).strip()
    if tail:
        statements.append(tail)
    return statements


def query_d1(account_id: str, database_id: str, api_token: str, sql: str) -> dict:
    url = f"https://api.cloudflare.com/client/v4/accounts/{account_id}/d1/database/{database_id}/query"
    req = urllib.request.Request(
        url,
        data=json.dumps({"sql": sql}).encode("utf-8"),
        headers={
            "Authorization": f"Bearer {api_token}",
            "Content-Type": "application/json",
        },
        method="POST",
    )
    try:
        with urllib.request.urlopen(req, timeout=30) as resp:
            return json.loads(resp.read().decode("utf-8"))
    except urllib.error.HTTPError as exc:
        body = exc.read().decode("utf-8", errors="replace")
        raise RuntimeError(f"Cloudflare D1 HTTP {exc.code}: {body}") from exc


def main() -> int:
    account_id = os.environ.get("CF_ACCOUNT_ID", "").strip()
    database_id = os.environ.get("CF_DATABASE_ID", "").strip()
    api_token = os.environ.get("CF_API_TOKEN", "").strip()

    if not account_id or not database_id or not api_token:
        print("Error: Set CF_ACCOUNT_ID, CF_DATABASE_ID, and CF_API_TOKEN environment variables.", file=sys.stderr)
        return 1

    sql_path = Path(__file__).resolve().parent.parent / "house_rental" / "house_rental" / "database" / "house_rental_d1.sql"
    sql_text = sql_path.read_text(encoding="utf-8")
    statements = split_sql_statements(sql_text)

    print(f"Applying {len(statements)} SQL statements to Cloudflare D1 ({database_id})...")
    for idx, stmt in enumerate(statements, start=1):
        res = query_d1(account_id, database_id, api_token, stmt)
        if not res.get("success"):
            print(f"Statement {idx} failed: {res}", file=sys.stderr)
            return 1
        print(f"  [{idx}/{len(statements)}] OK")

    tables_res = query_d1(
        account_id,
        database_id,
        api_token,
        "SELECT name FROM sqlite_master WHERE type='table' AND name NOT LIKE 'sqlite_%' ORDER BY name;",
    )
    tables = [row["name"] for row in tables_res["result"][0]["results"]]
    print("Tables in D1:", ", ".join(tables))
    return 0


if __name__ == "__main__":
    raise SystemExit(main())
