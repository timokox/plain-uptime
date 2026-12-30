<?php

declare(strict_types=1);

namespace App\Core;

/** Renders plain PHP templates. Every template can use $view to include partials. */
final class View
{
    /** @var array<string, mixed> */
    private array $shared = [];

    public function __construct(private readonly string $templateDir)
    {
    }

    /**
     * Makes values available to every template, including the layout.
     *
     * @param array<string, mixed> $data
     */
    public function share(array $data): void
    {
        $this->shared = [...$this->shared, ...$data];
    }

    /**
     * Renders a template inside a layout. The template may set $title.
     *
     * @param array<string, mixed> $data
     */
    public function render(string $template, array $data = [], string $layout = 'layout'): string
    {
        [$content, $title] = $this->capture($template, $data);

        return $this->capture($layout, ['title' => $title, 'content' => $content])[0];
    }

    /** @param array<string, mixed> $data */
    public function partial(string $name, array $data = []): string
    {
        return $this->capture('partials/' . $name, $data)[0];
    }

    /**
     * The underscored names keep template data from overwriting local variables.
     *
     * @param array<string, mixed> $__data
     * @return array{string, string} output and the title set by the template
     */
    private function capture(string $__template, array $__data): array
    {
        $view = $this;
        $__level = ob_get_level();
        extract([...$this->shared, ...$__data], EXTR_SKIP);

        ob_start();
        try {
            require $this->templateDir . '/' . $__template . '.php';

            return [(string) ob_get_clean(), $title ?? ''];
        } finally {
            // Only has something left to do when the template threw.
            while (ob_get_level() > $__level) {
                ob_end_clean();
            }
        }
    }
}
