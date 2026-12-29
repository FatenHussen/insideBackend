<?php

namespace Modules\Content\Http\Controllers\Api\V1;

use App\Shared\Contracts\AuditRecorder;
use App\Shared\Http\ApiResponse;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\DB;
use Modules\Content\Http\Resources\FaqResource;
use Modules\Content\Infrastructure\Persistence\Models\Faq;
use Modules\Identity\Infrastructure\Persistence\Models\StaffUser;

/**
 * «أسئلة شائعة» and «ابحث بالأسئلة الشائعة» on «المساعدة والدعم» (Figma
 * 1:7327): written in the dashboard, read and searched in the app.
 */
final class FaqController extends Controller
{
    public function __construct(private AuditRecorder $audit) {}

    /** Active questions in display order; `q` searches questions and answers in both languages. */
    public function publicIndex(Request $request): JsonResponse
    {
        $filters = $request->validate(['q' => ['sometimes', 'nullable', 'string', 'max:100']]);
        $faqs = $this->search(Faq::query()->where('is_active', true), $filters['q'] ?? null)
            ->orderBy('display_order')->orderBy('created_at')->orderBy('id')->limit(100)->get();

        return ApiResponse::success($request, ['items' => FaqResource::collection($faqs)->resolve($request)]);
    }

    public function adminIndex(Request $request): JsonResponse
    {
        $filters = $request->validate([
            'q' => ['sometimes', 'nullable', 'string', 'max:100'],
            'is_active' => ['sometimes', 'boolean'],
        ]);
        $faqs = $this->search(Faq::query(), $filters['q'] ?? null)
            ->when(array_key_exists('is_active', $filters), fn (Builder $query) => $query->where('is_active', (bool) $filters['is_active']))
            ->orderBy('display_order')->orderBy('created_at')->orderBy('id')->get();

        return ApiResponse::success($request, [
            'items' => $faqs->map(fn (Faq $faq): array => (new FaqResource($faq))->forStaff()->resolve($request))->values()->all(),
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $staff = $this->staff($request);
        $data = $request->validate($this->rules(true));

        $faq = DB::transaction(function () use ($staff, $data): Faq {
            $faq = new Faq;
            $faq->forceFill($data + ['display_order' => 0, 'is_active' => true, 'created_by' => $staff->id])->save();
            $this->audit->record('content.faq_created', $staff, 'faq', $faq->id, [], [], $faq->auditSnapshot());

            return $faq;
        });

        return ApiResponse::success($request, ['faq' => (new FaqResource($faq->refresh()))->forStaff()->resolve($request)], 201);
    }

    public function update(Request $request, Faq $faq): JsonResponse
    {
        $staff = $this->staff($request);
        $data = $request->validate($this->rules(false));

        $updated = DB::transaction(function () use ($staff, $faq, $data): Faq {
            $locked = Faq::query()->whereKey($faq->id)->lockForUpdate()->firstOrFail();
            $before = $locked->auditSnapshot();
            $locked->forceFill($data + ['updated_by' => $staff->id])->save();
            $this->audit->record('content.faq_updated', $staff, 'faq', $locked->id, [], $before, $locked->auditSnapshot());

            return $locked;
        });

        return ApiResponse::success($request, ['faq' => (new FaqResource($updated))->forStaff()->resolve($request)]);
    }

    public function destroy(Request $request, Faq $faq): JsonResponse
    {
        $staff = $this->staff($request);
        DB::transaction(function () use ($staff, $faq): void {
            $before = $faq->auditSnapshot();
            $faq->delete();
            $this->audit->record('content.faq_deleted', $staff, 'faq', $faq->id, [], $before, []);
        });

        return ApiResponse::success($request, ['deleted' => true]);
    }

    /**
     * @param  Builder<Faq>  $query
     * @return Builder<Faq>
     */
    private function search(Builder $query, ?string $term): Builder
    {
        $term = trim((string) $term);
        if ($term === '') {
            return $query;
        }
        $like = '%'.str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $term).'%';

        return $query->where(function (Builder $query) use ($like): void {
            foreach (['question_ar', 'question_en', 'answer_ar', 'answer_en'] as $column) {
                $query->orWhere($column, 'like', $like);
            }
        });
    }

    /** @return array<string, list<string>> */
    private function rules(bool $creating): array
    {
        $required = $creating ? 'required' : 'sometimes';

        return [
            'question_ar' => [$required, 'string', 'min:3', 'max:300'],
            'question_en' => ['sometimes', 'nullable', 'string', 'max:300'],
            'answer_ar' => [$required, 'string', 'min:3', 'max:5000'],
            'answer_en' => ['sometimes', 'nullable', 'string', 'max:5000'],
            'display_order' => ['sometimes', 'integer', 'min:0', 'max:10000'],
            'is_active' => ['sometimes', 'boolean'],
        ];
    }

    private function staff(Request $request): StaffUser
    {
        $staff = $request->user('staff');
        abort_unless($staff instanceof StaffUser, 401);

        return $staff;
    }
}
