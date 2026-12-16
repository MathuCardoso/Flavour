<?php

use Core\router\Router;

class RouterTestHttpError extends RuntimeException
{
	public function __construct(public int $statusCode)
	{
		parent::__construct("HTTP {$statusCode}");
	}
}

class RouterTestController
{
	public static array $receivedParams = [];

	public function show(array $params): void
	{
		self::$receivedParams = $params;
	}
}

class RouterTestNoArgumentController
{
	public static bool $called = false;

	public function index(): void
	{
		self::$called = true;
	}
}

function httpError(int $code = 500, string $message = ''): void
{
	throw new RouterTestHttpError($code);
}

require_once __DIR__ . '/../core/router/Router.php';

function assertSameValue(mixed $expected, mixed $actual, string $message): void
{
	if ($expected !== $actual) {
		throw new RuntimeException(
			"{$message}\nEsperado: " . var_export($expected, true)
			. "\nRecebido: " . var_export($actual, true)
		);
	}
}

function resetRouter(): void
{
	$routes = (new ReflectionClass(Router::class))->getProperty('routes');
	$routes->setAccessible(true);
	$routes->setValue(null, []);

	$_SERVER['REQUEST_METHOD'] = 'GET';
	$_SERVER['REQUEST_URI'] = '/';
	$_POST = [];
}

function runTest(string $name, callable $test): void
{
	try {
		$test();
		echo "PASS {$name}\n";
	} catch (Throwable $exception) {
		fwrite(STDERR, "FAIL {$name}: {$exception->getMessage()}\n");
		exit(1);
	}
}

runTest('all HTTP methods register independently of the current request', function (): void {
	resetRouter();
	$_SERVER['REQUEST_URI'] = '/resource';
	$handledMethod = null;

	Router::get('/resource', function (array $params) use (&$handledMethod): void {
		$handledMethod = 'GET';
	});
	Router::post('/resource', function (array $params) use (&$handledMethod): void {
		$handledMethod = 'POST';
	});
	Router::put('/resource', function (array $params) use (&$handledMethod): void {
		$handledMethod = 'PUT';
	});
	Router::delete('/resource', function (array $params) use (&$handledMethod): void {
		$handledMethod = 'DELETE';
	});

	foreach (['GET', 'POST', 'PUT', 'DELETE'] as $method) {
		$_SERVER['REQUEST_METHOD'] = $method;
		Router::dispatch();
		assertSameValue($method, $handledMethod, "Rota {$method} não foi despachada.");
	}
});

runTest('method override is accepted only for POST and supports PUT and DELETE', function (): void {
	resetRouter();
	$_SERVER['REQUEST_URI'] = '/resource';
	$handledMethod = null;

	Router::post('/resource', function () use (&$handledMethod): void {
		$handledMethod = 'POST';
	});
	Router::put('/resource', function () use (&$handledMethod): void {
		$handledMethod = 'PUT';
	});
	Router::delete('/resource', function () use (&$handledMethod): void {
		$handledMethod = 'DELETE';
	});

	$_SERVER['REQUEST_METHOD'] = 'POST';
	unset($_POST['__method']);
	Router::dispatch();
	assertSameValue('POST', $handledMethod, 'POST sem __method deve despachar a rota POST.');

	$_POST['__method'] = 'put';
	Router::dispatch();
	assertSameValue('PUT', $handledMethod, 'POST com __method=PUT deve despachar PUT.');

	$_POST['__method'] = 'DELETE';
	Router::dispatch();
	assertSameValue('DELETE', $handledMethod, 'POST com __method=DELETE deve despachar DELETE.');

	$_SERVER['REQUEST_METHOD'] = 'GET';
	$_POST['__method'] = 'PUT';
	Router::get('/resource', function () use (&$handledMethod): void {
		$handledMethod = 'GET';
	});
	Router::dispatch();
	assertSameValue('GET', $handledMethod, 'GET não deve ser sobrescrito por __method.');

	$_SERVER['REQUEST_METHOD'] = 'PUT';
	$_POST['__method'] = 'DELETE';
	Router::dispatch();
	assertSameValue('PUT', $handledMethod, 'PUT real não deve ser sobrescrito por __method.');

	$_SERVER['REQUEST_METHOD'] = 'POST';
	$_POST['__method'] = 'PATCH';
	Router::dispatch();
	assertSameValue('POST', $handledMethod, 'Um método de simulação não suportado deve permanecer POST.');
});

runTest('method mismatch returns 404 instead of dispatching a route', function (): void {
	resetRouter();
	$handled = false;

	Router::get('/resource', function () use (&$handled): void {
		$handled = true;
	});
	$_SERVER['REQUEST_METHOD'] = 'POST';
	$_SERVER['REQUEST_URI'] = '/resource';

	try {
		Router::dispatch();
		throw new RuntimeException('Uma rota GET foi despachada por uma requisição POST.');
	} catch (RouterTestHttpError $exception) {
		assertSameValue(404, $exception->statusCode, 'Método incompatível deve resultar em 404.');
	}

	assertSameValue(false, $handled, 'A ação da rota de método incompatível não deve executar.');
});

