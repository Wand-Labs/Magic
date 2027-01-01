<?php

namespace App\Support;

use App\Http\Controllers\Api\V1\MetaDataController;
use App\Jobs\KeepRecordPdfs;
use App\Models\Meta;
use App\Models\MetaParam;
use App\Models\User;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Documents (invoices, orders, contracts, acts) printed from a report meta's
 * json_config.layout as PDF. A layout is a page in millimetres with a header and footer on
 * every page, and sections down the page between them:
 *
 *  - free: a band of the given height; its elements sit where they were dragged (x, y, w, h in mm)
 *  - table: a detail's lines, one row each, with chosen columns and totals; it runs on to the
 *    next page and repeats its heading there
 *  - text: flowing text, e.g. a contract's clauses, broken over pages as needed
 *
 * A statement meta prints the same way, its sections in a fixed order (see arranged): the
 * report header, each group level's header, the table of its rows, each level's footer and the
 * report footer, each a free band with a role. A band reads the rows it covers as {rows.count},
 * {rows.sum.amount}, and the first of them as fields; {filters} says what it was filtered by.
 *
 * Elements: text (with {placeholders}), field (one value), image (an uploaded logo or
 * stamp), line, box, signature (who signs, a line, a name, an optional signature image)
 * and page (page numbers). Placeholders: {field}, {field|format}, {lines.count},
 * {lines.count.field}, {lines.sum.amount} (also avg, min, max), {today}, {page}, {pages} and the
 * session values ({user_name}, {user_id}, {sessionemployeeid}, …) of who prints; formats: text,
 * number, integer, money, date, datetime, words (the amount in words).
 */
class Documents
{
    /** Params that print as a table of lines: a report's details, a model's workspace sections. */
    private const LINES = ['detail', 'subgrid'];

    public const SIZES = ['A4' => [210, 297], 'A5' => [148, 210], 'Letter' => [215.9, 279.4], 'Legal' => [215.9, 355.6]];

    public const FONTS = ['sans' => 'DejaVu Sans', 'serif' => 'DejaVu Serif', 'mono' => 'DejaVu Sans Mono'];

    public const ELEMENTS = ['text', 'field', 'image', 'line', 'box', 'signature', 'page'];

    public const FORMATS = ['text', 'number', 'integer', 'money', 'date', 'datetime', 'words'];

    public const DATE_FORMATS = ['Y-m-d', 'Y.m.d', 'd.m.Y', 'd/m/Y', 'm/d/Y'];

    /** Uploaded images: {uuid}.{ext} under this folder, per report meta. */
    public const ASSETS = 'document-assets';

    private const ASSET_NAME = '/^([0-9a-f-]{36}\.(png|jpe?g|gif)|design:[A-Za-z0-9]{40})$/';

    private const MAX_RECORDS = 100;

    /** Rows a statement prints: more of them take the PDF past half a minute and the image's memory limit. */
    public const MAX_ROWS = 2000;

    /** Where the number of pages goes, once known (see pdf). */
    private const PAGES = '<span class="pgs"></span>';

    /** What a statement's bands print around: the whole report, or each group of a level. */
    private const ROLES = ['report_header', 'group_header', 'group_footer', 'report_footer'];

    // ---------------------------------------------------------------- layout

    /** A layout checked and filled in: unknown values give way to defaults, sizes are kept in range. */
    public static function normalize(array $layout): array
    {
        $page = (array) ($layout['page'] ?? []);
        $margin = (array) ($page['margin'] ?? []);

        return [
            'page' => [
                'size' => array_key_exists($page['size'] ?? '', self::SIZES) ? $page['size'] : 'A4',
                'orientation' => ($page['orientation'] ?? '') === 'landscape' ? 'landscape' : 'portrait',
                'margin' => array_map(fn ($side) => self::num($margin[$side] ?? 15, 0, 60), ['top' => 'top', 'right' => 'right', 'bottom' => 'bottom', 'left' => 'left']),
                'font' => array_key_exists($page['font'] ?? '', self::FONTS) ? $page['font'] : 'sans',
                'font_size' => self::num($page['font_size'] ?? 9, 5, 24),
                'date_format' => in_array($page['date_format'] ?? '', self::DATE_FORMATS, true) ? $page['date_format'] : 'Y-m-d',
                'decimals' => (int) self::num($page['decimals'] ?? 2, 0, 4),
                'thousands' => in_array($page['thousands'] ?? ',', [',', ' ', '.', "'", ''], true) ? ($page['thousands'] ?? ',') : ',',
                'decimal_point' => ($page['decimal_point'] ?? '.') === ',' ? ',' : '.',
                'currency' => self::str($page['currency'] ?? '₮', 10),
                'words_language' => ($page['words_language'] ?? 'mn') === 'en' ? 'en' : 'mn',
                'currency_word' => self::str($page['currency_word'] ?? 'төгрөг', 30),
                'subunit_word' => self::str($page['subunit_word'] ?? 'мөнгө', 30),
            ],
            'header' => self::band($layout['header'] ?? [], 0, 120),
            'footer' => self::band($layout['footer'] ?? [], 0, 120),
            'sections' => array_values(array_filter(array_map(self::section(...), array_slice((array) ($layout['sections'] ?? []), 0, 40)))),
        ];
    }

    private static function band(mixed $band, float $min, float $max): array
    {
        $band = (array) $band;

        $background = (array) ($band['background'] ?? []);
        $src = (string) ($background['src'] ?? '');

        return [
            'height' => self::num($band['height'] ?? 0, $min, $max),
            'elements' => self::elements($band['elements'] ?? []),
            // A picture behind the band: an imported PDF page, a letterhead or a printed form.
            // Without print it only guides placing things in the designer.
            'background' => preg_match(self::ASSET_NAME, $src) ? ['src' => $src, 'print' => (bool) ($background['print'] ?? false)] : null,
        ];
    }

