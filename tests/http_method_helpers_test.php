<?php

require_once __DIR__ . '/../core/util/helpers.php';

$expectedPut = "<input type='hidden' name='__method' value='PUT'>";
$expectedDelete = "<input type='hidden' name='__method' value='DELETE'>";

if (method('put') !== $expectedPut || put() !== $expectedPut) {
	fwrite(STDERR, "O helper put() deve retornar o campo de simulação PUT.\n");
	exit(1);
}

if (method('delete') !== $expectedDelete || delete() !== $expectedDelete) {
	fwrite(STDERR, "O helper delete() deve retornar o campo de simulação DELETE.\n");
	exit(1);
}

$expectedEscapedMethod = "<input type='hidden' name='__method' value='M&#039;ETHOD'>";

if (method("m'ethod") !== $expectedEscapedMethod) {
	fwrite(STDERR, "method() deve escapar o método HTTP ao gerar o atributo HTML.\n");
	exit(1);
}

foreach (["PUT' autofocus='true", 'PUT" autofocus="true', ''] as $invalidMethod) {
	try {
		method($invalidMethod);
		fwrite(STDERR, "method() aceitou um método HTTP inválido.\n");
		exit(1);
	} catch (InvalidArgumentException) {
		// Entrada inválida deve ser rejeitada antes da geração do HTML.
	}
}

echo "Helpers de simulação de método OK.\n";
