<?php
/**
 * Cloudflare D1 (SQLite) database adapter providing a mysqli-compatible interface.
 *
 * Reads credentials from environment variables:
 *   - CF_ACCOUNT_ID
 *   - CF_DATABASE_ID
 *   - CF_API_TOKEN
 *
 * Optionally loads a local .env file if present (for local development).
 */

if (!function_exists('load_env_file')) {
    function load_env_file(string $path): void
    {
        if (!is_file($path) || !is_readable($path)) {
            return;
        }
        $lines = file($path, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
        if ($lines === false) {
            return;
        }
        foreach ($lines as $line) {
            $trimmed = trim($line);
            if ($trimmed === '' || strpos($trimmed, '#') === 0) {
                continue;
            }
            $pos = strpos($trimmed, '=');
            if ($pos === false) {
                continue;
            }
            $key = trim(substr($trimmed, 0, $pos));
            $val = trim(substr($trimmed, $pos + 1));
            if (
                (strlen($val) >= 2) &&
                (($val[0] === '"' && $val[strlen($val) - 1] === '"') ||
                 ($val[0] === "'" && $val[strlen($val) - 1] === "'"))
            ) {
                $val = substr($val, 1, -1);
            }
            if ($key !== '' && getenv($key) === false) {
                putenv("$key=$val");
                $_ENV[$key] = $val;
                $_SERVER[$key] = $val;
            }
        }
    }
}

load_env_file(__DIR__ . '/.env');
load_env_file(dirname(__DIR__, 2) . '/.env');

if (!class_exists('D1Result')) {
    class D1Result
    {
        /** @var array<int, array<string, mixed>> */
        private array $rows;
        private int $cursor = 0;
        public int $num_rows = 0;

        /**
         * @param array<int, array<string, mixed>> $rows
         */
        public function __construct(array $rows)
        {
            $this->rows = array_values($rows);
            $this->num_rows = count($this->rows);
        }

        /**
         * @return array<string, mixed>|null
         */
        public function fetch_assoc(): ?array
        {
            if ($this->cursor >= $this->num_rows) {
                return null;
            }
            return $this->rows[$this->cursor++];
        }

        /**
         * @return array<string, mixed>|null
         */
        public function fetch_array(): ?array
        {
            return $this->fetch_assoc();
        }

        /**
         * @return array<int, array<string, mixed>>
         */
        public function fetch_all(): array
        {
            return $this->rows;
        }
    }
}

if (!class_exists('D1Connection')) {
    class D1Connection
    {
        private string $accountId;
        private string $databaseId;
        private string $apiToken;
        private ?PDO $localPdo = null;

        public int $insert_id = 0;
        public string $error = '';

        public function __construct(string $accountId, string $databaseId, string $apiToken)
        {
            $this->accountId = $accountId;
            $this->databaseId = $databaseId;
            $this->apiToken = $apiToken;

            if (getenv('DB_DRIVER') === 'sqlite') {
                $sqlitePath = getenv('SQLITE_PATH') ?: (__DIR__ . '/database/local.sqlite');
                $this->localPdo = new PDO('sqlite:' . $sqlitePath);
                $this->localPdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
                $this->localPdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
            }
        }

        public function real_escape_string(string $value): string
        {
            return str_replace(["\\", "\0", "\n", "\r", "'", '"', "\x1a"], ["\\\\", "\\0", "\\n", "\\r", "''", '\"', "\\Z"], $value);
        }

        /**
         * Execute a SQL query against Cloudflare D1 (or local SQLite when DB_DRIVER=sqlite).
         *
         * @param string $sql
         * @param array<int, mixed> $params
         * @return D1Result|bool
         */
        public function query(string $sql, array $params = [])
        {
            $this->error = '';
            $trimmed = ltrim($sql);
            $isRead = (bool) preg_match('/^(SELECT|PRAGMA|WITH|EXPLAIN)\b/i', $trimmed)
                || (bool) preg_match('/\bRETURNING\b/i', $trimmed);

            if ($this->localPdo !== null) {
                return $this->queryLocalSqlite($sql, $params, $isRead);
            }

            if ($this->accountId === '' || $this->databaseId === '' || $this->apiToken === '') {
                $this->error = 'Missing Cloudflare D1 credentials (CF_ACCOUNT_ID, CF_DATABASE_ID, CF_API_TOKEN).';
                error_log($this->error);
                return false;
            }

            $url = sprintf(
                'https://api.cloudflare.com/client/v4/accounts/%s/d1/database/%s/query',
                rawurlencode($this->accountId),
                rawurlencode($this->databaseId)
            );

            $payload = ['sql' => $sql];
            if (!empty($params)) {
                $payload['params'] = array_values($params);
            }

            $ch = curl_init($url);
            curl_setopt_array($ch, [
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_POST => true,
                CURLOPT_HTTPHEADER => [
                    'Authorization: Bearer ' . $this->apiToken,
                    'Content-Type: application/json',
                ],
                CURLOPT_POSTFIELDS => json_encode($payload, JSON_UNESCAPED_UNICODE),
                CURLOPT_TIMEOUT => 20,
                CURLOPT_CONNECTTIMEOUT => 10,
            ]);

            $raw = curl_exec($ch);
            $curlErr = curl_error($ch);
            $httpCode = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
            curl_close($ch);

            if ($raw === false) {
                $this->error = 'Cloudflare D1 request failed: ' . $curlErr;
                error_log($this->error);
                return false;
            }

            $decoded = json_decode($raw, true);
            if (!is_array($decoded) || empty($decoded['success']) || $httpCode >= 400) {
                $errMsg = $decoded['errors'][0]['message'] ?? ('HTTP ' . $httpCode);
                $this->error = 'Cloudflare D1 error: ' . $errMsg;
                error_log($this->error . ' | SQL: ' . $sql);
                return false;
            }

            $first = $decoded['result'][0] ?? null;
            if (!is_array($first) || empty($first['success'])) {
                $this->error = 'Cloudflare D1 query execution failed.';
                error_log($this->error . ' | SQL: ' . $sql);
                return false;
            }

            $meta = $first['meta'] ?? [];
            if (isset($meta['last_row_id'])) {
                $this->insert_id = (int) $meta['last_row_id'];
            }

            if ($isRead) {
                $rows = is_array($first['results'] ?? null) ? $first['results'] : [];
                return new D1Result($rows);
            }

            return true;
        }

        /**
         * @param string $sql
         * @param array<int, mixed> $params
         * @param bool $isRead
         * @return D1Result|bool
         */
        private function queryLocalSqlite(string $sql, array $params, bool $isRead)
        {
            try {
                if (empty($params)) {
                    $stmt = $this->localPdo->query($sql);
                } else {
                    $stmt = $this->localPdo->prepare($sql);
                    $stmt->execute(array_values($params));
                }
                if ($isRead) {
                    $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
                    return new D1Result(is_array($rows) ? $rows : []);
                }
                $this->insert_id = (int) $this->localPdo->lastInsertId();
                return true;
            } catch (Throwable $e) {
                $this->error = 'Local SQLite error: ' . $e->getMessage();
                error_log($this->error . ' | SQL: ' . $sql);
                return false;
            }
        }

        public function close(): bool
        {
            $this->localPdo = null;
            return true;
        }
    }
}

$cfAccountId = (string) (getenv('CF_ACCOUNT_ID') ?: ($_ENV['CF_ACCOUNT_ID'] ?? ''));
$cfDatabaseId = (string) (getenv('CF_DATABASE_ID') ?: ($_ENV['CF_DATABASE_ID'] ?? ''));
$cfApiToken = (string) (getenv('CF_API_TOKEN') ?: ($_ENV['CF_API_TOKEN'] ?? ''));

$conn = new D1Connection($cfAccountId, $cfDatabaseId, $cfApiToken);
