<?php

namespace Modules\Organizations\Application\Services;

use App\Shared\Contracts\AuditRecorder;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Validation\Rule;
use Modules\Identity\Infrastructure\Persistence\Models\StaffUser;
use Modules\Organizations\Domain\Exceptions\CapabilityException;
use Modules\Organizations\Infrastructure\Persistence\Models\DocumentRequirement;

/**
 * The per-type document lists staff manage from the dashboard: the office
 * verification documents (Figma 1:1497, 1:19840) and, behind the investments gate,
 * the developer and investment-company evidence (FR-INV-01 AC-2).
 *
 * Code and type never change once created, so documents already uploaded
 * against a requirement keep their meaning; a requirement is retired by
 * deactivating it.
 */
final class DocumentRequirementRegistry
{
    public function __construct(private AuditRecorder $audit) {}

    /**
     * @param  list<string>  $types
     * @return list<array<string, mixed>>
     */
    public function list(array $types, ?string $type = null): array
    {
        return DocumentRequirement::query()->whereIn('organization_type', $types)
            ->when($type !== null, fn ($query) => $query->where('organization_type', $type))
            ->orderBy('organization_type')->orderBy('display_order')->orderBy('code')->get()
            ->map(fn (DocumentRequirement $requirement): array => $this->payload($requirement))->values()->all();
    }

    /**
     * @param  list<string>  $types
     * @return array<string, mixed>
     */
    public function creationRules(array $types): array
    {
        return [
            'organization_type' => [count($types) === 1 ? 'sometimes' : 'required', Rule::in($types)],
            'code' => ['required', 'string', 'max:80', 'regex:/^[a-z0-9_-]+$/'],
            'name_ar' => ['required', 'string', 'max:160'],
            'name_en' => ['required', 'string', 'max:160'],
            'is_required' => ['sometimes', 'boolean'],
            'display_order' => ['sometimes', 'integer', 'min:0', 'max:100000'],
        ];
    }

    /** @return array<string, mixed> */
    public function updateRules(): array
    {
        return [
            'name_ar' => ['sometimes', 'string', 'max:160'],
            'name_en' => ['sometimes', 'string', 'max:160'],
            'is_required' => ['sometimes', 'boolean'],
            'is_active' => ['sometimes', 'boolean'],
            'display_order' => ['sometimes', 'integer', 'min:0', 'max:100000'],
            'code' => ['prohibited'],
            'organization_type' => ['prohibited'],
        ];
    }

    /**
     * A new requirement without an explicit position goes after the type's
     * current list.
     *
     * @param  array{organization_type: string, code: string, name_ar: string, name_en: string, is_required?: bool, display_order?: int}  $data
     */
    public function create(StaffUser $staff, array $data): DocumentRequirement
    {
        $data['display_order'] ??= (int) DocumentRequirement::query()->where('organization_type', $data['organization_type'])->max('display_order') + 10;

        try {
            $requirement = DocumentRequirement::query()->create($data + ['is_required' => true, 'is_active' => true]);
        } catch (UniqueConstraintViolationException) {
            throw CapabilityException::requirementExists();
        }
        $this->audit->record('organization.document_requirement_created', $staff, 'organization_document_requirement', $requirement->id, [], [], $this->payload($requirement));

        return $requirement;
    }

    /** @param  array<string, mixed>  $data */
    public function update(StaffUser $staff, DocumentRequirement $requirement, array $data): DocumentRequirement
    {
        $before = $this->payload($requirement);
        $requirement->fill($data)->save();
        $this->audit->record('organization.document_requirement_updated', $staff, 'organization_document_requirement', $requirement->id, [], $before, $this->payload($requirement));

        return $requirement;
    }

    /** @return array{id: string, organization_type: string, code: string, name: array{ar: string, en: string}, is_required: bool, is_active: bool, display_order: int} */
    public function payload(DocumentRequirement $requirement): array
    {
        return [
            'id' => $requirement->id,
            'organization_type' => $requirement->organization_type,
            'code' => $requirement->code,
            'name' => ['ar' => $requirement->name_ar, 'en' => $requirement->name_en],
            'is_required' => $requirement->is_required,
            'is_active' => $requirement->is_active,
            'display_order' => (int) $requirement->display_order,
        ];
    }
}