    private static function section(mixed $s): ?array
    {
        $s = (array) $s;
        $id = self::id($s['id'] ?? null);

        return match ($s['kind'] ?? null) {
            'free' => in_array($s['role'] ?? null, self::ROLES, true)
                ? ['id' => $id, 'kind' => 'free', 'role' => $s['role'], 'group' => self::str($s['group'] ?? '', 64)] + self::band($s, 0, 600)
                : ['id' => $id, 'kind' => 'free'] + self::band($s, 1, 600),
            'table' => [
                'id' => $id,
                'kind' => 'table',
                'detail' => self::str($s['detail'] ?? '', 64),
                'heading' => (bool) ($s['heading'] ?? true),
                'numbered' => (bool) ($s['numbered'] ?? true),
                'border' => (bool) ($s['border'] ?? true),
                'font_size' => self::num($s['font_size'] ?? 0, 0, 24),
                'header_bg' => self::color($s['header_bg'] ?? '#f2f4f7'),
                'totals_label' => self::str($s['totals_label'] ?? 'Total', 60),
                'columns' => array_values(array_map(fn ($c) => [
                    'id' => self::id($c['id'] ?? null),
                    'field' => self::str($c['field'] ?? '', 64),
                    'label' => self::str($c['label'] ?? '', 120),
                    'width' => self::num($c['width'] ?? 1, 0.1, 100),
                    'align' => self::align($c['align'] ?? 'left'),
                    'format' => self::format($c['format'] ?? 'text'),
                    'total' => (bool) ($c['total'] ?? false),
                ], array_map(fn ($c) => (array) $c, array_slice((array) ($s['columns'] ?? []), 0, 24)))),
            ],
            'text' => [
                'id' => $id,
                'kind' => 'text',
                'text' => self::str($s['text'] ?? '', 50000),
                'font_size' => self::num($s['font_size'] ?? 0, 0, 24),
                'align' => in_array($s['align'] ?? '', ['left', 'center', 'right', 'justify'], true) ? $s['align'] : 'justify',
                'space_before' => self::num($s['space_before'] ?? 2, 0, 50),
            ],
            default => null,
        };
    }

    private static function elements(mixed $elements): array
    {
        $out = [];
        foreach (array_slice((array) $elements, 0, 600) as $e) {
            $e = (array) $e;
            if (! in_array($e['type'] ?? null, self::ELEMENTS, true)) {
                continue;
            }
            $style = (array) ($e['style'] ?? []);
            $src = (string) ($e['src'] ?? '');
            $out[] = [
                'id' => self::id($e['id'] ?? null),
                'type' => $e['type'],
                'x' => self::num($e['x'] ?? 0, -50, 1000),
                'y' => self::num($e['y'] ?? 0, -50, 1000),
                'w' => self::num($e['w'] ?? 40, 0, 1000),
                'h' => self::num($e['h'] ?? 6, 0, 1000),
                'text' => self::str($e['text'] ?? '', 5000),
                'field' => self::str($e['field'] ?? '', 64),
                'label' => self::str($e['label'] ?? '', 120),
                'format' => self::format($e['format'] ?? 'text'),
                'src' => preg_match(self::ASSET_NAME, $src) ? $src : '',
                'style' => [
                    'font_size' => self::num($style['font_size'] ?? 0, 0, 72),
                    'bold' => (bool) ($style['bold'] ?? false),
                    'italic' => (bool) ($style['italic'] ?? false),
                    'underline' => (bool) ($style['underline'] ?? false),
                    'align' => self::align($style['align'] ?? 'left'),
                    'color' => self::color($style['color'] ?? '') ?: '#101828',
                    'bg' => self::color($style['bg'] ?? ''),
                    'border' => self::num($style['border'] ?? ($e['type'] === 'line' || $e['type'] === 'box' ? 0.5 : 0), 0, 5),
                    'border_color' => self::color($style['border_color'] ?? '') ?: '#344054',
                    'padding' => self::num($style['padding'] ?? 0, 0, 20),
                ],
            ];
        }

        return $out;
    }

    private static function num(mixed $v, float $min, float $max): float
    {
        return round(max($min, min($max, is_numeric($v) ? (float) $v : $min)), 2);
    }

    private static function str(mixed $v, int $max): string
    {
        return is_scalar($v) ? mb_substr((string) $v, 0, $max) : '';
    }

    private static function id(mixed $v): string
    {
        return is_string($v) && preg_match('/^[A-Za-z0-9_-]{1,40}$/', $v) ? $v : Str::random(8);
    }

    private static function color(mixed $v): string
    {
        return is_string($v) && preg_match('/^#[0-9a-fA-F]{6}$/', $v) ? strtolower($v) : '';
    }

    private static function align(mixed $v): string
    {
        return in_array($v, ['left', 'center', 'right'], true) ? $v : 'left';
    }

    private static function format(mixed $v): string
    {
        return in_array($v, self::FORMATS, true) ? $v : 'text';
    }

    /**
     * A layout for this meta, checked (see normalize). A statement's sections are its bands in
     * print order around its rows, for the columns it groups by now: a band not saved yet is
     * there with no height, one of a column it no longer groups by is left out.
     */
    public static function arranged(Meta $meta, array $layout): array
    {
        $layout = self::normalize($layout);
        if ($meta->type?->code !== 'statement') {
            return $layout;
        }
        $sections = collect($layout['sections']);
        $band = fn (string $role, string $group = '') => $sections->first(fn ($s) => ($s['role'] ?? null) === $role && $s['group'] === $group)
            ?? self::section(['kind' => 'free', 'role' => $role, 'group' => $group]);
        $groups = self::groups($meta);

        return ['sections' => [
            $band('report_header'),
            ...array_map(fn ($g) => $band('group_header', $g), $groups),
            ['detail' => 'rows'] + ($sections->firstWhere('kind', 'table') ?? self::section(['kind' => 'table', 'numbered' => false])),
            ...array_map(fn ($g) => $band('group_footer', $g), array_reverse($groups)),
            $band('report_footer'),
        ]] + $layout;
    }

    /** @return list<string> the columns a statement groups by, outer first */
    private static function groups(Meta $meta): array
    {
        return array_values(array_unique(array_filter((array) ($meta->json_config['group_by'] ?? []), fn ($g) => is_string($g) && $g !== '')));
    }