runTest('root, trailing slash and query string are normalized consistently', function (): void {
	resetRouter();
	$handledRoute = null;

	Router::get('/', function () use (&$handledRoute): void {
		$handledRoute = 'root';
	});
	Router::get('/products/', function () use (&$handledRoute): void {
		$handledRoute = 'products';
	});

	$_SERVER['REQUEST_URI'] = '/?page=1';
	Router::dispatch();
	assertSameValue('root', $handledRoute, 'A raiz com query string deve corresponder à raiz.');

	$_SERVER['REQUEST_URI'] = '/products/?page=1';
	Router::dispatch();
	assertSameValue('products', $handledRoute, 'Barras finais e query strings devem ser ignoradas.');
});

runTest('path matching rejects prefix matches', function (): void {
	resetRouter();
	$handledPaths = [];

	Router::get('/foo/bar', function () use (&$handledPaths): void {
		$handledPaths[] = '/foo/bar';
	});

	$_SERVER['REQUEST_URI'] = '/foo/bar';
	Router::dispatch();
	assertSameValue(['/foo/bar'], $handledPaths, 'O caminho estático exato deve corresponder.');

	$_SERVER['REQUEST_URI'] = '/foo/ba';

	try {
		Router::dispatch();
		throw new RuntimeException('Uma URI com prefixo parcial foi aceita.');
	} catch (RouterTestHttpError $exception) {
		assertSameValue(404, $exception->statusCode, 'A rota incorreta deve terminar em 404.');
	}

	assertSameValue(['/foo/bar'], $handledPaths, 'A ação não deve executar para um caminho apenas parecido.');
});

runTest('invalid and duplicate route parameters are rejected during registration', function (): void {
	resetRouter();

	foreach (
		[
			'/users/{id}/{id}',
			'/users/{user name}',
			'/users/{user-name}',
			'/users/{1id}',
			'/users/{invalid-name}tail',
		] as $uri
	) {
		try {
			Router::get($uri, function (): void {});
			throw new RuntimeException("A rota inválida {$uri} foi aceita.");
		} catch (InvalidArgumentException) {
			// Validação de rota esperada.
		}
	}

	try {
		Router::get('/invalid-action', [123, false]);
		throw new RuntimeException('A ação inválida da rota foi aceita.');
	} catch (InvalidArgumentException) {
		// Validação de ação esperada.
	}
});

runTest('identifier-style dynamic parameter names remain valid', function (): void {
	resetRouter();
	$receivedParams = null;

	Router::get('/users/{user}/{user_id}/{id123}', function (array $params) use (&$receivedParams): void {
		$receivedParams = $params;
	});
	$_SERVER['REQUEST_URI'] = '/users/alice/alice_1/123';
	Router::dispatch();

	assertSameValue(
		['user' => 'alice', 'user_id' => 'alice_1', 'id123' => '123'],
		$receivedParams,
		'Parâmetros com nomes de identificador devem ser aceitos.'
	);
});

runTest('dynamic parameters are extracted from the matched URI and decoded', function (): void {
	resetRouter();
	$receivedParams = null;

	Router::get('/users/{id}/posts/{post}/files/{file}', function (array $params) use (&$receivedParams): void {
		$receivedParams = $params;
	});
	$_SERVER['REQUEST_URI'] = '/users/Ana%20Maria/posts/Jos%C3%A9/files/%252F?draft=1';
	Router::dispatch();

	assertSameValue(
		['id' => 'Ana Maria', 'post' => 'José', 'file' => '%2F'],
		$receivedParams,
		'Parâmetros devem ser decodificados uma única vez e sem a query string.'
	);
});

runTest('static UTF-8 paths match percent-encoded requests', function (): void {
	resetRouter();
	$handled = false;

	Router::get('/café', function () use (&$handled): void {
		$handled = true;
	});

	$_SERVER['REQUEST_URI'] = '/caf%C3%A9?source=test';
	Router::dispatch();

	assertSameValue(true, $handled, 'O caminho UTF-8 deve corresponder à forma percent-encoded.');
});

runTest('existing controller-array and callback actions remain supported', function (): void {
	resetRouter();
	RouterTestController::$receivedParams = [];
	RouterTestNoArgumentController::$called = false;

	Router::get('/controller', [RouterTestController::class, 'show']);
	$_SERVER['REQUEST_URI'] = '/controller';
	Router::dispatch();
	assertSameValue([], RouterTestController::$receivedParams, 'Controller deve receber array vazio sem parâmetros.');

	Router::get('/controller-index', [RouterTestNoArgumentController::class, 'index']);
	$_SERVER['REQUEST_URI'] = '/controller-index';
	Router::dispatch();
	assertSameValue(true, RouterTestNoArgumentController::$called, 'Controller sem argumentos deve continuar sendo aceito.');

	$callbackCalled = false;
	Router::get('/callback', function () use (&$callbackCalled): void {
		$callbackCalled = true;
	});
	$_SERVER['REQUEST_URI'] = '/callback';
	Router::dispatch();
	assertSameValue(true, $callbackCalled, 'Callback sem argumentos deve continuar sendo aceito.');
});

echo "Todos os testes do Router passaram.\n";
