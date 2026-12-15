<?php

use Core\template\TemplateEngine;

function loadView(string $file, array $var = []) {
	$fullPath = viewPath() . "{$file}.view.php";

		if (file_exists($fullPath)) {
			ob_start();
			$templateEngine = new TemplateEngine();
			$templateEngine->render($fullPath, $var);
			ob_end_flush();
			exit;
		}
		httpError(404);
		exit;
}

function renderCss(array | string $cssLinks) {
	foreach((array) $cssLinks as $css) {
		echo "<link rel='stylesheet' href='$css'>";
	}
}
function renderJs(array | string $jsLinks) {
	foreach((array) $jsLinks as $js) {
		echo "<script src='$js'></script>";
	}
}

function method(string $method) {
		$method = strtoupper($method);
		return "<input type='hidden' name='__method' value='{$method}'>";
}

function put() {
		method("PUT");
}

function delete() {
		method("DELETE");
}

function appName()
{
	return $_ENV['APP_NAME'] ?? 'en' ?? 'Project-Name';
}

function appLang()
{
	return  $_ENV['APP_LANG'] ?? 'en';
}

function isRoute(string $route): bool
{
	//Não é funcional ao tentar passar rotas com path params como parametro da função.
	if ($route === parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH)) {
		return true;
	}

	return false;
}

function alert(string $msg)
{
	echo '<script>';
	echo "alert('{$msg}')";
	echo '</script>';
}
function br($times = 1)
{
	if ($times === 1) {
		echo '<br>';

		return;
	}

	for ($i = 0; $i <= $times; $i++) {
		echo '<br>';
	}
}

function httpError(int $code = 500, string $message = '')
{
	http_response_code($code);
	loadView("errors/{$code}", ['message' => $message]);
	exit;
}

function addLog(string $log = ''): void
{
	$logFile = basePath() . "/storage/logs.txt";

	$date = date($_ENV['APP_DATE_FORMAT'] . ' - H:i:s');

	$stringLog = "Data: {$date} | $log\n\n";

	file_put_contents($logFile, $stringLog, FILE_APPEND);
}
