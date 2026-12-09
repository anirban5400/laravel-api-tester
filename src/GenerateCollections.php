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
            $example = '{}';

            if (str_contains($action, '@')) {
                [$controller, $method] = explode('@', $action, 2);

                if (method_exists($controller, $method)) {
                    $doc = (new ReflectionMethod($controller, $method))->getDocComment() ?: '';
                    $doc = preg_replace('/^\h*\*\h?/m', '', $doc);

                    if (preg_match('/^Example[^\n]*:\s*(\{.*?^\}|\{[^\n]*\})/ms', $doc, $matches)
                        && json_decode($matches[1]) instanceof \stdClass) {
                        $example = $matches[1];
                    }
                }
            }

            foreach ($methods as $method) {
                $endpoints[$method.' '.$path] = [
                    'method' => $method,
                    'path' => $path,
                    'name' => $route->getName(),
                    'example' => $example,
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
