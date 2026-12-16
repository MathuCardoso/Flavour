<?php

namespace Core\template;

use RuntimeException;

class TemplateEngine
{
	public function render(string $path, array $data = []): void
	{
		$template = file_get_contents($path);

		if ($template === false) {
			throw new RuntimeException("Não foi possível carregar o template: {$path}");
		}

		$layout = $this->extractLayout($template, $data);

		if ($layout !== null) {
			[$layoutName, $layoutData] = $layout;
			$layoutPath = \layoutsPath() . "{$layoutName}.view.php";
			$layoutTemplate = file_get_contents($layoutPath);

			if ($layoutTemplate === false) {
				throw new RuntimeException("Layout não encontrado: {$layoutName}");
			}

			if (substr_count($layoutTemplate, '@slot') !== 1) {
				throw new RuntimeException("O layout {$layoutName} deve conter exatamente uma diretiva @slot.");
			}

			$template = str_replace('@slot', $template, $layoutTemplate);
			$data = array_merge($data, $layoutData);
		}

		$template = $this->compilePhpBlocks($template);
		$template = $this->compileConditionals($template);

		$template = preg_replace_callback(
			'/\{\{\s*(.*?)\s*\}\}/s',
			static function (array $matches): string {
				return '<?= htmlspecialchars((string) (' . $matches[1] . '), ENT_QUOTES | ENT_SUBSTITUTE, \'UTF-8\') ?>';
			},
			$template
		);

		extract($data, EXTR_SKIP);
		eval('?>' . $template);
	}

	private function compilePhpBlocks(string $template): string
	{
		preg_match_all('/@(endphp|php)\b/', $template, $directives);
		$blockOpen = false;

		foreach ($directives[1] as $directive) {
			if (($directive === 'php') === $blockOpen) {
				throw new RuntimeException('As diretivas @php e @endphp devem estar corretamente pareadas.');
			}

			$blockOpen = $directive === 'php';
		}

		if ($blockOpen) {
			throw new RuntimeException('Cada diretiva @php deve possuir uma diretiva @endphp correspondente.');
		}

		$template = preg_replace('/@php\b/', '<?php ', $template);

		return preg_replace('/@endphp\b/', ' ?>', $template);
	}

	private function compileConditionals(string $template): string
	{
		$offset = 0;

		while (preg_match('/@(if|elseif)\s*\(/', $template, $directive, PREG_OFFSET_CAPTURE, $offset)) {
			$directiveStart = $directive[0][1];
			$openingParenthesis = $directiveStart + \strlen($directive[0][0]) - 1;
			$length = \strlen($template);
			$depth = 1;
			$quote = null;
			$escaped = false;
			$closingParenthesis = null;

			for ($index = $openingParenthesis + 1; $index < $length; $index++) {
				$character = $template[$index];

				if ($quote !== null) {
					if ($escaped) {
						$escaped = false;
					} elseif ($character === '\\') {
						$escaped = true;
					} elseif ($character === $quote) {
						$quote = null;
					}

					continue;
				}

				if ($character === '\'' || $character === '"') {
					$quote = $character;
				} elseif ($character === '(') {
					$depth++;
				} elseif ($character === ')' && --$depth === 0) {
					$closingParenthesis = $index;

					break;
				}
			}

			if ($closingParenthesis === null) {
				throw new RuntimeException("A diretiva @{$directive[1][0]} não foi fechada.");
			}

			$condition = substr(
				$template,
				$openingParenthesis + 1,
				$closingParenthesis - $openingParenthesis - 1
			);
			$phpDirective = $directive[1][0] === 'if'
				? '<?php if (' . $condition . '): ?>'
				: '<?php elseif (' . $condition . '): ?>';
			$matchedLength = $closingParenthesis - $directiveStart + 1;
			$template = substr_replace($template, $phpDirective, $directiveStart, $matchedLength);
			$offset = $directiveStart + \strlen($phpDirective);
		}

		$template = preg_replace('/@else\b/', '<?php else: ?>', $template);
		$template = preg_replace('/@endif\b/', '<?php endif; ?>', $template);

		return $template;
	}

	private function extractLayout(string &$template, array $data): ?array
	{
		if (!preg_match('/@layout\s*\(/', $template, $directive, PREG_OFFSET_CAPTURE)) {
			return null;
		}

		$matchedDirective = $directive[0][0];
		$directiveStart = $directive[0][1];
		$openingParenthesis = $directiveStart + \strlen($matchedDirective) - 1;
		$length = \strlen($template);
		$depth = 1;
		$quote = null;
		$escaped = false;
		$closingParenthesis = null;

		for ($index = $openingParenthesis + 1; $index < $length; $index++) {
			$character = $template[$index];

			if ($quote !== null) {
				if ($escaped) {
					$escaped = false;
				} elseif ($character === '\\') {
					$escaped = true;
				} elseif ($character === $quote) {
					$quote = null;
				}

				continue;
			}

			if ($character === '\'' || $character === '"') {
				$quote = $character;
			} elseif ($character === '(') {
				$depth++;
			} elseif ($character === ')' && --$depth === 0) {
				$closingParenthesis = $index;

				break;
			}
		}

		if ($closingParenthesis === null) {
			throw new RuntimeException('A diretiva @layout não foi fechada.');
		}

		$arguments = substr(
			$template,
			$openingParenthesis + 1,
			$closingParenthesis - $openingParenthesis - 1
		);
		$scope = $data;
		extract($scope, EXTR_SKIP);
		$layoutArguments = eval('return [' . $arguments . '];');

		if (
			!\is_array($layoutArguments)
			|| \count($layoutArguments) !== 2
			|| !\is_string($layoutArguments[0] ?? null)
			|| !\is_array($layoutArguments[1] ?? null)
		) {
			throw new RuntimeException('@layout espera o nome do layout e um array de dados.');
		}

		$layoutName = $layoutArguments[0];

		if (!preg_match('/^[a-zA-Z0-9_\/-]+$/', $layoutName) || str_contains($layoutName, '..')) {
			throw new RuntimeException('Nome de layout inválido.');
		}

		$template = substr($template, 0, $directiveStart)
			. substr($template, $closingParenthesis + 1);

		return [$layoutName, $layoutArguments[1]];
	}
}