    /**
     * A first layout for a statement: its name and filters, each group's value and row count,
     * its columns, and the totals of its columns (json_config.aggregate) under them.
     */
    private static function statementStarter(Meta $meta): array
    {
        $params = MetaParam::where('main_meta_id', $meta->id)->orderBy('order_number')->get()->keyBy('field_path');
        $groups = self::groups($meta);
        $numeric = fn ($p) => in_array($p->data_type, ['integer', 'decimal'], true) && ! $p->is_select;
        $format = fn ($p) => ['decimal' => 'number', 'date' => 'date', 'datetime' => 'datetime'][$p->is_select ? '' : $p->data_type] ?? 'text';
        $shown = $params->filter(fn ($p) => $p->is_show && ! in_array($p->field_path, $groups, true) && ! in_array($p->data_type, [...self::LINES, 'signature', 'button'], true))->values();
        $columns = $shown->map(fn ($p) => ['field' => $p->field_path, 'label' => $p->label_name ?: $p->field_path, 'width' => $numeric($p) ? 2 : 3, 'align' => $numeric($p) ? 'right' : 'left', 'format' => $format($p)])->all();

        $width = 180;
        $mm = $width / (array_sum(array_column($columns, 'width')) ?: 1);
        // Each total under its column, 1.5 mm in as the cells are; the label before the first, or in it.
        $totals = function (string $label) use ($shown, $columns, $mm, $width, $format) {
            $text = fn (float $x, float $w, string $text, string $align = 'left') => ['type' => 'text', 'x' => $x + 1.5, 'y' => 1, 'w' => $w - 3, 'h' => 5, 'text' => $text, 'style' => ['bold' => true, 'align' => $align]];
            $out = [];
            $x = 0;
            foreach ($shown as $i => $p) {
                $w = $columns[$i]['width'] * $mm;
                if ($how = $p->json_config['aggregate'] ?? null) {
                    $total = "{rows.{$how}.{$p->field_path}|".($how === 'count' ? 'integer' : $format($p)).'}';
                    if (! $out && $x > 0) {
                        $out[] = $text(0, $x, $label);
                    }
                    $out[] = $text($x, $w, $out ? $total : "{$label}: {$total}", $columns[$i]['align']);
                }
                $x += $w;
            }

            return $out ? ['height' => 9, 'elements' => [['type' => 'line', 'x' => 0, 'y' => 0, 'w' => $width, 'h' => 0], ...$out]] : [];
        };

        $sections = [
            ['kind' => 'free', 'role' => 'report_header', 'height' => 18, 'elements' => [
                ['type' => 'text', 'x' => 0, 'y' => 0, 'w' => $width, 'h' => 9, 'text' => $meta->label_name ?: $meta->name, 'style' => ['font_size' => 16, 'bold' => true]],
                ['type' => 'text', 'x' => 0, 'y' => 10, 'w' => $width, 'h' => 5, 'text' => '{filters}', 'style' => ['color' => '#667085']],
            ]],
            ['kind' => 'table', 'numbered' => false, 'border' => false, 'columns' => $columns],
            ['kind' => 'free', 'role' => 'report_footer'] + $totals('Grand total'),
        ];
        foreach ($groups as $level => $g) {
            $p = $params[$g] ?? null;
            $sections[] = ['kind' => 'free', 'role' => 'group_header', 'group' => $g, 'height' => 8, 'elements' => [
                ['type' => 'text', 'x' => $level * 4, 'y' => 1.5, 'w' => $width - $level * 4, 'h' => 6, 'text' => ($p?->label_name ?: $g).": {{$g}|".($p ? $format($p) : 'text').'} ({rows.count})', 'style' => ['bold' => true, 'font_size' => 10]],
            ]];
            $sections[] = ['kind' => 'free', 'role' => 'group_footer', 'group' => $g] + $totals(($p?->label_name ?: $g).' total');
        }

        return self::arranged($meta, [
            'footer' => ['height' => 8, 'elements' => [
                ['type' => 'text', 'x' => 0, 'y' => 3, 'w' => 90, 'h' => 5, 'text' => '{today} {user_name}', 'style' => ['color' => '#667085', 'font_size' => 7]],
                ['type' => 'page', 'x' => 90, 'y' => 3, 'w' => 90, 'h' => 5, 'text' => 'Page {page} of {pages}', 'style' => ['align' => 'right', 'color' => '#667085', 'font_size' => 7]],
            ]],
            'sections' => $sections,
        ]);
    }

    /**
     * A first layout for a report meta, from its params and its older settings (title,
     * number_field, issuer, note): heading, fields in two columns, each detail's lines,
     * totals, signatures and the note, on A4.
     */
    public static function starter(Meta $meta): array
    {
        $config = self::settings($meta);
        $params = MetaParam::inFormOrder(MetaParam::where('main_meta_id', $meta->id)->where('is_show', true)->orderBy('order_number')->get());
        $number = $config['number_field'] ?? null;
        $width = 180;
        $el = fn (string $type, float $x, float $y, float $w, float $h, array $more = []) => ['id' => Str::random(8), 'type' => $type, 'x' => $x, 'y' => $y, 'w' => $w, 'h' => $h] + $more;

        $heading = [];
        if (! empty($config['issuer'])) {
            $heading[] = $el('text', 0, 0, $width, 5, ['text' => $config['issuer'], 'style' => ['color' => '#667085']]);
        }
        $heading[] = $el('text', 0, 6, 120, 10, ['text' => $config['title'] ?? $meta->name, 'style' => ['font_size' => 18, 'bold' => true]]);
        if ($number) {
            $heading[] = $el('field', 120, 8, 60, 8, ['field' => $number, 'style' => ['font_size' => 12, 'bold' => true, 'align' => 'right']]);
        }
        $heading[] = $el('line', 0, 19, $width, 0);

        $fields = $params->filter(fn ($p) => ! in_array($p->data_type, [...self::LINES, 'signature', 'button'], true) && $p->field_path !== $number && empty($p->json_config['total']))->values();
        $boxes = [];
        foreach ($fields as $i => $p) {
            $boxes[] = $el('field', ($i % 2) * 92, intdiv($i, 2) * 7, 88, 6, [
                'field' => $p->field_path,
                'label' => ($p->label_name ?: $p->field_path).':',
                'format' => match ($p->data_type) {
                    'date' => 'date',
                    'datetime' => 'datetime',
                    'decimal' => 'number',
                    default => 'text',
                },
            ]);
        }
        $sections = [['id' => Str::random(8), 'kind' => 'free', 'height' => 24, 'elements' => $heading]];
        if ($boxes) {
            $sections[] = ['id' => Str::random(8), 'kind' => 'free', 'height' => ceil(count($boxes) / 2) * 7 + 4, 'elements' => $boxes];
        }
        foreach ($params->whereIn('data_type', self::LINES) as $detail) {
            $lineParams = $detail->ref_meta_id
                ? MetaParam::where('main_meta_id', $detail->ref_meta_id)->where('is_show', true)->whereNotIn('data_type', self::LINES)->orderBy('order_number')->get()
                    // The lookup back to this record says the same on every line.
                    ->reject(fn ($p) => $p->is_select && $p->ref_meta_id === $meta->id)->values()
                : collect();
            $numeric = fn ($p) => in_array($p->data_type, ['integer', 'decimal'], true) && ! $p->is_select;
            $columns = $lineParams->map(fn ($p) => [
                'id' => Str::random(8),
                'field' => $p->field_path,
                'label' => $p->label_name ?: $p->field_path,
                'width' => $numeric($p) ? 1 : 3,
                'align' => $numeric($p) ? 'right' : 'left',
                'format' => $p->data_type === 'decimal' ? 'number' : ($p->data_type === 'date' ? 'date' : 'text'),
                'total' => false,
            ])->values()->all();
            if (! empty($detail->json_config['amount'])) {
                $columns[] = ['id' => Str::random(8), 'field' => 'amount', 'label' => 'Amount', 'width' => 1.5, 'align' => 'right', 'format' => 'number', 'total' => true];
            }
            $sections[] = ['id' => Str::random(8), 'kind' => 'table', 'detail' => $detail->field_path, 'columns' => $columns];
        }
        $totals = $params->filter(fn ($p) => ! empty($p->json_config['total']))->values();
        if ($totals->isNotEmpty()) {
            $sections[] = ['id' => Str::random(8), 'kind' => 'free', 'height' => $totals->count() * 7 + 4, 'elements' => $totals->map(fn ($p, $i) => $el('field', 100, 3 + $i * 7, 80, 6, [
                'field' => $p->field_path,
                'label' => ($p->label_name ?: $p->field_path).':',
                'format' => 'number',
                'style' => ['bold' => true, 'align' => 'right'],
            ]))->all()];
        }
        $signatures = $params->where('data_type', 'signature')->values();
        if ($signatures->isNotEmpty()) {
            $sections[] = ['id' => Str::random(8), 'kind' => 'free', 'height' => ceil($signatures->count() / 2) * 18 + 6, 'elements' => $signatures->map(fn ($p, $i) => $el('signature', ($i % 2) * 92, 6 + intdiv($i, 2) * 18, 88, 14, [
                'label' => $p->label_name ?: $p->field_path,
            ]))->all()];
        }
        if (! empty($config['note'])) {
            $sections[] = ['id' => Str::random(8), 'kind' => 'text', 'text' => $config['note'], 'align' => 'left', 'space_before' => 6];
        }

        return self::normalize([
            'page' => ['size' => 'A4'],
            'footer' => ['height' => 8, 'elements' => [$el('page', 0, 3, $width, 5, ['text' => 'Page {page} of {pages}', 'style' => ['align' => 'right', 'color' => '#667085', 'font_size' => 7]])]],
            'sections' => $sections,
        ]);
    }

