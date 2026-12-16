<?php

namespace Core\router;

use BadMethodCallException;
use InvalidArgumentException;
use RuntimeException;

class Router
{
	private static array $routes = [];

	public static function get(string $uri, callable|array $action): void
	{
		self::addRoute('GET', $uri, $action);
	}

	public static function post(string $uri, callable|array $action): void
	{
		self::addRoute('POST', $uri, $action);
	}

	public static function put(string $uri, callable|array $action): void
	{
		self::addRoute('PUT', $uri, $action);
	}

	public static function delete(string $uri, callable|array $action): void
	{
		self::addRoute('DELETE', $uri, $action);
	}

	private static function addRoute(string $httpMethod, string $uri, callable|array $action): void
	{
		if (is_array($action) && !is_callable($action)) {
			if (
				count($action) !== 2
				|| !is_string($action[0] ?? null)
				|| !is_string($action[1] ?? null)
			) {
				throw new InvalidArgumentException('A ação da rota deve ser um callback ou um par [classe, método].');
			}
		}

		$parameterNames = [];
		foreach (self::getUriSegments($uri) as $segment) {
			$parameterName = self::getParameterName($segment);

			if ($parameterName !== null) {
				if (array_key_exists($parameterName, $parameterNames)) {
					throw new InvalidArgumentException("Parâmetro de rota duplicado: {$parameterName}");
				}

				$parameterNames[$parameterName] = true;
			}
		}

		self::$routes[] = [
			'httpMethod' => $httpMethod,
			'uri' => $uri,
			'action' => $action,
		];
	}

	private static function normalizeUri(string $uri): string
	{
		$path = parse_url($uri, PHP_URL_PATH);

		if (!is_string($path) || $path === '') {
			return '/';
		}

		$path = preg_replace('#/+#', '/', '/' . trim($path, '/'));

		return $path === '' ? '/' : $path;
	}

	private static function getUriSegments(string $uri): array
	{
		$path = self::normalizeUri($uri);

		if ($path === '/') {
			return [];
		}

		return array_map('rawurldecode', explode('/', ltrim($path, '/')));
	}

	private static function getParameterName(string $segment): ?string
	{
		if (preg_match('/^\{([a-zA-Z_][a-zA-Z0-9_]*)\}$/D', $segment, $matches)) {
			return $matches[1];
		}

		if (str_contains($segment, '{') || str_contains($segment, '}')) {
			throw new InvalidArgumentException("Parâmetro de rota inválido: {$segment}");
		}

		return null;
	}

	private static function matchRoute(string $routeUri, string $requestUri): ?array
	{
		$routeSegments = self::getUriSegments($routeUri);
		$requestSegments = self::getUriSegments($requestUri);

		if (count($routeSegments) !== count($requestSegments)) {
			return null;
		}

		foreach ($routeSegments as $index => $routeSegment) {
			if (self::getParameterName($routeSegment) === null && $routeSegment !== $requestSegments[$index]) {
				return null;
			}
		}

		$params = [];

		foreach ($routeSegments as $index => $routeSegment) {
			$parameterName = self::getParameterName($routeSegment);

			if ($parameterName !== null) {
				$params[$parameterName] = $requestSegments[$index];
			}
		}

		return $params;
	}

	private static function getRequestMethod(): string
	{
		$serverMethod = $_SERVER['REQUEST_METHOD'] ?? 'GET';
		$requestMethod = is_string($serverMethod) ? strtoupper($serverMethod) : 'GET';

		if ($requestMethod !== 'POST') {
			return $requestMethod;
		}

		$overrideMethod = $_POST['__method'] ?? null;

		if (!is_string($overrideMethod)) {
			return $requestMethod;
		}

		$overrideMethod = strtoupper(trim($overrideMethod));

		return in_array($overrideMethod, ['PUT', 'DELETE'], true)
			? $overrideMethod
			: $requestMethod;
	}

	private static function dispatchAction(callable|array $action, array $params): void
	{
		if (is_callable($action)) {
			$action($params);

			return;
		}

		if (
			count($action) !== 2
			|| !is_string($action[0] ?? null)
			|| !is_string($action[1] ?? null)
		) {
			throw new InvalidArgumentException('A ação da rota deve ser um callback ou um par [classe, método].');
		}

		[$className, $method] = $action;

		if (!class_exists($className)) {
			throw new RuntimeException("Classe {$className} não encontrada.");
		}

		if (!method_exists($className, $method)) {
			throw new BadMethodCallException("Método {$method} não existe na classe {$className}");
		}

		$controllerClass = new \ReflectionClass($className);

		if (!$controllerClass->isInstantiable()) {
			throw new RuntimeException("Classe {$className} não pode ser instanciada.");
		}

		$controller = $controllerClass->newInstance();

		if (!is_callable([$controller, $method])) {
			throw new BadMethodCallException("Método {$method} não pode ser chamado na classe {$className}.");
		}

		$controller->$method($params);
	}

	public static function dispatch(): void
	{
		$requestUri = self::normalizeUri($_SERVER['REQUEST_URI'] ?? '/');
		$requestMethod = self::getRequestMethod();

		foreach (self::$routes as $route) {
			if ($requestMethod !== $route['httpMethod']) {
				continue;
			}

			$params = self::matchRoute($route['uri'], $requestUri);

			if ($params === null) {
				continue;
			}

			self::dispatchAction($route['action'], $params);

			return;
		}

		httpError(404);
	}
}
