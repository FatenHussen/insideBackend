<?php

namespace Tests\Feature;

use Illuminate\Routing\Route;
use Illuminate\Support\Facades\Route as Router;
use PHPUnit\Framework\Attributes\Group;
use Tests\TestCase;

/**
 * docs/openapi.yaml is the route-level index the dashboard and mobile teams
 * work from. Nothing generates it, so without this check it drifts every time
 * a route is added. These tests make the router and the index agree exactly:
 * every /api/v1 operation is documented, no documented operation is missing
 * from the router, and every operationId names the route it documents.
 *
 * The spec is read without a YAML library: path keys sit at two-space
 * indentation and HTTP methods at four, which is all this check relies on.
 */
#[Group('foundation')]
class OpenApiCoverageTest extends TestCase
{
    private const SPEC = 'docs/openapi.yaml';

    private const METHODS = ['get', 'post', 'put', 'patch', 'delete'];

    public function test_every_api_route_is_documented(): void
    {
        $missing = array_keys(array_diff_key($this->routedOperations(), $this->documentedOperations()));
        sort($missing);

        $this->assertSame([], $missing, sprintf(
            "These routes are missing from %s:\n  %s\n\nPaste these entries at the end of `paths:` (just above `components:`), "
            ."then check x-requirements against the SRS:\n\n%s",
            self::SPEC,
            implode("\n  ", $missing),
            $this->stubsFor($missing),
        ));
    }

    /**
     * A path declared twice is a duplicate YAML key: strict parsers and code
     * generators reject the whole file, and lenient ones keep only one block.
     */
    public function test_each_path_is_declared_once(): void
    {
        preg_match_all('~^  (/\S+):\s*$~m', (string) file_get_contents(base_path(self::SPEC)), $matches);
        $duplicates = array_keys(array_filter(array_count_values($matches[1]), fn (int $count): bool => $count > 1));

        $this->assertSame([], $duplicates, sprintf(
            "%s declares these paths more than once. Merge their operations under one key:\n  %s",
            self::SPEC,
            implode("\n  ", $duplicates),
        ));
    }

    public function test_every_documented_operation_exists(): void
    {
        $stale = array_keys(array_diff_key($this->documentedOperations(), $this->routedOperations()));
        sort($stale);

        $this->assertSame([], $stale, sprintf(
            "%s documents operations the router does not register. Remove or correct them:\n  %s",
            self::SPEC,
            implode("\n  ", $stale),
        ));
    }

    public function test_operation_ids_match_route_names(): void
    {
        $routed = $this->routedOperations();
        $mismatched = [];

        foreach ($this->documentedOperations() as $operation => $operationId) {
            $routeName = $routed[$operation] ?? null;
            if ($operationId !== null && $routeName !== null && $operationId !== $routeName) {
                $mismatched[] = "{$operation}: operationId {$operationId}, route name {$routeName}";
            }
        }

        $this->assertSame([], $mismatched, 'operationId values in '.self::SPEC." must equal the route names:\n  ".implode("\n  ", $mismatched));
    }

    /**
     * Ready-to-paste index entries for undocumented operations, derived from
     * the route itself and from the conventions existing entries already use.
     *
     * @param  list<string>  $operations
     */
    private function stubsFor(array $operations): string
    {
        $conventions = $this->specConventions();
        $byPath = [];

        foreach ($operations as $operation) {
            [$method, $path] = explode(' ', $operation, 2);
            $route = $this->routeFor($method, substr($path, 1));
            if ($route === null) {
                continue;
            }

            preg_match('~^Modules\\\\([A-Za-z]+)\\\\~', $route->getActionName(), $module);
            $tag = $module[1] ?? 'Foundation';
            $security = '[]';
            $permissions = [];
            $gate = null;
            foreach ($route->gatherMiddleware() as $middleware) {
                $middleware = (string) $middleware;
                if ($middleware === 'staff.auth' || str_contains($middleware, 'StaffTokenAuthenticated')) {
                    $security = '[{StaffBearer: []}]';
                } elseif ($middleware === 'auth:sanctum') {
                    $security = '[{CustomerBearer: []}]';
                } elseif (preg_match('~^permission:([^,]+)~', $middleware, $match) === 1) {
                    $permissions[] = $match[1];
                } elseif (preg_match('~^feature:([a-z_]+)~', $middleware, $match) === 1) {
                    $gate = $match[1];
                }
            }

            $lines = [
                '    '.strtolower($method).':',
                '      operationId: '.$route->getName(),
                '      summary: '.ucfirst(str_replace(['.', '-'], ' ', substr((string) $route->getName(), strlen('api.v1.')))),
                '      tags: ['.$tag.']',
                '      security: '.$security,
                '      x-requirements: '.($conventions['requirements'][$tag] ?? '[TODO: FR ids]'),
                '      x-delivery-phase: '.($gate === null ? 'D1' : ($conventions['gates'][$gate] ?? '"TODO (gate inside.features.'.$gate.')"')),
                '      x-required-permissions: ['.implode(', ', $permissions).']',
            ];
            if (preg_match_all('~\{([A-Za-z]+)\}~', $path, $parameters) > 0) {
                $lines[] = '      parameters:';
                foreach ($parameters[1] as $parameter) {
                    $constraint = $route->wheres[$parameter] ?? null;
                    $schema = $constraint === null || str_contains($constraint, '[\da-fA-F]{8}')
                        ? '{type: string, format: uuid}'
                        : "{type: string, pattern: '^".$constraint."$'}";
                    $lines[] = '        - {name: '.$parameter.', in: path, required: true, schema: '.$schema.'}';
                }
            }
            $lines[] = "      responses: {'200': {description: Success envelope},"
                .($gate === null ? '' : " '404': {description: Not found or phase gate closed},")
                ." default: {\$ref: '#/components/responses/ApiError'}}";
            $byPath[$path][] = implode("\n", $lines);
        }

        $stubs = '';
        foreach ($byPath as $path => $entries) {
            $stubs .= '  '.$path.":\n".implode("\n", $entries)."\n";
        }

        return $stubs;
    }

