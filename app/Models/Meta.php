<?php

namespace App\Models;

use App\Casts\MetaConfig;
use App\Models\Concerns\HasCalendarSettings;
use App\Models\Concerns\HasCodeBlocks;
use App\Models\Concerns\HasMetaLinks;
use App\Models\Concerns\HasSettingTables;
use App\Support\Structure;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * A screen or setting of the builder. Links to other metas inside json_config live in
 * meta_meta_map, and what a notification watches in meta_notification_map (see MetaConfig).
 * A calendar's settings live in meta_calendars (see HasCalendarSettings); a grid's, form's and
 * app's in their own tables, columns and setting params (see HasSettingTables, MetaSettings).
 */
class Meta extends Model
{
    use HasCalendarSettings;
    use HasCodeBlocks;
    use HasMetaLinks;
    use HasSettingTables;

    protected $table = 'metas';

    protected $fillable = [
        'code', 'name', 'label_name', 'is_active', 'is_log', 'is_public', 'is_open', 'created_by', 'updated_by',
        'ref_meta_id', 'description', 'table_name', 'query_string',
        // An app's icon, cover and background pictures, as paths under storage/app (set only by AppImageController).
        'image_path', 'cover_path', 'background_path',
        'json_config', 'type_id', 'widget_id',
        // A form's scripts: on load, on change, before and after save, and shared variables and functions.
        'load_expression_string', 'event_expression_string', 'before_save_expression_string',
        'after_save_expression_string', 'var_fnc_expression_string',
    ];

    /**
     * Links show inside json_config, as the screens read them. A service's headers and list body
     * may hold credentials, so only admins see them (MetaController makes them visible).
     */
    protected $hidden = [
        'links', 'notificationLink', 'calendar', 'gridSettings', 'formSettings', 'appSettings', 'styleRules', 'settingParams',
    ];

    protected $casts = [
        'is_active' => 'boolean',
        'is_log' => 'boolean',
        'is_public' => 'boolean',
        'is_open' => 'boolean',
        'json_config' => MetaConfig::class,
    ];

    protected static function booted(): void
    {
        // Notifications about this workflow's statuses let go of them first. The database would do it too,
        // but in a transaction that already changed such a row, PostgreSQL refuses the delete halfway.
        static::deleting(fn (Meta $meta) => MetaNotificationMap::whereNotNull('status_id')
            ->whereIn('status_id', WfmStatus::where('workflow_meta_id', $meta->id)->select('id'))
            ->update(['status_id' => null]));

        // A model's code names its table; it reads no other.
        static::saving(function (Meta $meta): void {
            if ($meta->isModel()) {
                $meta->table_name = Structure::modelTable($meta->id, (string) $meta->code);
                $meta->query_string = null;
            }
        });
    }

    public function type(): BelongsTo
    {
        return $this->belongsTo(MetaType::class, 'type_id');
    }

    /** A model makes its own table (Structure) and is the grid, form, get and Excel import over it. Its subgrid params are other metas shown with a record: it is their workspace. */
    public function isModel(): bool
    {
        return $this->type?->code === 'model';
    }

    /** For a widget meta: the library entry it is; its json_config holds the prop values. */
    public function widget(): BelongsTo
    {
        return $this->belongsTo(Widget::class, 'widget_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function updater(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }

    public function refMeta(): BelongsTo
    {
        return $this->belongsTo(Meta::class, 'ref_meta_id');
    }

    /** Links held in this meta's own json_config: drilldown, matrix rows and columns, link. */
    public function links(): HasMany
    {
        return $this->hasMany(MetaMetaMap::class, 'src_meta_id')->whereNull('src_param_id')->orderBy('id');
    }

    /** For a notification: the meta (or workflow) and status it watches. */
    public function notificationLink(): HasOne
    {
        return $this->hasOne(MetaNotificationMap::class, 'notification_id');
    }

    /** What this meta is for (meta_tag_map). */
    public function tags(): BelongsToMany
    {
        return $this->belongsToMany(Tag::class, 'meta_tag_map')->withTimestamps()->orderBy('name');
    }

    public function params(): HasMany
    {
        return $this->hasMany(MetaParam::class, 'main_meta_id')->orderBy('order_number');
    }
}
