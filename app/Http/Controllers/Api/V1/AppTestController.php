<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Meta;
use App\Models\Role;
use App\Support\Access;
use App\Support\AppTester;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Tests an app by using it (AppTester), one of its metas per request, so a big app never runs into a time limit. */
class AppTestController extends Controller
{
    /** GET /metas/{meta}/test — the metas the app opens and uses, in the order to test them. */
    public function index(Request $request, Meta $meta): JsonResponse
    {
        $this->requireApp($request, $meta);

        return response()->json(AppTester::metas($meta));
    }

    /** POST /metas/{meta}/test {meta_id, role_id?} — what is wrong with one of them; with a role, as someone who has only that role (admins). */
    public function run(Request $request, Meta $meta): JsonResponse
    {
        $this->requireApp($request, $meta);
        $data = $request->validate([
            'meta_id' => ['required', 'integer'],
            'role_id' => ['nullable', 'integer'],
        ]);
        $role = null;
        if (isset($data['role_id'])) {
            Access::requireAdmin($request->user());
            $role = Role::findOrFail($data['role_id']);
        }
        abort_unless(in_array((int) $data['meta_id'], array_column(AppTester::metas($meta), 'id'), true), 404);

        return response()->json(['issues' => (new AppTester($request, $role))->test(Meta::findOrFail($data['meta_id']))]);
    }

    private function requireApp(Request $request, Meta $meta): void
    {
        Access::requireDesign($request->user(), $meta);
        abort_unless($meta->type?->code === 'app', 422, __('Only apps can be tested.'));
    }
}
