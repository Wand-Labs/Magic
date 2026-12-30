<?php

namespace App\Models;

use App\Casts\MetaConfig;
use App\Models\Concerns\HasMetaLinks;
use App\Support\Connections;
use App\Support\MetaSettings;
use App\Support\UserSettings;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Collection;

/**
 * One row of a meta's structure. Its meaning depends on the owner's type:
 *  - owner app   -> menu item (ref_meta_id = the screen it opens)
 *  - owner datagrid -> column (ref_meta_id = lookup meta, if any)
 *  - owner form  -> field     (ref_meta_id = lookup/related meta)
 *  - owner tabs  -> tab       (ref_meta_id = the meta the tab shows)
 * parent_id nests rows inside each other at any level.
 * A form or model also has rows that only lay its fields out (data_type LAYOUT; render_type says how:
 * LAYOUTS): fields, and other such rows, go inside them. They hold no value, so the "fields" scope
 * leaves them out; withLayout() has them.
 *
 * A lookup (is_select with ref_meta_id) stores its record's value_field (id by default) and
 * shows its display_field (by default the looked-up meta's is_label field, else name).
 * is_label marks the field that names a meta's records; is_parent the field holding the id of
 * a record's parent in the same table, so a grid shows them as a tree. Links to other metas inside
 * json_config live in meta_meta_map (see MetaConfig). config is the setting a form's field keeps its
 * value in, when the form has no table (UserSettings).
 *
 * Rows of the MetaSettings::PARAM_TYPES (a drilldown, a workspace's header fields) hold settings,
 * not fields: queries leave them out (the "fields" scope), and json_config shows them.
 */
class MetaParam extends Model
{
    use HasMetaLinks;

    /** What a field is to its meta (position): a gantt's or calendar's start, end, title… One field each per meta. */
    /** render_type of a detail drawn as one field that picks several records, a line each. */
    public const MULTISELECT = 'multiselect';

    public const POSITIONS = ['start', 'end', 'title', 'group', 'detail', 'color', 'progress', 'duration', 'legend', 'row', 'column', 'value', 'weight', 'location'];

    /** How a field takes its value when a consolidate button merges records (Consolidate). */
    public const GROUP_TYPES = ['group', 'sum', 'avg', 'min', 'max', 'count', 'concat', 'first', 'last'];

    /** A form's section, tabs, sidebar or columns: holds fields and others like it, and no value. */
    public const LAYOUT = 'layout';

    /** What a LAYOUT row draws (render_type). */
    public const LAYOUTS = ['section', 'tabs', 'sidebar', 'columns'];

    protected $table = 'meta_params';

    protected $fillable = [
        'order_number',
        'parent_id',
        'field_path',
        'param_name',
        'column_path',
        'label_name',
        'description',
        'data_type',
        'data_mask',
        'render_type',
        'position',
        'icon_cls',
        'main_meta_id',
        'ref_meta_id',
        'is_primary',
        'is_show',
        'is_required',
        'is_criteria',
        'is_unique',
        'is_merge',
        'is_select',
        'is_mandatory_criteria',
        'default_value',
        'min_value',
        'max_value',
        'column_width',
        'group_type',
        'expression_string',
        'json_config',
        'display_field',
        'value_field',
        'is_label',
        'is_parent',
        'config',
    ];

    /** Links and a column's drilldown show inside json_config, as the screens read them. */
    protected $hidden = ['links', 'drilldownSetting'];

    /** Loaded with the params, one query each: json_config reads them for every param. */
    protected $with = ['links', 'drilldownSetting'];

    /**
     * A column's drilldown set with json_config, waiting for the save (see MetaSettings): [the
     * drilldown or null], or null when json_config wasn't set.
     *
     * @var array{0: ?array}|null
     */
    public ?array $pendingDrilldown = null;

    protected static function booted(): void
    {
        static::addGlobalScope('fields', fn (Builder $q) => $q->whereNotIn($q->getModel()->qualifyColumn('data_type'), [...MetaSettings::PARAM_TYPES, self::LAYOUT]));
        // What a section, tabs… held stays on the form: it moves up to where that was.
        static::deleting(function (MetaParam $param) {
            if ($param->data_type === self::LAYOUT) {
                static::withLayout()->where('parent_id', $param->id)->update(['parent_id' => $param->parent_id]);
            }
        });
        static::saved(function (MetaParam $param) {
            // A position is one field's: giving it to this one takes it from the others.
            if ($param->position !== null && $param->wasChanged('position') || $param->wasRecentlyCreated && $param->position !== null) {
                static::query()->where('main_meta_id', $param->main_meta_id)->whereKeyNot($param->id)->where('position', $param->position)->update(['position' => null]);
            }
            if (filled($param->config) && ($param->wasRecentlyCreated || $param->wasChanged('config'))) {
                UserSettings::define($param);
            }
            if ($param->pendingDrilldown !== null) {
                [$drill] = $param->pendingDrilldown;
                $param->pendingDrilldown = null;
                MetaSettings::storeParamDrilldown($param, $drill);
                $param->unsetRelation('drilldownSetting');
            }
        });
    }

