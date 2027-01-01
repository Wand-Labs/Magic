<?php

namespace App\Support;

use App\Http\Controllers\Api\V1\MetaDataController;
use App\Models\Meta;
use App\Models\MetaAction;
use App\Models\MetaParam;
use App\Models\Role;
use App\Models\User;
use App\Models\WfmStatus;
use Illuminate\Contracts\Http\Kernel;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Facade;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

/**
 * Tests a meta the way people use it: checks its settings, loads its records through the usual
 * routes and, for a form or model, saves, opens, changes and deletes a sample record. All of it
 * runs in one transaction that is always undone, so no record stays, and no notification, email
 * or live update goes out (those wait for a commit). Record ids it used are skipped, though.
 *
 * With a role it runs as someone who has only that role, so what they may not do shows up.
 * Form scripts run in the browser: they are not part of this.
 */
class AppTester
{
    /** Something is broken; a sample could not be tried or a setting looks unfinished; the person may not do it. */
    public const ERROR = 'error';

    public const WARNING = 'warning';

    public const ACCESS = 'access';

    /** How long one query, and waiting for a record someone is saving, may take. */
    private const LIMITS = ['statement_timeout' => '15s', 'lock_timeout' => '5s'];

    /** Looks and built-in pages: nothing in them to test. */
    private const LEFT_OUT = ['app', 'theme', 'menu_style', 'widget_def', 'screen'];

    /** Fields a sample leaves empty: files, and what has no value of its own. */
    private const NO_SAMPLE = ['subgrid', 'signature', 'document', 'singlefile', 'multifile', 'connector', 'gl', 'button', 'json'];

    private static bool $running = false;

    /** @var list<array{level: string, message: string}> */
    private array $issues = [];

    public function __construct(private Request $request, private ?Role $role = null) {}

    /** Whether a test is running: what can't be undone (a file kept on disk) is left out then. */
    public static function running(): bool
    {
        return self::$running;
    }

    /**
     * The metas an app opens and what those use, nearest first.
     *
     * @return list<array{id: int, name: string, type: string}>
     */
    public static function metas(Meta $app): array
    {
        $children = MetaTree::get()['children'];
        $types = DB::table('metas')->join('meta_types', 'meta_types.id', '=', 'type_id')
            ->get(['metas.id', 'metas.name', 'meta_types.code'])->keyBy('id');
        $out = [['id' => $app->id, 'name' => $app->name, 'type' => 'app']];
        $seen = [$app->id => true];
        for ($queue = $children[$app->id] ?? []; $queue !== [];) {
            $id = array_shift($queue);
            if (isset($seen[$id]) || ! isset($types[$id]) || in_array($types[$id]->code, self::LEFT_OUT, true)) {
                continue;
            }
            $seen[$id] = true;
            $out[] = ['id' => $id, 'name' => $types[$id]->name, 'type' => $types[$id]->code];
            array_push($queue, ...$children[$id] ?? []);
        }

        return $out;
    }

    /** @return list<array{level: string, message: string}> */
    public function test(Meta $meta): array
    {
        $guard = Auth::guard('sanctum');
        $user = $this->request->user();
        // Kept for good once worked out, so not while a sample record is there.
        SessionValues::for($user);
        self::$running = true;
        DB::beginTransaction();
        try {
            if (DbDialect::isPostgres()) {
                foreach (self::LIMITS as $name => $limit) {
                    DB::statement("SET LOCAL {$name} = '{$limit}'");
                }
            }
            $this->settings($meta);
            if ($this->role) {
                $guard->setUser($this->someoneWith($this->role, $user));
            }
            $this->screen($meta);
        } finally {
            DB::rollBack();
            self::$running = false;
            $guard->setUser($user);
            app()->instance('request', $this->request);
            Facade::clearResolvedInstance('request');
        }

        return array_values(array_unique($this->issues, SORT_REGULAR));
    }