    /** Whether records of this meta print as documents: a report's, and a model's own (a statement prints as a whole). */
    public static function prints(?Meta $meta): bool
    {
        return $meta?->type?->code === 'report' || (bool) $meta?->isModel();
    }

    /** The layout, title and number_field: a report's json_config, a model's under its report key. */
    public static function settings(Meta $meta): array
    {
        return ($meta->isModel() ? ($meta->json_config['report'] ?? null) : $meta->json_config) ?? [];
    }

    /** The meta's layout, or a starter one while none is saved. */
    public static function layoutOf(Meta $meta): array
    {
        $layout = self::settings($meta)['layout'] ?? null;

        return match (true) {
            is_array($layout) => self::arranged($meta, $layout),
            $meta->type?->code === 'statement' => self::statementStarter($meta),
            default => self::starter($meta),
        };
    }

    // ---------------------------------------------------------------- data

    /**
     * A record of the report meta as the document reads it: its values, the names its lookups
     * show, and each detail's lines with theirs (and each line's amount, where the detail has one).
     *
     * @return array{values: array, names: array, lines: array<string, list<array{values: array, names: array}>>}
     */
    public static function record(Meta $meta, string|int $id, ?User $user): array
    {
        $params = MetaParam::where('main_meta_id', $meta->id)->get();
        $row = MetaDataController::recordAs($user, $meta, $id);
        if ($meta->isModel()) {
            foreach ($params->where('data_type', 'subgrid')->whereNotNull('ref_meta_id') as $section) {
                $row[$section->field_path] = self::linkedRows($meta, $section, $row, $user);
            }
        }

        return self::recordFrom($params, $row, $user);
    }

    /** What {user_name}, {user_id} and the session values are for who prints. */
    public static function session(?User $user): array
    {
        return ['user_name' => $user?->name] + NamedSql::builtins($user);
    }

    /**
     * A statement as its bands read it: its rows, and the values it was filtered by.
     *
     * @param  list<array<string, mixed>>  $rows  in group order
     * @param  array<string, mixed>  $filters
     * @return array{values: array, names: array, lines: array<string, list<array{values: array, names: array}>>, session: array}
     */
    public static function statement(Meta $meta, array $rows, array $filters, ?User $user): array
    {
        $params = MetaParam::where('main_meta_id', $meta->id)->get();
        $filters = array_filter($filters, fn ($v) => is_scalar($v) && $v !== '');
        $names = self::names($params, collect([...$rows, $filters]));
        $given = $names[count($rows)] ?? [];
        $labels = $params->pluck('label_name', 'field_path');
        $said = array_map(fn ($field, $v) => ($labels[$field] ?? '' ?: $field).': '.($given[$field] ?? $v), array_keys($filters), $filters);

        return self::over(
            ['values' => $filters + ['filters' => implode(' · ', $said)], 'names' => $given, 'session' => self::session($user)],
            array_map(fn ($row, $i) => ['values' => $row, 'names' => $names[$i] ?? []], $rows, array_keys($rows)),
        );
    }

    /** A record over these rows of it: their first one's values before its own. */
    private static function over(array $record, array $rows): array
    {
        $first = $rows[0] ?? ['values' => [], 'names' => []];

        return [
            'values' => $first['values'] + $record['values'],
            'names' => $first['names'] + array_diff_key($record['names'], $first['values']),
            'lines' => ['rows' => $rows],
        ] + $record;
    }

    /**
     * The rows of a model's workspace section that belong to this record, found as the workspace
     * finds them: by its scope, else by the linked meta's lookup to the model. None the person may not see.
     *
     * @return list<array<string, mixed>>
     */
    private static function linkedRows(Meta $model, MetaParam $section, array $row, ?User $user): array
    {
        $linked = Meta::find($section->ref_meta_id);
        if (! in_array($linked?->type?->code, ['datagrid', 'model'], true) || ! Access::canReadRecords($user, $linked->id)) {
            return [];
        }
        $map = (array) ($section->json_config['scope'] ?? []);
        if ($map === [] && ($lookup = MetaParam::where('main_meta_id', $linked->id)->where('is_select', true)->where('ref_meta_id', $model->id)->orderBy('order_number')->first())) {
            $map = [$lookup->field_path => $lookup->valueField()];
        }
        $scope = array_map(fn ($from) => $row[$from] ?? null, $map);

        return $scope === [] || in_array(null, $scope, true) ? [] : MetaDataController::rowsAs($user, $linked, ['scope' => $scope]);
    }

