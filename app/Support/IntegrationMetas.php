<?php

namespace App\Support;

use App\Models\Meta;
use App\Models\MetaAction;
use App\Models\MetaParam;
use App\Models\MetaType;
use App\Support\Integrations\BankProvider;
use App\Support\Integrations\Integrations;
use App\Support\Integrations\Provider;

/**
 * The Integrations app's metas: a grid and a form over each service's own table (IntegrationTables),
 * made from its Provider's fields, and those of the tables around them (bank accounts, lines and
 * matching rules). Ordinary metas, changed in Meta studio like any other: one already there (by code)
 * is left as it is.
 */
class IntegrationMetas
{
    public const APP = 'integrations_app';

    /** Shown in the app's menu: provider kind → group label and icon. */
    private const GROUPS = [
        'bank' => ['Banks', 'wallet'],
    ];

    private const FIELD_TYPES = ['text' => 'string', 'select' => 'string', 'secret' => 'string', 'textarea' => 'text', 'number' => 'integer'];

    public static function install(): void
    {
        $app = self::meta(self::APP, 'Integrations', 'app', null, 'Outside services, bank statements and exchange rates.');
        // The pages these metas take the place of.
        Meta::whereIn('code', ['screen_integrations', 'screen_bank'])->get()->each(function (Meta $screen) use ($app) {
            MetaParam::where('main_meta_id', $app->id)->where('ref_meta_id', $screen->id)->delete();
            $screen->delete();
        });

        self::menu($app, 'connections', 'Connections', 'link', self::connections());
        foreach (Integrations::providers() as $provider) {
            [$group, $icon] = self::GROUPS[$provider->kind()];
            self::menu($app, $provider->key(), $provider->label(), 'link', self::service($provider), self::group($app, $provider->kind(), $group, $icon));
        }
        $banks = self::group($app, 'bank', ...self::GROUPS['bank']);
        self::menu($app, 'bank_accounts', 'Bank accounts', 'wallet', self::bankAccounts(), $banks);
        self::menu($app, 'bank_lines', 'Bank statement', 'receipt', self::bankLines(), $banks);
        self::menu($app, 'bank_rules', 'Matching rules', 'check', self::bankRules(), $banks);
    }

    private static function connections(): Meta
    {
        return self::made('int_connections_grid', 'Connections', 'datagrid', 'integrations', 'Every connection to an outside service, and how its last call went. Each is added and changed in its own service’s list.', [
            ['id', 'ID', 'integer', ['is_primary' => true, 'is_show' => false]],
            ['service', 'Service', 'string', ['is_criteria' => true]],
            ['name', 'Name', 'string', ['is_criteria' => true, 'is_label' => true]],
            ['is_active', 'Active', 'boolean', ['render_type' => 'active']],
            ...self::state(),
        ]);
    }

    /** A service's form, then its grid with the buttons that add, change, remove and try a connection. */
    private static function service(Provider $provider): Meta
    {
        $table = IntegrationTables::PREFIX.$provider->key();
        $fields = [];
        $columns = [];
        foreach ($provider->fields() as $field) {
            $config = array_filter(['options' => $field['options'] ?? null, 'help' => $field['help'] ?? null]);
            $fields[] = [$field['key'], $field['label'], self::FIELD_TYPES[$field['type']], array_filter([
                'is_required' => $field['required'] ?? false,
                'default_value' => $field['default'] ?? null,
                'render_type' => in_array($field['type'], ['select', 'secret', 'textarea'], true) ? $field['type'] : null,
                'json_config' => $config ?: null,
            ])];
            if (in_array($field['type'], ['text', 'select', 'number'], true) && count($columns) < 3) {
                $columns[] = [$field['key'], $field['label'], self::FIELD_TYPES[$field['type']]];
            }
        }

        $form = self::made("{$table}_form", "{$provider->label()} connection", 'form', $table, $provider->description(), [
            ['id', 'ID', 'integer', ['is_primary' => true, 'is_show' => false]],
            ['name', 'Name', 'string', ['is_required' => true, 'default_value' => $provider->label(), 'is_label' => true]],
            ...$fields,
            ['is_active', 'Active', 'boolean', ['default_value' => '1']],
        ]);
        $grid = self::made("{$table}_grid", $provider->label(), 'datagrid', $table, $provider->description(), [
            ['id', 'ID', 'integer', ['is_primary' => true, 'is_show' => false]],
            ['name', 'Name', 'string', ['is_criteria' => true, 'is_label' => true]],
            ...$columns,
            ['is_active', 'Active', 'boolean', ['render_type' => 'active']],
            ...self::state(),
        ]);
        self::buttons($grid, $form, ['add', 'edit', 'delete'], [
            ['integration.test', 'Test', 'check', null],
            ...($provider instanceof BankProvider ? [
                ['bank.accounts', 'Get accounts', 'in', 'is_active == true'],
                ['bank.read', 'Read statements', 'download', 'is_active == true'],
            ] : []),
        ]);

        return $grid;
    }