    /** What its settings point at is there, and a model's table is as its fields say. */
    private function settings(Meta $meta): void
    {
        $type = $meta->type?->code;
        $params = MetaParam::where('main_meta_id', $meta->id)->get();
        foreach ($params as $param) {
            $name = $param->label_name ?: ($param->param_name ?: $param->field_path);
            $nothing = ! $param->ref_meta_id;
            if ($type === 'app' && $nothing && ! $params->contains('parent_id', $param->id) && ! $param->json_config) {
                $this->add(self::WARNING, __('The menu item ":name" opens nothing.', ['name' => $name]));
            } elseif ($type === 'tabs' && $nothing) {
                $this->add(self::WARNING, __('The tab ":name" shows nothing.', ['name' => $name]));
            } elseif ($nothing && ($param->is_select && ! is_array($param->json_config['options'] ?? null) || in_array($param->data_type, ['detail', 'subgrid', 'connector', 'document'], true))) {
                $this->add(self::ERROR, __('The field ":name" refers to nothing: choose what it refers to.', ['name' => $name]));
            }
            $this->missing($param->json_config, __('The field ":name"', ['name' => $name]));
        }
        foreach (MetaAction::where('grid_meta_id', $meta->id)->get() as $action) {
            if (! $action->form_meta_id && $action->action !== 'service') {
                $this->add(self::ERROR, __('The button ":name" opens nothing: choose its form.', ['name' => $action->label]));
            }
            $this->missing($action->json_config, __('The button ":name"', ['name' => $action->label]));
        }
        $this->missing($meta->json_config, __('Its settings'));

        if (in_array($type, ['model', 'structure'], true)) {
            $plan = Structure::plan($meta);
            foreach ($plan['problems'] as $problem) {
                $this->add(self::ERROR, $problem);
            }
            $columns = array_column(array_filter($plan['changes'], fn (array $change) => $change['kind'] !== 'keep'), 'column');
            if ($columns) {
                $this->add(self::ERROR, __('Its table is not up to date: press Apply (:columns).', ['columns' => implode(', ', $columns)]));
            }
        }
    }

    /** Metas a json_config names that are no longer there. */
    private function missing(mixed $config, string $what): void
    {
        $ids = array_unique(array_column(MetaUsage::jsonMetaIds($config), 1));
        foreach (array_diff($ids, $ids ? Meta::whereKey($ids)->pluck('id')->all() : []) as $id) {
            $this->add(self::ERROR, __(':what uses a meta that no longer exists (:id).', ['what' => $what, 'id' => $id]));
        }
    }

    /** Opens it as its screen does. */
    private function screen(Meta $meta): void
    {
        if (! $this->call('GET', "/metas/{$meta->id}", __('Opening it'))) {
            return;
        }
        $path = "/metas/{$meta->id}";
        $type = $meta->type?->code;
        match ($type) {
            'model', 'datagrid', 'calendar', 'gantt', 'map', 'report' => $this->call('GET', "{$path}/data", __('Loading its records'), ['per_page' => 5, 'filter' => $this->filters($meta)]),
            'statement' => $this->call('GET', "{$path}/statement", __('Loading its records'), ['filter' => $this->filters($meta)]),
            'chart' => $this->call('GET', "{$path}/chart", __('Drawing the chart')),
            'matrix' => $this->call('GET', "{$path}/matrix", __('Loading its records')),
            'page', 'widget_template' => $this->call('GET', "{$path}/page", __('Loading the page')),
            'query' => $this->call('GET', "{$path}/query-design/rows", __('Running its query')),
            'get' => $this->call('GET', "{$path}/fill", __('Running its query')),
            'excel_import' => $this->call('GET', "{$path}/import/template", __('Making its Excel template')),
            'stage_query' => $this->call('POST', "{$path}/run", __('Running its query'), ['dry_run' => true, 'params' => $this->sample($meta)]),
            default => null,
        };
        if ($type === 'form' || $type === 'model') {
            $this->form($meta);
        }
    }

    /** Values for the filters a list can't be shown without. */
    private function filters(Meta $meta): array
    {
        return array_intersect_key($this->sample($meta), MetaParam::where('main_meta_id', $meta->id)->where('is_mandatory_criteria', true)->pluck('id', 'field_path')->all());
    }

