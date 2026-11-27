<?php

declare(strict_types=1);

/** Thrown anywhere in a handler to stop and send an error response. */
final class HttpError extends Exception
{
    public function __construct(public readonly int $status, string $message, public readonly array $fields = [])
    {
        parent::__construct($message);
    }
}

final class Request
{
    public function __construct(
        public readonly string $method,
        public readonly string $path,
        public readonly array $query,
        public readonly array $body,
        public readonly array $params = [],
        public readonly ?array $staff = null,
    ) {}

    public static function fromGlobals(): self
    {
        $path = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
        $path = '/' . trim(preg_replace('#^/api#', '', $path), '/');
        $raw = file_get_contents('php://input');
        $body = $raw ? json_decode($raw, true) : [];
        if (!is_array($body)) {
            throw new HttpError(400, 'Request body must be JSON.');
        }
        return new self(strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET'), $path, $_GET, $body);
    }

    public function with(array $params = [], ?array $staff = null): self
    {
        return new self($this->method, $this->path, $this->query, $this->body, $params ?: $this->params, $staff ?? $this->staff);
    }

    public function int(string $key, int $default, int $min = 1, int $max = PHP_INT_MAX): int
    {
        $v = filter_var($this->query[$key] ?? null, FILTER_VALIDATE_INT);
        return $v === false ? $default : max($min, min($max, $v));
    }

    /** A query value that must be one of the allowed options, or null. */
    public function oneOf(string $key, array $allowed): ?string
    {
        $v = $this->query[$key] ?? null;
        return in_array($v, $allowed, true) ? $v : null;
    }

    public function staffId(): int
    {
        return (int) $this->staff['id'];
    }
}

final class Router
{
    /** @var array<int, array{string, string, callable, ?string}> */
    private array $routes = [];

    /**
     * Register a route. {id} in the pattern matches a number.
     * $permission is checked before the handler runs; null means public.
     */
    public function add(string $method, string $pattern, callable $handler, ?string $permission = ''): void
    {
        $regex = '#^' . preg_replace('#\{(\w+)\}#', '(?P<$1>\d+)', $pattern) . '$#';
        $this->routes[] = [$method, $regex, $handler, $permission];
    }

    public function dispatch(Request $req): array
    {
        $pathMatched = false;
        foreach ($this->routes as [$method, $regex, $handler, $permission]) {
            if (!preg_match($regex, $req->path, $m)) {
                continue;
            }
            $pathMatched = true;
            if ($method !== $req->method) {
                continue;
            }
            $params = array_filter($m, 'is_string', ARRAY_FILTER_USE_KEY);
            $staff = null;
            if ($permission !== null) {
                $staff = Auth::requireStaff();
                if ($permission !== '') {
                    Auth::requirePermission($staff, $permission);
                }
            }
            return $handler($req->with(array_map('intval', $params), $staff));
        }
        throw new HttpError($pathMatched ? 405 : 404, $pathMatched ? 'Method not allowed.' : 'Not found.');
    }
}

function json_response(int $status, mixed $data): void
{
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
}

/** Wrap a page of rows with the numbers the table needs for paging. */
function paginate(string $countSql, string $rowsSql, array $params, int $page, int $perPage): array
{
    $total = (int) Db::value($countSql, $params);
    $rows = Db::all("$rowsSql LIMIT $perPage OFFSET " . (($page - 1) * $perPage), $params);
    return ['data' => $rows, 'meta' => ['page' => $page, 'per_page' => $perPage, 'total' => $total, 'pages' => max(1, (int) ceil($total / $perPage))]];
}

function now(): string
{
    return gmdate('Y-m-d H:i:s');
}