    /**
     * A row as the document reads it, named through these params (their lookups and details):
     * a saved record, or a form's values not saved yet.
     *
     * @param  Collection<int, MetaParam>  $params
     * @return array{values: array, names: array, html: array<string, string>, lines: array<string, list<array{values: array, names: array}>>, session: array}
     */
    public static function recordFrom(Collection $params, array $row, ?User $user): array
    {
        $names = self::names($params, collect([$row]))[0] ?? [];

        $lines = [];
        foreach ($params->whereIn('data_type', self::LINES) as $detail) {
            $rows = $row[$detail->field_path] ?? [];
            $rows = is_array($rows) && ! array_is_list($rows) ? [$rows] : (array) $rows;
            $lineParams = $detail->ref_meta_id ? MetaParam::where('main_meta_id', $detail->ref_meta_id)->get() : collect();
            $lineNames = self::names($lineParams, collect($rows));
            $amount = $detail->json_config['amount'] ?? null;
            $lines[$detail->field_path] = array_map(function ($line, $i) use ($lineNames, $amount) {
                if (is_array($amount) && $amount && ! array_key_exists('amount', $line)) {
                    $line['amount'] = array_product(array_map(fn ($c) => (float) ($line[$c] ?? 0), $amount));
                }

                return ['values' => $line, 'names' => $lineNames[$i] ?? []];
            }, array_values($rows), array_keys(array_values($rows)));
        }

        // Text editors' formatting, for where a field prints alone.
        $html = array_map(RichText::clean(...), array_filter(array_intersect_key($row, $params->where('render_type', RichText::RENDER_TYPE)->keyBy('field_path')->all()), is_string(...)));

        return ['values' => $row, 'names' => $names, 'html' => $html, 'lines' => $lines, 'session' => self::session($user)];
    }

    /**
     * The names lookups show for each row, and text editors' text: [row index => [field => name]].
     *
     * @param  Collection<int, MetaParam>  $params
     */
    private static function names(Collection $params, Collection $rows): array
    {
        $out = [];
        foreach ($params->where('data_type', Connections::TYPE) as $p) {
            foreach ($rows as $i => $row) {
                $out[$i][$p->field_path] = implode(', ', array_filter(data_get($row, $p->field_path.'.*.label') ?? []));
            }
        }
        foreach ($params->where('render_type', RichText::RENDER_TYPE) as $p) {
            foreach ($rows as $i => $row) {
                if (is_string($row[$p->field_path] ?? null)) {
                    $out[$i][$p->field_path] = RichText::plain($row[$p->field_path]);
                }
            }
        }
        foreach ($params->filter(fn (MetaParam $p) => $p->is_select && $p->ref_meta_id) as $p) {
            $map = MetaDataController::lookupNames($p, $rows->map(fn ($r) => (object) $r));
            foreach ($rows->values() as $i => $r) {
                $v = $r[$p->field_path] ?? null;
                if ($v !== null && isset($map[$v])) {
                    $out[$i][$p->field_path] = $map[$v];
                }
            }
        }

        return $out;
    }

    /** A stand-in record for previewing a layout before any record exists: each field shows its name. */
    public static function sample(Meta $meta): array
    {
        $params = MetaParam::where('main_meta_id', $meta->id)->get();
        $values = $params->whereNotIn('data_type', self::LINES)->mapWithKeys(fn ($p) => [$p->field_path => '['.($p->label_name ?: $p->field_path).']'])->all();
        $lines = [];
        foreach ($params->whereIn('data_type', self::LINES) as $detail) {
            $lineParams = $detail->ref_meta_id ? MetaParam::where('main_meta_id', $detail->ref_meta_id)->get() : collect();
            $line = $lineParams->mapWithKeys(fn ($p) => [$p->field_path => in_array($p->data_type, ['integer', 'decimal', 'number'], true) ? 1 : '['.($p->label_name ?: $p->field_path).']'])->all();
            $lines[$detail->field_path] = array_fill(0, 3, ['values' => $line + ['amount' => 1], 'names' => []]);
        }

        return ['values' => $values, 'names' => [], 'lines' => $lines];
    }

    // ---------------------------------------------------------------- output

    /** One PDF of these records, each starting on a new page. */
    public static function pdf(Meta $meta, array $layout, array $records): string
    {
        abort_if(count($records) > self::MAX_RECORDS, 422, 'At most '.self::MAX_RECORDS.' records print at once.');
        $page = $layout['page'];
        [$w, $h] = self::SIZES[$page['size']];

        $rendered = function (string $html) use ($page, $w, $h) {
            $pdf = Pdf::setOption(['isRemoteEnabled' => false, 'isPhpEnabled' => false, 'isFontSubsettingEnabled' => true, 'defaultFont' => self::FONTS[$page['font']]])
                ->setPaper([0, 0, $w * 72 / 25.4, $h * 72 / 25.4], $page['orientation'])
                ->loadHTML($html);
            $pdf->render();

            return $pdf;
        };
        $html = self::html($meta, $layout, $records);
        if (str_contains($html, self::PAGES)) {
            // dompdf has no counter for the number of pages: a first run counts them.
            $html = str_replace(self::PAGES, (string) $rendered($html)->getDomPDF()->getCanvas()->get_page_count(), $html);
        }

        return $rendered($html)->output();
    }

    /** The HTML the PDF is made from. */
    public static function html(Meta $meta, array $layout, array $records): string
    {
        $page = $layout['page'];
        $m = $page['margin'];
        $font = self::FONTS[$page['font']];
        $header = $layout['header'];
        $footer = $layout['footer'];
        $body = [];
        foreach (array_values($records) as $i => $record) {
            $body[] = '<div class="record"'.($i > 0 ? ' style="page-break-before: always"' : '').'>'.self::sections($meta, $layout, $record).'</div>';
        }
        // The header and footer show the first record's values; each record starts a page.
        $first = $records[0] ?? ['values' => [], 'names' => [], 'lines' => []];

        return '<!doctype html><html><head><meta charset="utf-8"><style>'
            .'@page { margin: '.($m['top'] + $header['height']).'mm '.$m['right'].'mm '.($m['bottom'] + $footer['height']).'mm '.$m['left'].'mm; }'
            ."body { font-family: '{$font}'; font-size: {$page['font_size']}pt; color: #101828; margin: 0; line-height: 1.3; }"
            .'.band { position: relative; width: 100%; }'
            .'.el { position: absolute; overflow: hidden; }'
            .'#header { position: fixed; left: 0; right: 0; top: -'.$header['height'].'mm; height: '.$header['height'].'mm; }'
            .'#footer { position: fixed; left: 0; right: 0; bottom: -'.$footer['height'].'mm; height: '.$footer['height'].'mm; }'
            .'.pg:after { content: counter(page); }'
            .'table.lines { width: 100%; border-collapse: collapse; } table.lines th { font-weight: bold; text-align: left; }'
            .'table.lines td, table.lines th { padding: 1.2mm 1.5mm; vertical-align: top; } table.lines tr { page-break-inside: avoid; }'
            .'thead { display: table-header-group; } .text-section p, .rich p, .rich ul, .rich ol, .rich table { margin: 0 0 1.5mm 0; }'
            .'.rich h1, .rich h2, .rich h3, .rich h4 { margin: 0 0 1.5mm 0; font-size: 1.15em; } .rich h1, .rich h2 { font-size: 1.4em; } .rich ul, .rich ol { padding-left: 5mm; }'
            .'.rich blockquote { margin: 0 0 1.5mm 0; padding-left: 3mm; border-left: 1.5pt solid #d0d5dd; }'
            .'.rich table { border-collapse: collapse; } .rich td, .rich th { border: 0.5pt solid #98a2b3; padding: 0.8mm 1.2mm; text-align: left; }'
            .'</style></head><body>'
            .($header['height'] > 0 ? '<div id="header">'.self::backgroundHtml($meta, $header, $page).self::elementsHtml($meta, $header['elements'], $first, $page).'</div>' : '')
            .($footer['height'] > 0 ? '<div id="footer">'.self::backgroundHtml($meta, $footer, $page).self::elementsHtml($meta, $footer['elements'], $first, $page).'</div>' : '')
            .implode('', $body)
            .'</body></html>';
    }