    /** Saves a sample record, opens it, changes it and deletes it. */
    private function form(Meta $form): void
    {
        $path = "/metas/{$form->id}/data";
        if (UserSettings::params($form)) {
            $shown = $this->call('GET', "{$path}/settings", __('Opening its settings'));
            if ($shown !== null) {
                $this->call('PUT', "{$path}/settings", __('Saving its settings'), $shown);
            }

            return;
        }
        // A form without a table is run by its script; one that shows a system table only reads it.
        $table = strtolower(trim((string) $form->table_name));
        if ($table === '' || in_array($table, MetaDataController::READ_ONLY_TABLES, true)) {
            return;
        }
        // Lines need the record they are on: they are saved with it, in its form's sample.
        if (! $form->isModel() && MetaParam::where('ref_meta_id', $form->id)->where('data_type', 'detail')->exists()) {
            return;
        }
        $body = $this->sample($form);
        if (! $this->adds($form)) {
            $id = ($this->call('GET', $path, __('Loading its records'), ['per_page' => 1])['data'][0] ?? [])['id'] ?? null;
            if ($id !== null && $this->call('GET', "{$path}/{$id}", __('Opening a record')) !== null) {
                $this->call('PUT', "{$path}/{$id}", __('Changing a record'), $body);
            }

            return;
        }
        $saved = $this->call('POST', $path, __('Saving a new record'), $body);
        $key = MetaParam::where('main_meta_id', $form->id)->where('is_primary', true)->value('field_path') ?? 'id';
        $id = $saved[$key] ?? null;
        if (! is_scalar($id)) {
            return;
        }
        $this->call('GET', "{$path}/{$id}", __('Opening a record'));
        $this->call('PUT', "{$path}/{$id}", __('Changing a record'), $body);
        $this->call('DELETE', "{$path}/{$id}", __('Deleting a record'));
    }

    /** Whether new records are made with it; not one opened only by other buttons, or by a move to a status. */
    private function adds(Meta $form): bool
    {
        $buttons = MetaAction::where('form_meta_id', $form->id)->pluck('action');

        return $form->isModel() || $buttons->contains('add') || ($buttons->isEmpty() && ! WfmStatus::where('meta_id', $form->id)->exists());
    }

    /**
     * Values for the fields a form sends, by field. The newest record's are used where there is one, as
     * they already pass the form's rules; else the first choice, or a value of the field's type.
     *
     * @param  list<int>  $above  the forms these are lines of
     * @return array<string, mixed>
     */
    private function sample(Meta $form, array $above = [], ?string $foreignKey = null): array
    {
        $table = trim((string) $form->table_name);
        $newest = null;
        $unique = [];
        if ($table !== '' && Schema::hasTable($table)) {
            $newest = ModelColumns::forCompany(DB::table($table), $table)->when(Schema::hasColumn($table, 'id'), fn ($q) => $q->orderByDesc('id'))->first();
            $unique = array_merge(...array_column(array_filter(Schema::getIndexes($table), fn (array $index) => $index['unique']), 'columns'));
        }
        $values = [];
        foreach (MetaParam::where('main_meta_id', $form->id)->orderBy('order_number')->get() as $param) {
            $field = $param->field_path;
            if ($param->is_primary || ! $param->is_show || $field === $foreignKey || ($table !== '' && in_array($field, ParamRules::managed($table), true))
                || in_array($param->data_type, self::NO_SAMPLE, true) || Autonumber::config($param) || Formula::of($param) !== null) {
                continue;
            }
            if ($param->data_type === 'detail') {
                $lines = $param->ref_meta_id && ! in_array($param->ref_meta_id, [...$above, $form->id], true) ? Meta::find($param->ref_meta_id) : null;
                if ($lines && ! ($param->json_config['view_only'] ?? false)) {
                    $line = $this->sample($lines, [...$above, $form->id], $param->json_config['foreign_key'] ?? null);
                    $values[$field] = ($param->json_config['one'] ?? false) === true ? $line : [$line];
                }

                continue;
            }
            $kept = $param->is_unique || in_array($field, $unique, true) || $param->render_type === SecretFields::RENDER_TYPE ? null : ($newest->{$field} ?? null);
            $value = $kept ?? $this->first($param);
            // A field with a default is left to it.
            if ($value === null && filled($param->default_value)) {
                continue;
            }
            $values[$field] = $this->typed($param, $value);
        }

        return $values;
    }

    /** The first choice of a list or lookup; null for a field that is typed in. */
    private function first(MetaParam $param): mixed
    {
        if ($options = $param->json_config['options'] ?? null) {
            return is_array($options) ? reset($options) : null;
        }
        if (! $param->is_select || ! $param->ref_meta_id) {
            return null;
        }
        $name = $param->label_name ?: $param->field_path;
        $page = $this->call('GET', "/metas/{$param->ref_meta_id}/data", __('Loading the choices of ":name"', ['name' => $name]), ['per_page' => 1]);
        $value = $page['data'][0][$param->valueField()] ?? null;
        if ($page !== null && $value === null && $param->is_required) {
            $this->add(self::WARNING, __('There is no record to choose for ":name" yet, so saving can\'t be tested fully.', ['name' => $name]));
        }

        return $value;
    }

