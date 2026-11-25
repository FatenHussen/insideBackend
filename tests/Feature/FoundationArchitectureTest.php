<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Artisan;
use PHPUnit\Framework\Attributes\Group;
use Tests\TestCase;

#[Group('foundation')]
class FoundationArchitectureTest extends TestCase
{
    public function test_registry_declares_all_eighteen_modules_with_unique_identifiers(): void
    {
        $registry = config('inside.module_registry');

        $this->assertCount(18, $registry);
        $this->assertSame(
            array_map(fn (int $number): string => sprintf('M%02d', $number), range(1, 18)),
            array_column(array_values($registry), 'id'),
        );
    }

    public function test_planned_synchronous_dependencies_reference_registered_modules_and_have_no_cycles(): void
    {
        $remaining = config('inside.module_registry');
        $resolved = [];

        foreach ($remaining as $module => $definition) {
            foreach ($definition['requires'] as $dependency) {
                $this->assertArrayHasKey($dependency, $remaining, "$module requires an unregistered module");
                $this->assertNotSame($module, $dependency);
            }
        }

        while ($remaining !== []) {
            $before = count($remaining);

            foreach ($remaining as $module => $definition) {
                if (array_diff($definition['requires'], $resolved) === []) {
                    $resolved[] = $module;
                    unset($remaining[$module]);
                }
            }

            $this->assertLessThan($before, count($remaining), 'Circular module dependencies: '.implode(', ', array_keys($remaining)));
        }
    }

    public function test_generator_plans_only_backend_files_without_writing_a_probe_module(): void
    {
        $probePath = base_path('Modules/ArchitectureProbe');
        $this->assertDirectoryDoesNotExist($probePath);

        $exitCode = Artisan::call('module:make', [
            'name' => ['ArchitectureProbe'],
            '--api' => true,
            '--dry-run' => true,
            '--json' => true,
            '--no-interaction' => true,
        ]);
        $plan = json_decode(Artisan::output(), true, flags: JSON_THROW_ON_ERROR);

        $this->assertSame(0, $exitCode);
        $this->assertSame([], $plan['errors']);
        $this->assertCount(5, $plan['files']);
        $this->assertDirectoryDoesNotExist($probePath);

        foreach ($plan['files'] as $file) {
            $this->assertContains(pathinfo($file['path'], PATHINFO_EXTENSION), ['php', 'json']);
            $this->assertStringNotContainsString('/resources/', $file['path']);
            $this->assertStringNotContainsString('/Http/Controllers/', $file['path']);
        }
    }
}