    private static function bankAccounts(): Meta
    {
        $connection = ['is_select' => true, 'ref_meta_id' => self::connections()->id, 'render_type' => 'lookup', 'display_field' => 'name'];
        $form = self::made('bank_account_form', 'Bank account', 'form', 'bank_accounts', 'An account whose statement is loaded from files. Accounts of a connected bank come from the bank.', [
            ['id', 'ID', 'integer', ['is_primary' => true, 'is_show' => false]],
            ['bank_name', 'Bank', 'string', ['is_required' => true]],
            ['account_number', 'Account number', 'string', ['is_required' => true, 'is_label' => true]],
            ['iban', 'IBAN', 'string'],
            ['currency', 'Currency', 'string', ['is_required' => true, 'default_value' => 'MNT', 'render_type' => 'select', 'json_config' => ['options' => ['MNT', 'USD', 'EUR', 'CNY', 'RUB', 'JPY', 'KRW']]]],
            ['name', 'Name', 'string'],
            ['is_active', 'Read its statement', 'boolean', ['default_value' => '1']],
        ]);
        $grid = self::made('bank_accounts_grid', 'Bank accounts', 'datagrid', 'bank_accounts', 'The accounts whose statements are kept.', [
            ['id', 'ID', 'integer', ['is_primary' => true, 'is_show' => false]],
            ['bank_name', 'Bank', 'string', ['is_criteria' => true]],
            ['account_number', 'Account number', 'string', ['is_criteria' => true, 'is_label' => true]],
            ['name', 'Name', 'string', ['is_criteria' => true]],
            ['currency', 'Currency', 'string'],
            ['integration_id', 'Connection', 'integer', $connection],
            ['is_active', 'Read', 'boolean', ['render_type' => 'active']],
            ['last_read_at', 'Last read', 'datetime'],
            ['last_error', 'Last error', 'string'],
        ]);
        self::buttons($grid, $form, ['add', 'edit', 'delete'], [
            ['bank.import', 'Load a statement file', 'upload', 'integration_id == null'],
            ['bank.read_all', 'Read all now', 'download', null],
        ]);

        return $grid;
    }

    private static function bankLines(): Meta
    {
        $account = ['is_select' => true, 'ref_meta_id' => self::bankAccounts()->id, 'render_type' => 'lookup', 'display_field' => 'account_number'];
        $fields = [
            ['id', 'ID', 'integer', ['is_primary' => true, 'is_show' => false]],
            ['posted_at', 'Date', 'datetime', ['is_criteria' => true, 'column_width' => 170]],
            ['bank_account_id', 'Account', 'integer', $account + ['is_criteria' => true]],
            ['direction', 'In or out', 'string', ['is_criteria' => true, 'render_type' => 'select', 'json_config' => ['options' => ['in', 'out']]]],
            ['amount', 'Amount', 'decimal', ['render_type' => 'money']],
            ['currency', 'Currency', 'string'],
            ['balance', 'Balance', 'decimal', ['render_type' => 'money']],
            ['description', 'Description', 'string', ['is_criteria' => true, 'is_label' => true]],
            ['counterparty_name', 'From or to', 'string', ['is_criteria' => true]],
            ['counterparty_account', 'Their account', 'string'],
            ['matched_rule_id', 'Matched by', 'integer', ['is_select' => true, 'ref_meta_id' => self::bankRules()->id, 'render_type' => 'lookup', 'display_field' => 'name']],
            ['matched_record_id', 'Matched record', 'integer'],
            ['matched_at', 'Matched', 'datetime'],
        ];
        $form = self::made('bank_line_form', 'Bank line', 'form', 'bank_transactions', 'One line of a bank statement, as the bank gave it.', $fields);
        $grid = self::made('bank_lines_grid', 'Bank statement', 'datagrid', 'bank_transactions', 'Every line of the accounts’ statements. Incoming money is matched to the record it pays by the matching rules, or by hand.', $fields);
        self::buttons($grid, $form, [], [
            ['bank.match', 'Match', 'check', "direction == 'in' && matched_record_id == null"],
            ['bank.unmatch', 'Undo match', 'undo', 'matched_record_id != null'],
            ['bank.read_all', 'Read all now', 'download', null],
        ]);

        return $grid;
    }

