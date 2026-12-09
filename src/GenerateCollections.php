<?php

declare(strict_types=1);

namespace Worxstream\ApiTester;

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
            $examples = [];
            $disabled = false;

            if (str_contains($action, '@')) {
                [$controller, $method] = explode('@', $action, 2);

                if (method_exists($controller, $method)) {
                    $doc = (new ReflectionMethod($controller, $method))->getDocComment() ?: '';
                    $doc = preg_replace('/^\h*\*\h?/m', '', $doc);

                    $metadata = preg_split('/^Example\b/im', $doc, 2)[0];
                    if (preg_match('/^\h*@?(?:hide|hidden|api-tester[- ](?:hide|hidden))\h*$/im', $metadata)) {
                        continue;
                    }

                    $disabled = preg_match('/^\h*@?(?:disabled|locked|api-tester[- ](?:disabled|locked))\h*$/im', $metadata) === 1;
                    preg_match_all('/^Example([^\n]*?):\h*(?:(?!\{)[^\n]*\R\h*)?(\{[^\n]*\}\h*$|\{\R.*?^\h*\})/ims', $doc, $matches, PREG_SET_ORDER);
                    foreach ($matches as $match) {
                        $candidate = preg_replace('~"(?:[^"\\\\]|\\\\.)*"(*SKIP)(*F)|//[^\n]*~', '', $match[2]);
                        $candidate = preg_replace('/:\h*(\{\{(?:company_id|user_id)\}\})/', ': "$1"', $candidate);
                        $decoded = json_decode($candidate);

                        if ($decoded instanceof \stdClass) {
                            $label = trim($match[1]) ?: 'Example';
                            if (preg_match('/^Example\h+\d+:\h*(.*?):?\h*$/i', strtok($match[0], "\n"), $title) && $title[1] !== '') {
                                $label = trim($title[1], " \t:");
                            }
                            $examples[] = [
                                'label' => $label,
                                'payload' => json_encode($decoded, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR),
                            ];
                        }
                    }
                }
            }

            foreach ($methods as $method) {
                $endpoints[$method.' '.$path] = [
                    'method' => $method,
                    'path' => $path,
                    'name' => $route->getName(),
                    'example' => $examples[0]['payload'] ?? '{}',
                    'examples' => $examples,
                    'disabled' => $disabled,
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
}
