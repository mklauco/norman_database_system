<?php

declare(strict_types=1);

namespace App\Services\Backend;

use Illuminate\Routing\Route as LaravelRoute;
use Illuminate\Support\Facades\Route;
use League\CommonMark\GithubFlavoredMarkdownConverter;

class ManualPages
{
    /**
     * Backend pages a manual can be linked to, sorted by address.
     *
     * @return list<array{name: string, uri: string, url: string|null}>
     */
    public function all(): array
    {
        $pages = [];

        foreach (Route::getRoutes()->getRoutes() as $route) {
            $name = $route->getName();

            if ($name === null || ! $this->isLinkable($route, $name)) {
                continue;
            }

            $pages[$name] = [
                'name' => $name,
                'uri' => '/'.$route->uri(),
                'url' => $route->parameterNames() === [] ? url($route->uri()) : null,
            ];
        }

        $pages = array_values($pages);
        usort($pages, fn (array $a, array $b): int => [$a['uri'], $a['name']] <=> [$b['uri'], $b['name']]);

        return $pages;
    }

    public function exists(string $name): bool
    {
        foreach ($this->all() as $page) {
            if ($page['name'] === $name) {
                return true;
            }
        }

        return false;
    }

    /**
     * The pages for the given route names, in the given order; a name that no longer exists is shown by its name only.
     *
     * @param  list<string>  $names
     * @return list<array{name: string, uri: string, url: string|null}>
     */
    public function resolve(array $names): array
    {
        $byName = [];
        foreach ($this->all() as $page) {
            $byName[$page['name']] = $page;
        }

        return array_map(
            fn (string $name): array => $byName[$name] ?? ['name' => $name, 'uri' => $name, 'url' => null],
            $names
        );
    }

    public function render(string $markdown): string
    {
        $converter = new GithubFlavoredMarkdownConverter([
            'html_input' => 'escape',
            'allow_unsafe_links' => false,
        ]);

        return (string) $converter->convert($markdown);
    }

    private function isLinkable(LaravelRoute $route, string $name): bool
    {
        if (! in_array('GET', $route->methods(), true)) {
            return false;
        }

        $uri = $route->uri();

        if (! str_starts_with($uri, 'backend/') || str_starts_with($uri, 'backend/manuals')) {
            return false;
        }

        return ! (str_ends_with($name, '.download')
            || str_contains($name, '.export')
            || str_ends_with($name, '.preview'));
    }
}