    private function typed(MetaParam $param, mixed $value): mixed
    {
        if ($value === null && $param->is_select && $param->ref_meta_id) {
            return null;
        }

        return match ($param->data_type) {
            'integer' => (int) ($value ?? $this->number($param)),
            'decimal' => (float) ($value ?? $this->number($param)),
            'boolean' => (bool) ($value ?? false),
            'date' => substr((string) ($value ?? now()->toDateString()), 0, 10),
            'datetime' => (string) ($value ?? now()->toDateTimeString()),
            'time' => (string) ($value ?? '09:00'),
            'map' => (string) ($value ?? '47.918873,106.917701'),
            default => (string) ($value ?? 'Test '.Str::random(6)),
        };
    }

    /** A number within the field's limits; unique ones must not meet a record's. */
    private function number(MetaParam $param): int
    {
        $min = is_numeric($param->min_value) ? (int) ceil((float) $param->min_value) : 1;
        $max = is_numeric($param->max_value) ? (int) $param->max_value : max($min, 1) + 999999;

        return $param->is_unique && $max > $min ? random_int($min, $max) : min($min, $max);
    }

    /**
     * One API call through the usual routes and checks, in a savepoint of its own: a refused one
     * leaves nothing behind. Null when it was refused; the issues say so, with $doing.
     *
     * @return array<mixed>|null
     */
    private function call(string $method, string $path, string $doing, array $values = []): ?array
    {
        $body = $method === 'GET' ? null : (string) json_encode($values ?: new \stdClass);
        $sub = Request::create('/api'.$path, $method, $method === 'GET' ? $values : [], $this->request->cookies->all(), [], array_merge($this->request->server->all(), [
            'CONTENT_TYPE' => 'application/json', 'CONTENT_LENGTH' => (string) strlen((string) $body), 'HTTP_ACCEPT' => 'application/json', 'QUERY_STRING' => '',
        ]), $body);

        DB::beginTransaction();
        $response = app(Kernel::class)->handle($sub);
        if ($response->isSuccessful()) {
            DB::commit();
            $answer = json_decode((string) $response->getContent(), true);

            return is_array($answer) ? $answer : [];
        }
        DB::rollBack();
        $this->refused($doing, $response);

        return null;
    }

    private function refused(string $doing, Response $response): void
    {
        $status = $response->getStatusCode();
        $answer = json_decode((string) $response->getContent(), true) ?? [];
        if (in_array($status, [401, 403], true)) {
            $this->add(self::ACCESS, __(':doing is not allowed.', ['doing' => $doing]));
        } elseif ($errors = $answer['errors'] ?? null) {
            $why = collect($errors)->map(fn ($messages, $field) => $field.': '.collect($messages)->first())->implode(' ');
            $this->add(self::WARNING, __(':doing was refused with sample values. :why', ['doing' => $doing, 'why' => $why]));
        } else {
            $thrown = $response->exception ?? null;
            $cause = $thrown?->getPrevious();
            $why = match (true) {
                $cause instanceof QueryException => strtok($cause->errorInfo[2] ?? $cause->getMessage(), "\n"),
                $status >= 500 && $thrown !== null => $thrown->getMessage(),
                default => $answer['message'] ?? "HTTP {$status}",
            };
            $this->add(self::ERROR, __(':doing failed: :why', ['doing' => $doing, 'why' => $why]));
        }
    }

    private function add(string $level, string $message): void
    {
        $this->issues[] = ['level' => $level, 'message' => $message];
    }

    /** The tester with only this role: what they save is still theirs, so keys to users hold. */
    private function someoneWith(Role $role, User $user): User
    {
        if ($role->code === Role::ADMIN) {
            return $user;
        }
        $as = new class extends User
        {
            public int $onlyRole = 0;

            protected $table = 'users';

            public function roleIds(): array
            {
                return [$this->onlyRole];
            }

            public function isAdmin(): bool
            {
                return false;
            }

            public function features(): array
            {
                return [];
            }
        };
        $as->setConnection($user->getConnectionName());
        $as->setRawAttributes($user->getAttributes(), true);
        $as->exists = true;
        $as->onlyRole = $role->id;

        return $as->withAccessToken($user->currentAccessToken());
    }
}