    /** A band's background picture, when it is set to print, across the band. */
    private static function backgroundHtml(Meta $meta, array $band, array $page): string
    {
        $background = $band['background'] ?? null;
        if (! $background || ! $background['print']) {
            return '';
        }
        $width = self::contentWidth($page);

        return '<div class="el" style="left: 0; top: 0; width: '.$width.'mm; height: '.$band['height'].'mm">'.self::image($meta, $background['src'], $width, $band['height']).'</div>';
    }

    /** The width between the page's side margins, in mm. */
    public static function contentWidth(array $page): float
    {
        [$w, $h] = self::SIZES[$page['size']];

        return round(($page['orientation'] === 'landscape' ? $h : $w) - $page['margin']['left'] - $page['margin']['right'], 2);
    }

    private static function sections(Meta $meta, array $layout, array $record): string
    {
        $page = $layout['page'];
        if ($meta->type?->code === 'statement') {
            return self::statementSections($meta, $layout['sections'], $record, $page);
        }
        $html = '';
        foreach ($layout['sections'] as $s) {
            $html .= match ($s['kind']) {
                'free' => self::bandHtml($meta, $s, $record, $page),
                'table' => self::table($s, $record, $page),
                'text' => self::textSection($s, $record, $page),
            };
        }

        return $html;
    }

    /** A statement's sections (see arranged): the outer band pair around what is between them, once per group of its column. */
    private static function statementSections(Meta $meta, array $sections, array $record, array $page): string
    {
        if (count($sections) === 1) {
            return ($meta->json_config['show_details'] ?? true) !== false ? self::table($sections[0], $record, $page) : '';
        }
        $header = array_shift($sections);
        $footer = array_pop($sections);
        $parts = [$record];
        if ($header['role'] === 'group_header') {
            // The rows are in group order, so a group ends where its column's value changes.
            $parts = collect($record['lines']['rows'])
                ->chunkWhile(fn ($row, $i, $chunk) => (string) ($row['values'][$header['group']] ?? '') === (string) ($chunk->last()['values'][$header['group']] ?? ''))
                ->map(fn ($rows) => self::over($record, $rows->values()->all()));
        }
        $html = '';
        foreach ($parts as $part) {
            $html .= self::bandHtml($meta, $header, $part, $page, 'page-break-after: avoid')
                .self::statementSections($meta, $sections, $part, $page)
                .self::bandHtml($meta, $footer, $part, $page);
        }

        return $html;
    }

    private static function bandHtml(Meta $meta, array $band, array $record, array $page, string $css = ''): string
    {
        return $band['height'] > 0
            ? '<div class="band" style="height: '.$band['height'].'mm; page-break-inside: avoid; '.$css.'">'.self::backgroundHtml($meta, $band, $page).self::elementsHtml($meta, $band['elements'], $record, $page).'</div>'
            : '';
    }

    private static function elementsHtml(Meta $meta, array $elements, array $record, array $page): string
    {
        $html = '';
        foreach ($elements as $e) {
            $st = $e['style'];
            $css = "left: {$e['x']}mm; top: {$e['y']}mm; width: {$e['w']}mm; height: {$e['h']}mm; text-align: {$st['align']}; color: {$st['color']};"
                .($st['font_size'] ? " font-size: {$st['font_size']}pt;" : '')
                .($st['bold'] ? ' font-weight: bold;' : '')
                .($st['italic'] ? ' font-style: italic;' : '')
                .($st['underline'] ? ' text-decoration: underline;' : '')
                .($st['padding'] ? " padding: {$st['padding']}mm;" : '');
            $border = $st['border'] ? "{$st['border']}pt solid {$st['border_color']}" : null;

            $html .= match ($e['type']) {
                'text' => '<div class="el" style="'.$css.self::boxCss($st, $border).'">'.self::lines(self::fill($e['text'], $record, $page)).'</div>',
                'field' => '<div class="el" style="'.$css.self::boxCss($st, $border).'">'
                    .($e['label'] !== '' ? '<span style="color: #667085; font-weight: normal">'.e($e['label']).' </span>' : '')
                    .(isset($record['html'][$e['field']]) ? '<div class="rich">'.$record['html'][$e['field']].'</div>' : self::lines(self::value($record, $e['field'], $e['format'], $page))).'</div>',
                'line' => '<div class="el" style="left: '.$e['x'].'mm; top: '.$e['y'].'mm; '.($e['h'] > $e['w']
                    ? 'height: '.$e['h'].'mm; width: 0; border-left: '.($border ?? "0.5pt solid {$st['border_color']}").';'
                    : 'width: '.$e['w'].'mm; height: 0; border-top: '.($border ?? "0.5pt solid {$st['border_color']}").';').'"></div>',
                'box' => '<div class="el" style="'.$css.self::boxCss($st, $border).'"></div>',
                'image' => '<div class="el" style="'.$css.'">'.self::image($meta, $e['src'], $e['w'], $e['h']).'</div>',
                'signature' => self::signature($meta, $e, $css, $record, $page),
                'page' => '<div class="el" style="'.$css.'">'.self::pageText($e['text'] ?: 'Page {page} of {pages}').'</div>',
            };
        }

        return $html;
    }

    private static function boxCss(array $st, ?string $border): string
    {
        return ($st['bg'] ? " background-color: {$st['bg']};" : '').($border ? " border: {$border};" : '');
    }

