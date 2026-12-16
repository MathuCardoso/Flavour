<?php

use Core\template\TemplateEngine;

require_once __DIR__ . '/../core/template/TemplateEngine.php';

function assertTemplateOutput(string $expected, string $template, array $data, string $message): void
{
	$path = tempnam(sys_get_temp_dir(), 'flavour-template-');

	if ($path === false) {
		throw new RuntimeException('Não foi possível criar um template temporário.');
	}

	file_put_contents($path, $template);
	ob_start();

	try {
		(new TemplateEngine())->render($path, $data);
		$output = ob_get_clean();
	} finally {
		unlink($path);
	}

	if ($output !== $expected) {
		throw new RuntimeException(
			"{$message}\nEsperado: " . var_export($expected, true)
			. "\nRecebido: " . var_export($output, true)
		);
	}
}

assertTemplateOutput(
	'yes',
	'@if($active)yes@elseif($fallback)fallback@else no@endif',
	['active' => true, 'fallback' => true],
	'@if deve renderizar apenas seu bloco quando a condição é verdadeira.'
);

assertTemplateOutput(
	'fallback',
	'@if($active)yes@elseif($fallback)fallback@else no@endif',
	['active' => false, 'fallback' => true],
	'@elseif deve renderizar seu bloco quando sua condição é verdadeira.'
);

assertTemplateOutput(
	' no',
	'@if($active)yes@elseif($fallback)fallback@else no@endif',
	['active' => false, 'fallback' => false],
	'@else deve renderizar quando nenhuma condição anterior é verdadeira.'
);

assertTemplateOutput(
	'outer inner',
	'@if($outer)outer @if($inner)inner@endif@endif',
	['outer' => true, 'inner' => true],
	'Blocos condicionais aninhados devem ser suportados.'
);

assertTemplateOutput(
	'FLAVOUR',
	'@php $message = strtoupper($name); @endphp{{ $message }}',
	['name' => 'Flavour'],
	'@php deve executar código PHP até a diretiva @endphp.'
);

echo "Diretivas condicionais do TemplateEngine OK.\n";
