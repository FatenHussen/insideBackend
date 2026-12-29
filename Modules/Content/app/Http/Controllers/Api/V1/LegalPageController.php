<?php

namespace Modules\Content\Http\Controllers\Api\V1;

use App\Shared\Contracts\AuditRecorder;
use App\Shared\Http\ApiResponse;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Modules\Content\Domain\Exceptions\LegalPageException;
use Modules\Content\Http\Resources\LegalPageResource;
use Modules\Content\Infrastructure\Persistence\Models\LegalPage;
use Modules\Identity\Infrastructure\Persistence\Models\StaffUser;

/**
 * «الشروط والخصوصية» (Figma 1:7444) and the /terms and /privacy web pages:
 * the dashboard writes a version as a draft and publishes it; the app and
 * the web read the newest published version.
 */
final class LegalPageController extends Controller
{
    public function __construct(private AuditRecorder $audit) {}

    public function publicShow(Request $request, string $type): JsonResponse
    {
        $page = LegalPage::current($type);
        abort_if($page === null, 404);

        return ApiResponse::success($request, ['document' => (new LegalPageResource($page))->resolve($request)]);
    }

    /** The web page at /terms or /privacy, in Arabic with English below when written. */
    public function web(string $type): View
    {
        $page = LegalPage::current($type);
        abort_if($page === null, 404);

        return view('content::legal-page', ['page' => $page]);
    }

    public function adminIndex(Request $request): JsonResponse
    {
        $filters = $request->validate(['type' => ['sometimes', Rule::in(LegalPage::TYPES)]]);
        $pages = LegalPage::query()
            ->when($filters['type'] ?? null, fn ($query, $type) => $query->where('type', $type))
            ->orderBy('type')->orderByDesc('created_at')->get();

        return ApiResponse::success($request, [
            'items' => $pages->map(fn (LegalPage $page): array => (new LegalPageResource($page))->forStaff()->resolve($request))->values()->all(),
            'current' => collect(LegalPage::TYPES)->mapWithKeys(fn (string $type): array => [$type => LegalPage::current($type)?->id])->all(),
        ]);
    }

    public function show(Request $request, LegalPage $page): JsonResponse
    {
        return ApiResponse::success($request, ['document' => (new LegalPageResource($page))->forStaff()->resolve($request)]);
    }

    public function store(Request $request): JsonResponse
    {
        $staff = $this->staff($request);
        $data = $request->validate($this->rules(null));

        $page = DB::transaction(function () use ($staff, $data): LegalPage {
            $page = new LegalPage;
            $page->forceFill($data + ['created_by' => $staff->id])->save();
            $this->audit->record('content.legal_page_created', $staff, 'legal_page', $page->id, [], [], $page->auditSnapshot());

            return $page;
        });

        return ApiResponse::success($request, ['document' => (new LegalPageResource($page->refresh()))->forStaff()->resolve($request)], 201);
    }

    public function update(Request $request, LegalPage $page): JsonResponse
    {
        $staff = $this->staff($request);
        $data = $request->validate($this->rules($page));

        $updated = DB::transaction(function () use ($staff, $page, $data): LegalPage {
            $locked = $this->lockDraft($page);
            $before = $locked->auditSnapshot();
            $locked->forceFill($data + ['updated_by' => $staff->id])->save();
            $this->audit->record('content.legal_page_updated', $staff, 'legal_page', $locked->id, [], $before, $locked->auditSnapshot());

            return $locked;
        });

        return ApiResponse::success($request, ['document' => (new LegalPageResource($updated))->forStaff()->resolve($request)]);
    }

    public function publish(Request $request, LegalPage $page): JsonResponse
    {
        $staff = $this->staff($request);

        $published = DB::transaction(function () use ($staff, $page): LegalPage {
            $locked = $this->lockDraft($page);
            $before = $locked->auditSnapshot();
            $locked->forceFill(['published_at' => CarbonImmutable::now(), 'published_by' => $staff->id])->save();
            $this->audit->record('content.legal_page_published', $staff, 'legal_page', $locked->id, [], $before, $locked->auditSnapshot());

            return $locked;
        });

        return ApiResponse::success($request, ['document' => (new LegalPageResource($published))->forStaff()->resolve($request)]);
    }

    public function destroy(Request $request, LegalPage $page): JsonResponse
    {
        $staff = $this->staff($request);
        DB::transaction(function () use ($staff, $page): void {
            $locked = $this->lockDraft($page);
            $before = $locked->auditSnapshot();
            $locked->delete();
            $this->audit->record('content.legal_page_deleted', $staff, 'legal_page', $locked->id, [], $before, []);
        });

        return ApiResponse::success($request, ['deleted' => true]);
    }

    /** @throws LegalPageException */
    private function lockDraft(LegalPage $page): LegalPage
    {
        $locked = LegalPage::query()->whereKey($page->id)->lockForUpdate()->firstOrFail();
        if ($locked->isPublished()) {
            throw LegalPageException::alreadyPublished();
        }

        return $locked;
    }

    /** @return array<string, list<mixed>> */
    private function rules(?LegalPage $page): array
    {
        $required = $page === null ? 'required' : 'sometimes';
        $type = $page === null ? request()->input('type') : $page->type;

        return [
            'type' => $page === null ? ['required', Rule::in(LegalPage::TYPES)] : ['prohibited'],
            'version' => [$required, 'string', 'max:40', 'regex:/^[A-Za-z0-9._-]+$/',
                Rule::unique('content_legal_pages', 'version')->where('type', $type)->ignore($page?->id)],
            'title_ar' => [$required, 'string', 'min:2', 'max:200'],
            'title_en' => ['sometimes', 'nullable', 'string', 'max:200'],
            'body_ar' => [$required, 'string', 'min:20', 'max:100000'],
            'body_en' => ['sometimes', 'nullable', 'string', 'max:100000'],
        ];
    }

    private function staff(Request $request): StaffUser
    {
        $staff = $request->user('staff');
        abort_unless($staff instanceof StaffUser, 401);

        return $staff;
    }
}