    private function routeFor(string $method, string $uri): ?Route
    {
        foreach (Router::getRoutes()->getRoutes() as $route) {
            if ($route->uri() === $uri && in_array($method, $route->methods(), true)) {
                return $route;
            }
        }

        return null;
    }

    /**
     * The requirement ids most used per tag, and the phase label already used
     * for each feature gate, so new entries follow the existing conventions.
     *
     * @return array{requirements: array<string, string>, gates: array<string, string>}
     */
    private function specConventions(): array
    {
        $spec = (string) file_get_contents(base_path(self::SPEC));
        $requirementCounts = [];
        $gates = [];
        $tag = null;

        foreach (preg_split('/\R/u', $spec) ?: [] as $line) {
            if (preg_match('~^      tags: \[([A-Za-z]+)\]~', $line, $match) === 1) {
                $tag = $match[1];
            } elseif ($tag !== null && preg_match('~^      x-requirements: (\[.*\])\s*$~', $line, $match) === 1) {
                $requirementCounts[$tag][$match[1]] = ($requirementCounts[$tag][$match[1]] ?? 0) + 1;
            } elseif (preg_match('~^      x-delivery-phase: (".*gate inside\.features\.([a-z_]+)\)")\s*$~', $line, $match) === 1) {
                $gates[$match[2]] = $match[1];
            }
        }

        $requirements = [];
        foreach ($requirementCounts as $tagName => $counts) {
            arsort($counts);
            $requirements[$tagName] = (string) array_key_first($counts);
        }

        return ['requirements' => $requirements, 'gates' => $gates];
    }

    /**
     * "METHOD /api/v1/path" => route name (null when unnamed).
     *
     * @return array<string, string|null>
     */
    private function routedOperations(): array
    {
        $operations = [];

        foreach (Router::getRoutes()->getRoutes() as $route) {
            $uri = $route->uri();
            if (! str_starts_with($uri, 'api/v1/')) {
                continue;
            }
            foreach ($route->methods() as $method) {
                if (in_array(strtolower($method), self::METHODS, true)) {
                    $operations[$method.' /'.$uri] = $route->getName();
                }
            }
        }

        return $operations;
    }

    /**
     * "METHOD /api/v1/path" => operationId (null for older entries without one).
     *
     * @return array<string, string|null>
     */
    private function documentedOperations(): array
    {
        $spec = file_get_contents(base_path(self::SPEC));
        $this->assertIsString($spec, self::SPEC.' must be readable.');

        $operations = [];
        $path = null;
        $method = null;

        foreach (preg_split('/\R/u', $spec) ?: [] as $line) {
            if (preg_match('~^  (/api/v1/\S+):\s*$~', $line, $match) === 1) {
                [$path, $method] = [$match[1], null];
            } elseif (preg_match('~^\S~', $line) === 1) {
                // A new top-level key (components, tags, ...) ends the paths section.
                [$path, $method] = [null, null];
            } elseif ($path !== null && preg_match('~^    ('.implode('|', self::METHODS).'):\s*$~', $line, $match) === 1) {
                $method = strtoupper($match[1]);
                $operations[$method.' '.$path] = null;
            } elseif ($path !== null && $method !== null && preg_match('~^      operationId:\s*(\S+)\s*$~', $line, $match) === 1) {
                $operations[$method.' '.$path] = $match[1];
            }
        }

        $this->assertNotSame([], $operations, 'No operations were read from '.self::SPEC.'; has its layout changed?');

        return $operations;
    }
}