    /** The fields and what lays them out (LAYOUT), without the setting rows. */
    public static function withLayout(): Builder
    {
        return static::withoutGlobalScope('fields')->whereNotIn('data_type', MetaSettings::PARAM_TYPES);
    }

    /** Fields of the meta itself: at the top, or only laid out inside a section, tabs… (not nested in another field). */
    public function scopeTopLevel(Builder $query): void
    {
        $query->where(fn (Builder $q) => $q->whereNull('parent_id')
            ->orWhereIn('parent_id', static::withoutGlobalScopes()->where('data_type', self::LAYOUT)->select('id')));
    }

    /**
     * One meta's fields in the order its form shows them: those inside a section, tabs… come where
     * that is, as order_number only counts among siblings.
     *
     * @param  Collection<int, MetaParam>  $fields  sorted by order_number
     * @return Collection<int, MetaParam>
     */
    public static function inFormOrder(Collection $fields): Collection
    {
        if ($fields->whereNotNull('parent_id')->isEmpty()) {
            return $fields;
        }
        $layouts = static::withLayout()->where('main_meta_id', $fields->first()->main_meta_id)->where('data_type', self::LAYOUT)->get()->keyBy('id');
        if ($layouts->isEmpty()) {
            return $fields;
        }
        $path = function (MetaParam $p) use ($layouts): array {
            $at = [[$p->order_number, $p->id]];
            for ($up = $layouts->get($p->parent_id); $up && count($at) < 50; $up = $layouts->get($up->parent_id)) {
                array_unshift($at, [$up->order_number, $up->id]);
            }

            return $at;
        };
        $paths = $fields->mapWithKeys(fn (MetaParam $p) => [$p->id => $path($p)])->all();

        return $fields->sort(function (MetaParam $a, MetaParam $b) use ($paths) {
            foreach ($paths[$a->id] as $i => $at) {
                if (! isset($paths[$b->id][$i])) {
                    break;
                }
                if ($at !== $paths[$b->id][$i]) {
                    return $at <=> $paths[$b->id][$i];
                }
            }

            return count($paths[$a->id]) <=> count($paths[$b->id]);
        })->values();
    }

    /** The builder edits layout rows by their id too. */
    public function resolveRouteBindingQuery($query, $value, $field = null)
    {
        return static::withLayout()->where($field ?? $this->getRouteKeyName(), $value);
    }

    /** A column's drilldown: the drilldown param under it (see MetaSettings). */
    public function drilldownSetting(): HasOne
    {
        return $this->hasOne(MetaParam::class, 'parent_id')->withoutGlobalScope('fields')->where('data_type', 'drilldown');
    }

    /** For a lookup, the field it shows, so screens needn't load the looked-up meta to know. */
    protected $appends = ['display_as'];

    protected $casts = [
        'order_number' => 'integer',
        'is_primary' => 'boolean',
        'is_show' => 'boolean',
        'is_required' => 'boolean',
        'is_criteria' => 'boolean',
        'is_unique' => 'boolean',
        'is_merge' => 'boolean',
        'is_select' => 'boolean',
        'is_mandatory_criteria' => 'boolean',
        'is_label' => 'boolean',
        'is_parent' => 'boolean',
        'json_config' => MetaConfig::class,
    ];

    /** The meta (app, datagrid, form, ...) this row belongs to. */
    public function main(): BelongsTo
    {
        return $this->belongsTo(Meta::class, 'main_meta_id');
    }

    /** The meta this row opens or links to. */
    public function refMeta(): BelongsTo
    {
        return $this->belongsTo(Meta::class, 'ref_meta_id');
    }

    public function parent(): BelongsTo
    {
        return $this->belongsTo(MetaParam::class, 'parent_id');
    }

    /** Links held in this row's json_config: drilldown, subgrid, scope, detail. */
    public function links(): HasMany
    {
        return $this->hasMany(MetaMetaMap::class, 'src_param_id')->orderBy('id');
    }

    /** The looked-up record's column shown for it: display_field, else its meta's is_label field, else name. */
    public function displayField(): string
    {
        return $this->display_field
            ?: ($this->ref_meta_id ? MetaParam::where('main_meta_id', $this->ref_meta_id)->where('is_label', true)->value('field_path') : null)
            ?: 'name';
    }

    public function getDisplayAsAttribute(): ?string
    {
        return ($this->is_select || $this->data_type === Connections::TYPE) && $this->ref_meta_id ? $this->displayField() : null;
    }

    /** The looked-up record's column a lookup stores: value_field, else id. */
    /** What people call this field: its label, else its name. */
    public function label(): string
    {
        return $this->label_name ?: ($this->param_name ?: $this->field_path);
    }

    public function valueField(): string
    {
        return $this->value_field ?: 'id';
    }

    public function children(): HasMany
    {
        return $this->hasMany(MetaParam::class, 'parent_id')->orderBy('order_number');
    }
}