    /** A signature: who signs on the left, a line with the signature image over it, and the name under. */
    private static function signature(Meta $meta, array $e, string $css, array $record, array $page): string
    {
        $role = self::lines(self::fill($e['label'], $record, $page));
        $name = self::lines(self::fill($e['text'], $record, $page));
        $image = $e['src'] ? '<div style="position: absolute; left: 45%; top: 0; width: 30%; height: 70%">'.self::image($meta, $e['src'], $e['w'] * 0.3, $e['h'] * 0.7).'</div>' : '';

        return '<div class="el" style="'.$css.'">'
            .'<div style="position: absolute; left: 0; top: 0; width: 40%; bottom: 0; padding-top: '.max(0, $e['h'] * 0.35).'mm">'.$role.'</div>'
            .$image
            .'<div style="position: absolute; left: 42%; right: 0; top: '.($e['h'] * 0.62).'mm; border-top: 0.6pt solid #344054"></div>'
            .'<div style="position: absolute; left: 42%; right: 0; top: '.($e['h'] * 0.66).'mm; font-size: 0.85em; color: #475467; text-align: center">'.$name.'</div>'
            .'</div>';
    }

    private static function table(array $s, array $record, array $page): string
    {
        $lines = $record['lines'][$s['detail']] ?? [];
        $columns = $s['columns'];
        if (! $columns) {
            return '';
        }
        $weights = array_sum(array_column($columns, 'width')) ?: 1;
        $border = $s['border'] ? 'border: 0.5pt solid #98a2b3;' : 'border-bottom: 0.5pt solid #d0d5dd;';
        $size = $s['font_size'] ? "font-size: {$s['font_size']}pt;" : '';
        $html = '<table class="lines" style="'.$size.'">';
        if ($s['heading']) {
            $html .= '<thead><tr style="background-color: '.($s['header_bg'] ?: '#ffffff').'">'.($s['numbered'] ? '<th style="'.$border.' width: 7mm; text-align: center">№</th>' : '');
            foreach ($columns as $c) {
                $html .= '<th style="'.$border.' width: '.round($c['width'] / $weights * 100, 2).'%; text-align: '.$c['align'].'">'.e($c['label']).'</th>';
            }
            $html .= '</tr></thead>';
        }
        $html .= '<tbody>';
        $sums = [];
        foreach ($lines as $n => $line) {
            $html .= '<tr>'.($s['numbered'] ? '<td style="'.$border.' width: 7mm; text-align: center">'.($n + 1).'</td>' : '');
            foreach ($columns as $c) {
                $raw = $line['values'][$c['field']] ?? null;
                if ($c['total'] && is_numeric($raw)) {
                    $sums[$c['id']] = ($sums[$c['id']] ?? 0) + (float) $raw;
                }
                $html .= '<td style="'.$border.($n ? '' : ' width: '.round($c['width'] / $weights * 100, 2).'%;').' text-align: '.$c['align'].'">'.self::lines(self::formatted($line['names'][$c['field']] ?? $raw, $c['format'], $page)).'</td>';
            }
            $html .= '</tr>';
        }
        if (array_filter(array_column($columns, 'total'))) {
            $html .= '<tr style="font-weight: bold">';
            $label = true;
            foreach (array_merge($s['numbered'] ? [null] : [], $columns) as $c) {
                $text = $c && $c['total'] ? self::formatted($sums[$c['id']] ?? 0, $c['format'] === 'text' ? 'number' : $c['format'], $page) : ($label ? $s['totals_label'] : '');
                if ($c === null || ! $c['total']) {
                    $label = false;
                }
                $html .= '<td style="'.$border.' text-align: '.($c['align'] ?? 'left').'">'.e($text).'</td>';
            }
            $html .= '</tr>';
        }

        return $html.'</tbody></table>';
    }

    private static function textSection(array $s, array $record, array $page): string
    {
        $paragraphs = preg_split('/\n\s*\n/', $s['text']);
        // A paragraph that is one text editor field keeps its formatting.
        $html = array_map(fn ($p) => $record['html'][trim($p, "{} \n")] ?? null, array_filter($paragraphs, fn ($p) => preg_match('/^\s*\{\w+\}\s*$/', $p)));

        return '<div class="text-section" style="margin-top: '.$s['space_before'].'mm; text-align: '.$s['align'].';'.($s['font_size'] ? " font-size: {$s['font_size']}pt;" : '').'">'
            .implode('', array_map(fn ($p, $i) => isset($html[$i])
                ? '<div class="rich">'.$html[$i].'</div>'
                : implode('', array_map(fn ($line) => '<p>'.self::lines($line).'</p>', preg_split('/\n\s*\n/', self::fill($p, $record, $page)))), $paragraphs, array_keys($paragraphs))).'</div>';
    }

    private static function image(Meta $meta, string $src, float $w, float $h): string
    {
        $path = self::ASSETS."/{$meta->id}/{$src}";
        if ($src === '' || ! $path || ! Storage::disk('local')->exists($path)) {
            return '';
        }
        // dompdf reads PNG and GIF through GD; without it they are left out rather than failing the PDF.
        if (! extension_loaded('gd') && ! preg_match('/\.jpe?g$/', $path)) {
            return '';
        }
        $type = match (strtolower(pathinfo($path, PATHINFO_EXTENSION))) {
            'png' => 'image/png', 'gif' => 'image/gif', default => 'image/jpeg',
        };
        $data = base64_encode(Storage::disk('local')->get($path));
        $size = @getimagesizefromstring(base64_decode($data));
        // Fits the box, keeping its shape.
        [$iw, $ih] = $size ? [$size[0], $size[1]] : [1, 1];
        $scale = min($w / max($iw, 1), $h / max($ih, 1));

        return '<img src="data:'.$type.';base64,'.$data.'" style="width: '.round($iw * $scale, 2).'mm; height: '.round($ih * $scale, 2).'mm">';
    }

    /** Page numbers: {page} and {pages} become counters the PDF fills in. */
    private static function pageText(string $text): string
    {
        return str_replace(['{page}', '{pages}'], ['<span class="pg"></span>', self::PAGES], e($text));
    }

    /** Escaped text with its line breaks kept. */
    private static function lines(string $text): string
    {
        return nl2br(e($text), false);
    }

