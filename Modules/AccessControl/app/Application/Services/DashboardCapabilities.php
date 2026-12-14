<?php

namespace Modules\AccessControl\Application\Services;

use Modules\AccessControl\Application\DashboardCatalog;
use Modules\Identity\Infrastructure\Persistence\Models\StaffUser;

/**
 * Resolves the dashboard surface a staff member may use from their effective
 * permissions. The dashboard is shared by every role; this projection is what
 * makes one dashboard render differently per granted permission set.
 */
final class DashboardCapabilities
{
    /**
     * A section is visible when the actor holds at least one of its view
     * permissions. An action is enabled only when the actor holds every
     * permission the action requires.
     *
     * @return array{
     *     sections: list<array{key: string, label: string, module: string, actions: array<string, bool>}>,
     *     permissions: list<string>,
     *     roles: list<string>
     * }
     */
    public function for(StaffUser $staff): array
    {
        $granted = $staff->getAllPermissions()->pluck('name')->all();
        $sections = [];

        foreach (DashboardCatalog::sections() as $key => $section) {
            // A section of a delivery phase that is still closed stays hidden.
            if (isset($section['feature']) && ! config('inside.features.'.$section['feature'])) {
                continue;
            }
            if (! $this->holdsAny($granted, $section['view'])) {
                continue;
            }

            $actions = [];

            foreach ($section['actions'] as $action => $required) {
                $actions[$action] = $this->holdsAll($granted, $required);
            }

            $sections[] = [
                'key' => $key,
                'label' => $section['label'],
                'module' => $section['module'],
                'actions' => $actions,
            ];
        }

        sort($granted);

        return [
            'sections' => $sections,
            'permissions' => $granted,
            'roles' => $staff->getRoleNames()->sort()->values()->all(),
        ];
    }

    /**
     * @param  list<string>  $granted
     * @param  list<string>  $required
     */
    private function holdsAny(array $granted, array $required): bool
    {
        return array_intersect($required, $granted) !== [];
    }

    /**
     * @param  list<string>  $granted
     * @param  list<string>  $required
     */
    private function holdsAll(array $granted, array $required): bool
    {
        return array_diff($required, $granted) === [];
    }
}
