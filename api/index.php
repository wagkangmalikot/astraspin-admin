<?php

declare(strict_types=1);

// Single entry point for the API. Every /api/* request is routed here.

foreach (['Http', 'Db', 'Seed', 'Auth'] as $file) {
    require __DIR__ . "/lib/$file.php";
}
foreach (glob(__DIR__ . '/lib/handlers/*.php') as $file) {
    require $file;
}

$router = new Router();

// Public
$router->add('GET', '/health', fn() => ['ok' => true], null);
$router->add('POST', '/auth/login', fn(Request $r) => Auth::login((string) ($r->body['email'] ?? ''), (string) ($r->body['password'] ?? '')), null);

// Signed in; the third argument is the permission the route needs ('' = any signed-in staff)
$router->add('GET', '/auth/me', fn(Request $r) => ['staff' => $r->staff]);
$router->add('GET', '/dashboard', [Reports::class, 'dashboard'], 'dashboard.view');

$router->add('GET', '/players', [Players::class, 'index'], 'players.view');
$router->add('GET', '/players/{id}', [Players::class, 'show'], 'players.view');
$router->add('PATCH', '/players/{id}', [Players::class, 'update'], 'players.update');
$router->add('POST', '/players/{id}/adjust', [Players::class, 'adjust'], 'wallet.adjust');

$router->add('GET', '/transactions', [Transactions::class, 'index'], 'transactions.view');
$router->add('POST', '/transactions/{id}/review', [Transactions::class, 'review'], 'withdrawals.review');

$router->add('GET', '/games', [Catalog::class, 'games'], 'games.view');
$router->add('PATCH', '/games/{id}', [Catalog::class, 'updateGame'], 'games.update');

$router->add('GET', '/promos', [Catalog::class, 'promos'], 'promos.view');
$router->add('POST', '/promos', [Catalog::class, 'createPromo'], 'promos.manage');
$router->add('PATCH', '/promos/{id}', [Catalog::class, 'updatePromo'], 'promos.manage');
$router->add('DELETE', '/promos/{id}', [Catalog::class, 'deletePromo'], 'promos.manage');

$router->add('GET', '/staff', [Reports::class, 'staff'], 'staff.view');
$router->add('PATCH', '/staff/{id}', [Reports::class, 'updateStaff'], 'staff.manage');
$router->add('GET', '/audit', [Reports::class, 'audit'], 'audit.view');

try {
    $result = $router->dispatch(Request::fromGlobals());
    // Handlers that create something set 201 themselves; everything else is 200.
    json_response(http_response_code() ?: 200, $result);
} catch (HttpError $e) {
    json_response($e->status, ['error' => $e->getMessage(), 'fields' => (object) $e->fields]);
} catch (Throwable $e) {
    error_log((string) $e);
    json_response(500, ['error' => 'Something went wrong on the server.']);
}