    /** Text with its {placeholders} filled from the record. */
    public static function fill(string $text, array $record, array $page): string
    {
        return preg_replace_callback('/\{([A-Za-z0-9_.]+)(?:\|([a-z]+))?\}/', function ($m) use ($record, $page) {
            [$all, $path] = $m;
            $format = $m[2] ?? null;
            if ($path === 'page' || $path === 'pages') {
                return $all;
            }
            if ($path === 'today' || $path === 'now') {
                return self::formatted(now()->format('Y-m-d H:i:s'), $format ?? ($path === 'today' ? 'date' : 'datetime'), $page);
            }
            // {lines.count}, {lines.sum.amount}
            if (preg_match('/^([A-Za-z0-9_]+)\.(count|sum|avg|min|max)(?:\.([A-Za-z0-9_]+))?$/', $path, $agg) && isset($record['lines'][$agg[1]])) {
                $rows = $record['lines'][$agg[1]];
                $given = isset($agg[3]) ? array_filter(array_map(fn ($l) => $l['values'][$agg[3]] ?? null, $rows), fn ($v) => is_scalar($v) && $v !== '') : $rows;
                $value = match (true) {
                    $agg[2] === 'count' => count($given),
                    $agg[2] === 'sum' => array_sum(array_map(floatval(...), isset($agg[3]) ? $given : [])),
                    ! isset($agg[3]) || $given === [] => null,
                    $agg[2] === 'avg' => array_sum(array_map(floatval(...), $given)) / count($given),
                    default => $agg[2] === 'min' ? min($given) : max($given),
                };

                return self::formatted($value, $format ?? ($agg[2] === 'count' ? 'integer' : 'number'), $page);
            }

            return self::value($record, $path, $format ?? 'text', $page);
        }, $text);
    }

    /** A field of the record as shown: its lookup's name, or its value, formatted; no such field: a session value. */
    private static function value(array $record, string $field, string $format, array $page): string
    {
        $raw = $record['names'][$field] ?? (array_key_exists($field, $record['values']) ? $record['values'][$field] : SessionValues::lookup($record['session'] ?? [], $field));

        return self::formatted(is_array($raw) ? null : $raw, $format, $page);
    }

    public static function formatted(mixed $v, string $format, array $page): string
    {
        if ($v === null || $v === '') {
            return '';
        }
        $number = fn (int $d) => number_format((float) $v, $d, $page['decimal_point'], $page['thousands']);

        return match ($format) {
            'number' => is_numeric($v) ? $number($page['decimals']) : (string) $v,
            'integer' => is_numeric($v) ? $number(0) : (string) $v,
            'money' => is_numeric($v) ? trim($number($page['decimals']).' '.$page['currency']) : (string) $v,
            'words' => is_numeric($v) ? NumberWords::amount($v, $page['words_language'], $page['currency_word'] ?: null, $page['subunit_word'] ?: null) : (string) $v,
            'date', 'datetime' => ($t = strtotime((string) $v)) ? date($page['date_format'].($format === 'datetime' ? ' H:i' : ''), $t) : (string) $v,
            default => is_bool($v) ? ($v ? '✓' : '') : (string) $v,
        };
    }

    /**
     * What each part of the layout shows for this record, as the PDF prints it, for a form's
     * document editor to draw the page with: by element id, a field's value or a text's filled
     * text (a signature: [who signs, name]); by section id, a text section's text or a lines
     * table's rows of cells and its totals row (null without totals). {page} and {pages} stay.
     *
     * @return array<string, string|array>
     */
    public static function resolved(array $layout, array $record): array
    {
        $page = $layout['page'];
        $out = [];
        $bands = array_merge([$layout['header'], $layout['footer']], array_filter($layout['sections'], fn ($s) => $s['kind'] === 'free'));
        foreach ($bands as $band) {
            foreach ($band['elements'] as $e) {
                $out[$e['id']] = match ($e['type']) {
                    'text' => self::fill($e['text'], $record, $page),
                    'field' => self::value($record, $e['field'], $e['format'], $page),
                    'signature' => [self::fill($e['label'], $record, $page), self::fill($e['text'], $record, $page)],
                    default => null,
                };
            }
        }
        foreach ($layout['sections'] as $s) {
            if ($s['kind'] === 'text') {
                $out[$s['id']] = self::fill($s['text'], $record, $page);
            } elseif ($s['kind'] === 'table') {
                $rows = [];
                $sums = [];
                foreach ($record['lines'][$s['detail']] ?? [] as $line) {
                    $rows[] = array_map(function ($c) use ($line, $page, &$sums) {
                        $raw = $line['values'][$c['field']] ?? null;
                        if ($c['total'] && is_numeric($raw)) {
                            $sums[$c['id']] = ($sums[$c['id']] ?? 0) + (float) $raw;
                        }

                        return self::formatted($line['names'][$c['field']] ?? (is_array($raw) ? null : $raw), $c['format'], $page);
                    }, $s['columns']);
                }
                $totals = array_filter(array_column($s['columns'], 'total'))
                    ? array_map(fn ($c) => $c['total'] ? self::formatted($sums[$c['id']] ?? 0, $c['format'] === 'text' ? 'number' : $c['format'], $page) : null, $s['columns'])
                    : null;
                $out[$s['id']] = ['rows' => $rows, 'totals' => $totals];
            }
        }

        return array_filter($out, fn ($v) => $v !== null);
    }

    /**
     * A record was saved through a form: the queue makes the PDFs its document fields keep (keep()).
     */
    public static function keepFor(Meta $form, string $table, int $recordId, ?User $user): void
    {
        if (! AppTester::running() && self::keepers($form)->isNotEmpty()) {
            KeepRecordPdfs::dispatch($form->id, $table, $recordId, $user?->id)->afterCommit();
        }
    }

    /** @return Collection<int, MetaParam> the form's document fields that keep a PDF (json_config.keep_pdf false: not) */
    private static function keepers(Meta $form): Collection
    {
        return MetaParam::where('main_meta_id', $form->id)->where('data_type', Contents::DOCUMENT)->whereNotNull('ref_meta_id')->get()
            ->reject(fn (MetaParam $param) => ($param->json_config['keep_pdf'] ?? true) === false);
    }

    /**
     * Each of the form's document fields keeps the PDF its report prints now. A PDF that cannot be
     * made leaves the field as it was.
     */
    public static function keep(Meta $form, string $table, int $recordId, ?User $user): void
    {
        foreach (self::keepers($form) as $param) {
            try {
                $report = Meta::find($param->ref_meta_id);
                if ($report?->type?->code !== 'report') {
                    continue;
                }
                $record = self::record($report, $recordId, $user);
                Contents::keep($form, $param, $table, $recordId, self::pdf($report, self::layoutOf($report), [$record]), self::fileName($report, $record), $user);
            } catch (\Throwable $e) {
                report($e);
            }
        }
    }

    /** The PDF's file name: "Purchase order PO-261021001.pdf". */
    public static function fileName(Meta $meta, array $record): string
    {
        $number = self::settings($meta)['number_field'] ?? null;
        $value = $number ? ($record['values'][$number] ?? null) : ($record['values']['id'] ?? null);
        $name = trim((self::settings($meta)['title'] ?? $meta->name).' '.(is_scalar($value) ? $value : ''));

        return preg_replace('/[\\\\\/:*?"<>|]+/', '-', $name).'.pdf';
    }
}
