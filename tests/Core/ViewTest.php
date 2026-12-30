<?php

declare(strict_types=1);

use App\Core\View;

/** Writes the given templates to a temporary directory, runs the callback and cleans up. */
$withTemplates = static function (array $templates, callable $callback): void {
    $dir = sys_get_temp_dir() . '/view-test-' . bin2hex(random_bytes(6));
    mkdir($dir . '/partials', 0700, true);
    try {
        foreach ($templates as $name => $source) {
            file_put_contents("$dir/$name.php", $source);
        }
        $callback(new View($dir));
    } finally {
        array_map(unlink(...), [...glob("$dir/*.php"), ...glob("$dir/partials/*.php")]);
        rmdir($dir . '/partials');
        rmdir($dir);
    }
};

return [
    'puts content and title of the template into the layout' => function () use ($withTemplates): void {
        $withTemplates([
            'page' => '<?php $title = "Title"; ?>Hello <?= e($name) ?>',
            'layout' => '[<?= $title ?>|<?= $content ?>]',
        ], function (View $view): void {
            assertSame('[Title|Hello &lt;b&gt;]', $view->render('page', ['name' => '<b>']));
        });
    },

    'uses an empty title when the template sets none' => function () use ($withTemplates): void {
        $withTemplates([
            'page' => 'x',
            'bare' => '[<?= $title ?>|<?= $content ?>]',
        ], function (View $view): void {
            assertSame('[|x]', $view->render('page', [], 'bare'));
        });
    },

    'renders partials with their own data' => function () use ($withTemplates): void {
        $withTemplates([
            'page' => '<?= $view->partial("item", ["label" => "inner"]) ?> <?= $label ?>',
            'partials/item' => '<?= $label ?>',
            'layout' => '<?= $content ?>',
        ], function (View $view): void {
            assertSame('inner outer', $view->render('page', ['label' => 'outer']));
        });
    },

    'template data cannot replace $view' => function () use ($withTemplates): void {
        $withTemplates([
            'partials/item' => '<?= get_class($view) ?>',
        ], function (View $view): void {
            assertSame(View::class, $view->partial('item', ['view' => 'other']));
        });
    },

    'discards output buffers when a template throws' => function () use ($withTemplates): void {
        $withTemplates([
            'page' => 'partial output <?php ob_start(); throw new DomainException("broken");',
            'layout' => '<?= $content ?>',
        ], function (View $view): void {
            $level = ob_get_level();
            assertThrows(DomainException::class, fn () => $view->render('page'));
            assertSame($level, ob_get_level());
        });
    },
];