    private static function bankRules(): Meta
    {
        $screens = self::meta('bank_rule_screens', 'Screens a payment can pay', 'datagrid', null, 'Forms with a table of their own, for a matching rule.');
        if ($screens->wasRecentlyCreated) {
            $screens->update(['query_string' => "SELECT m.id, m.name, m.code, m.table_name FROM metas m JOIN meta_types t ON t.id = m.type_id WHERE t.code = 'form' AND m.table_name IS NOT NULL AND m.table_name <> '' AND m.table_name NOT LIKE 'int\\_%' AND m.table_name NOT LIKE 'bank\\_%'"]);
            self::params($screens, [
                ['id', 'ID', 'integer', ['is_primary' => true, 'is_show' => false]],
                ['name', 'Name', 'string', ['is_criteria' => true, 'is_label' => true]],
                ['code', 'Code', 'string', ['is_criteria' => true]],
                ['table_name', 'Table', 'string', ['is_criteria' => true]],
            ]);
        }
        $screen = ['is_select' => true, 'ref_meta_id' => $screens->id, 'render_type' => 'lookup', 'display_field' => 'name'];
        $form = self::made('bank_rule_form', 'Matching rule', 'form', 'bank_match_rules', 'Incoming money marks a record paid when the amounts are the same and the bank’s text holds the record’s reference.', [
            ['id', 'ID', 'integer', ['is_primary' => true, 'is_show' => false]],
            ['name', 'Name', 'string', ['is_required' => true, 'is_label' => true]],
            ['meta_id', 'Records of', 'integer', $screen + ['is_required' => true, 'json_config' => ['help' => 'The form whose records are paid, e.g. invoices.']]],
            ['reference_field', 'Reference column', 'string', ['is_required' => true, 'json_config' => ['help' => 'The column looked for in the bank’s text, e.g. invoice_number.']]],
            ['amount_field', 'Amount column', 'string', ['is_required' => true, 'json_config' => ['help' => 'The column that must equal the money received, e.g. total_amount.']]],
            ['set_field', 'Column that says paid', 'string', ['is_required' => true, 'json_config' => ['help' => 'e.g. status']]],
            ['set_value', 'Its value once paid', 'string', ['is_required' => true, 'json_config' => ['help' => 'e.g. paid']]],
            ['is_active', 'Active', 'boolean', ['default_value' => '1']],
        ]);
        $grid = self::made('bank_rules_grid', 'Matching rules', 'datagrid', 'bank_match_rules', 'How incoming money finds the record it pays.', [
            ['id', 'ID', 'integer', ['is_primary' => true, 'is_show' => false]],
            ['name', 'Name', 'string', ['is_criteria' => true, 'is_label' => true]],
            ['meta_id', 'Records of', 'integer', $screen],
            ['reference_field', 'Reference column', 'string'],
            ['amount_field', 'Amount column', 'string'],
            ['set_field', 'Column that says paid', 'string'],
            ['set_value', 'Its value once paid', 'string'],
            ['is_active', 'Active', 'boolean', ['render_type' => 'active']],
        ]);
        self::buttons($grid, $form, ['add', 'edit', 'delete']);

        return $grid;
    }

