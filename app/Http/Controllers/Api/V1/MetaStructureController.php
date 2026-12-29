<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Meta;
use App\Models\MetaStructure;
use App\Models\User;
use App\Support\Access;
use App\Support\Customers;
use App\Support\ModelColumns;
use App\Support\Structure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** A structure or model meta's table, for admins: what applying would change, and applying it (see Structure). */
class MetaStructureController extends Controller
{
    /** GET /metas/{meta}/structure */
    public function show(Request $request, Meta $meta): JsonResponse
    {
        Access::requireAdmin($request->user());
        $this->requireStructure($meta);

        return response()->json(Structure::plan($meta) + $this->companyFilter($request, $meta));
    }

    /**
     * PUT /metas/{meta}/structure/company {by_company} — whether each company sees only its own
     * records of this model. All companies share the metas, so an administrator of one may switch
     * it on, but only who runs the platform may show everyone the others' records.
     */
    public function company(Request $request, Meta $meta): JsonResponse
    {
        Access::requireAdmin($request->user());
        $this->requireStructure($meta);
        $byCompany = $request->validate(['by_company' => ['required', 'boolean']])['by_company'];
        abort_unless($byCompany || $this->mayShare($request->user()), 403, __('Only the owner of the platform can show companies each other\'s records.'));
        $made = MetaStructure::where('meta_id', $meta->id)->first();
        abort_unless($made && ModelColumns::byCompany($made->table_name), 422, __('Apply the table to the database first: it doesn\'t keep each record\'s company yet.'));
        $made->update(['is_shared' => ! $byCompany]);

        return response()->json($this->companyFilter($request, $meta));
    }

    /** @return array{by_company: ?bool, can_share: bool} by_company null: the table doesn't keep the company */
    private function companyFilter(Request $request, Meta $meta): array
    {
        $made = MetaStructure::where('meta_id', $meta->id)->first();

        return ['by_company' => $made && ModelColumns::byCompany($made->table_name) ? ! $made->is_shared : null, 'can_share' => $this->mayShare($request->user())];
    }

    private function mayShare(User $user): bool
    {
        return $user->is_platform_owner || Customers::single();
    }

    /** POST /metas/{meta}/structure/apply {make_screens} */
    public function apply(Request $request, Meta $meta): JsonResponse
    {
        Access::requireAdmin($request->user());
        $this->requireStructure($meta);
        $data = $request->validate(['make_screens' => ['sometimes', 'boolean']]);

        $done = Structure::apply($meta, (bool) ($data['make_screens'] ?? false), $request->user());

        return response()->json($done + ['plan' => Structure::plan($meta)]);
    }

    private function requireStructure(Meta $meta): void
    {
        $meta->loadMissing('type');
        abort_unless($meta->type?->code === 'structure' || $meta->isModel(), 422, 'Only structure and model metas make tables.');
    }
}
