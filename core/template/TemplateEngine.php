<?php

namespace Core\template;

use Core\http\View;
use RuntimeException;

class TemplateEngine
{
	public function render(string $path, array $data = [], ?View $view = null): void
	{
		$template = file_get_contents($path);

		if ($template === false) {
			throw new RuntimeException("Não foi possível carregar o template: {$path}");
		}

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
}