    /** @return list<array{0: string, 1: string, 2: string}> how the last call to the service went */
    private static function state(): array
    {
        return [['last_used_at', 'Last used', 'datetime'], ['last_error', 'Last error', 'string'], ['last_error_at', 'Failed', 'datetime']];
    }

    /** The meta with this code, or a new one with these params. */
    private static function made(string $code, string $name, string $type, string $table, string $description, array $params): Meta
    {
        $meta = self::meta($code, $name, $type, $table, $description);
        if ($meta->wasRecentlyCreated) {
            self::params($meta, $params);
        }

        return $meta;
    }

    private static function meta(string $code, string $name, string $type, ?string $table, string $description): Meta
    {
        return Meta::firstOrCreate(['code' => $code], [
            'name' => $name, 'type_id' => MetaType::where('code', $type)->value('id'), 'table_name' => $table, 'description' => $description, 'is_active' => true,
        ]);
    }

    /** @param  list<array{0: string, 1: string, 2: string, 3?: array<string, mixed>}>  $params */
    private static function params(Meta $meta, array $params): void
    {
        foreach ($params as $i => $param) {
            MetaParam::create([
                'main_meta_id' => $meta->id, 'order_number' => $i + 1, 'field_path' => $param[0], 'param_name' => $param[0],
                'label_name' => $param[1], 'data_type' => $param[2], 'is_show' => true, ...($param[3] ?? []),
            ]);
        }
    }

    /**
     * A new grid's buttons: Add, Edit and Delete through the form, and the service buttons
     * [operation, label, icon, the rows it is there for].
     *
     * @param  list<string>  $kinds
     * @param  list<array{0: string, 1: string, 2: string, 3: ?string}>  $services
     */
    private static function buttons(Meta $grid, Meta $form, array $kinds, array $services = []): void
    {
        if (! $grid->wasRecentlyCreated || MetaAction::where('grid_meta_id', $grid->id)->exists()) {
            return;
        }
        $icons = ['add' => 'plus', 'edit' => 'edit', 'delete' => 'trash'];
        $order = 0;
        foreach ($kinds as $kind) {
            $needsRow = $kind !== 'add';
            MetaAction::create([
                'grid_meta_id' => $grid->id, 'action' => $kind, 'label' => ucfirst($kind), 'icon_cls' => $icons[$kind], 'form_meta_id' => $form->id,
                'needs_row' => $needsRow, 'show_in_row' => $needsRow, 'show_in_toolbar' => ! $needsRow, 'order_number' => ++$order,
                'json_config' => $needsRow ? ['params' => ['id' => 'id']] : null,
            ]);
        }
        foreach ($services as [$service, $label, $icon, $when]) {
            MetaAction::create([
                'grid_meta_id' => $grid->id, 'action' => 'service', 'label' => $label, 'icon_cls' => $icon, 'form_meta_id' => $form->id,
                'needs_row' => ServiceActions::OPERATIONS[$service]['needs_row'], 'show_in_row' => false, 'show_in_toolbar' => true, 'order_number' => ++$order,
                'json_config' => array_filter(['service' => $service, 'when' => $when]),
            ]);
        }
    }

    /** A group of the app's menu, made when it isn't there. */
    private static function group(Meta $app, string $key, string $label, string $icon): int
    {
        return self::item($app, "group_{$key}", $label, $icon)->id;
    }

    private static function menu(Meta $app, string $key, string $label, string $icon, Meta $screen, ?int $group = null): void
    {
        self::item($app, $key, $label, $icon, ['ref_meta_id' => $screen->id, 'parent_id' => $group]);
    }

    /** @param  array<string, mixed>  $values */
    private static function item(Meta $app, string $key, string $label, string $icon, array $values = []): MetaParam
    {
        return MetaParam::firstOrCreate(['main_meta_id' => $app->id, 'field_path' => $key], [
            'param_name' => $key, 'label_name' => $label, 'data_type' => 'string', 'icon_cls' => $icon, 'is_show' => true,
            'order_number' => (int) MetaParam::where('main_meta_id', $app->id)->max('order_number') + 1, ...$values,
        ]);
    }
}
