<?php

namespace Tests\Feature\Security;

use Illuminate\Support\Facades\Route;
use Tests\TestCase;

class ApiDocsTest extends TestCase
{
    public function test_openapi_documents_exactly_the_api_routes(): void
    {
        $spec = json_decode(file_get_contents(base_path('docs/api/openapi.json')), true, flags: JSON_THROW_ON_ERROR);

        $documented = [];
        foreach ($spec['paths'] as $path => $operations) {
            foreach (array_keys(array_diff_key($operations, ['parameters' => true])) as $method) {
                $documented[] = strtoupper($method)." api/v1{$path}";
            }
        }

        $routes = [];
        foreach (Route::getRoutes() as $route) {
            if (str_starts_with($route->uri(), 'api/v1/')) {
                foreach (array_diff($route->methods(), ['HEAD']) as $method) {
                    $routes[] = "{$method} {$route->uri()}";
                }
            }
        }

        $this->assertEqualsCanonicalizing($routes, $documented);
    }
}
