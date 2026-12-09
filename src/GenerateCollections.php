<?php

declare(strict_types=1);

namespace Anirban5400\LaravelApiTester;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Route;
use ReflectionMethod;

final class GenerateCollections extends Command
{
    protected $signature = 'api-tester:generate';

    protected $description = 'Generate the private API Tester collection from registered API routes';

    public const FILE = 'app/private/api-tester/endpoints.json';

    public const METHODS = ['GET', 'POST', 'PUT', 'PATCH', 'DELETE'];

    public function handle(): int
    {
        $endpoints = [];

        foreach (Route::getRoutes() as $route) {
            $path = '/'.$route->uri();
            $methods = array_intersect(self::METHODS, $route->methods());

            if (($path !== '/api' && ! str_starts_with($path, '/api/')) || $methods === [] || $route->getDomain() !== null) {
                continue;
            }

            $action = $route->getActionName();
            $reflection = null;
            if (str_contains($action, '@')) {
                [$controller, $method] = explode('@', $action, 2);
                if (method_exists($controller, $method)) {
                    $reflection = new ReflectionMethod($controller, $method);
                }
            }

            $doc = $reflection?->getDocComment() ?: '';
            $doc = $this->routeDocumentation($doc, $route->getName());
            if (preg_match('/^\h*@?(?:hide|hidden|api-tester[- ](?:hide|hidden))\h*$/im', $doc)) {
                continue;
            }

            $disabled = preg_match('/^\h*@?(?:disabled|locked|api-tester[- ](?:disabled|locked))\h*$/im', $doc) === 1;
            [$examples, $invalid] = $disabled ? [[], false] : $this->examples($doc);
            $file = $reflection?->getFileName();
            $problem = null;

            if (! $disabled && is_string($file) && str_starts_with($file, base_path().DIRECTORY_SEPARATOR)
                && ! str_starts_with($file, base_path('vendor').DIRECTORY_SEPARATOR)) {
                $problem = match (true) {
                    $invalid => 'An example is invalid or incomplete JSON.',
                    $examples !== [] => null,
                    $doc === '' => 'Controller method has no PHPDoc.',
                    default => 'PHPDoc has no example for this route.',
                };
            }

            foreach ($methods as $method) {
                $endpoints[$method.' '.$path] = [
                    'method' => $method,
                    'path' => $path,
                    'name' => $route->getName(),
                    'example' => $examples[0]['payload'] ?? '{}',
                    'examples' => $examples,
                    'disabled' => $disabled,
                    'example_problem' => $problem === null ? null : [
                        'action' => $action,
                        'reason' => $problem,
                    ],
                ];
            }
        }

        ksort($endpoints);
        $file = storage_path(self::FILE);
        File::ensureDirectoryExists(dirname($file), 0700);
        File::replace($file, json_encode($endpoints, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR)."\n", 0600);

        $this->info(count($endpoints).' endpoints saved to '.$file);

        return self::SUCCESS;
    }

    private function routeDocumentation(string $doc, ?string $routeName): string
    {
        $doc = preg_replace('~^/\*\*\s*|\s*\*/$~', '', $doc);
        $doc = preg_replace('/^\h*\*\h?/m', '', $doc);
        $sections = preg_split('/^\h*@api-tester-route\h+([^\r\n]+)\R/m', $doc, -1, PREG_SPLIT_DELIM_CAPTURE);
        $common = array_shift($sections);

        for ($index = 0; $index < count($sections); $index += 2) {
            if (in_array($routeName, preg_split('/\s+/', trim($sections[$index])), true)) {
                return $common."\n".$sections[$index + 1];
            }
        }

        return $common;
    }

    private function examples(string $doc): array
    {
        $blocks = preg_split('/^\h*Example\b([^\r\n:]*):\h*/im', $doc, -1, PREG_SPLIT_DELIM_CAPTURE);
        $examples = [];
        $invalid = false;

        for ($index = 1; $index < count($blocks); $index += 2) {
            $label = trim($blocks[$index]);
            $block = ltrim($blocks[$index + 1]);
            if (! str_starts_with($block, '{')) {
                $newline = strpos($block, "\n");
                if ($newline !== false) {
                    $label = trim(substr($block, 0, $newline), " \t\r:");
                    $block = ltrim(substr($block, $newline + 1));
                }
            }

            $note = null;
            $candidate = preg_replace_callback(<<<'REGEX'
~"(?:[^"\\]|\\.)*"(*SKIP)(*F)|//[^\r\n]*|\{\{(?:company_id|user_id)\}\}~
REGEX, static function (array $match) use (&$note): string {
                if (str_starts_with($match[0], '//')) {
                    if ($note === null && preg_match('/^\/\/\h*Note:\h*(.+)$/i', $match[0], $parts)) {
                        $note = trim($parts[1]);
                    }

                    return '';
                }

                return '"'.$match[0].'"';
            }, $block);

            preg_match(<<<'REGEX'
~^(?<object>\{(?:[^{}"]++|"(?:[^"\\]|\\.)*"|(?&object))*\})~
REGEX, $candidate, $match);
            $decoded = json_decode($match[0] ?? '');

            if (! $decoded instanceof \stdClass) {
                $invalid = true;

                continue;
            }

            $examples[] = [
                'label' => $label !== '' ? $label : 'Example',
                'payload' => json_encode($decoded, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR),
                'note' => $note,
            ];
        }

        return [$examples, $invalid];
    }
}
