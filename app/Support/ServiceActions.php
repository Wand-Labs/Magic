<?php

namespace App\Support;

use App\Models\Integration;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * What a grid's service buttons (MetaAction "service", json_config.service) can do with the outside
 * services: each operation works on the records of the tables it names. One either finishes, with
 * a message for the person, or asks for something first (a text, one of a list, a file) and is
 * run again with the answer.
 */
class ServiceActions
{
    private const CHOICES = 50;

    /**
     * By json_config.service: tables ends in * for a prefix; needs_row says the button works on a picked record.
     *
     * @var array<string, array{label: string, tables: list<string>, needs_row: bool}>
     */
    public const OPERATIONS = [
        'integration.test' => ['label' => 'Test a connection', 'tables' => ['int_*'], 'needs_row' => true],
        'bank.accounts' => ['label' => 'Get the bank’s accounts', 'tables' => ['int_*_bank'], 'needs_row' => true],
        'bank.read' => ['label' => 'Read a bank’s statements now', 'tables' => ['int_*_bank'], 'needs_row' => true],
        'bank.read_all' => ['label' => 'Read all bank statements now', 'tables' => ['bank_accounts', 'bank_transactions'], 'needs_row' => false],
        'bank.import' => ['label' => 'Load a bank statement file', 'tables' => ['bank_accounts'], 'needs_row' => true],
        'bank.match' => ['label' => 'Match a bank line to a record', 'tables' => ['bank_transactions'], 'needs_row' => true],
        'bank.unmatch' => ['label' => 'Undo a bank line’s match', 'tables' => ['bank_transactions'], 'needs_row' => true],
    ];

    /** Whether the operation works on this table's records. */
    public static function worksOn(string $service, string $table): bool
    {
        return collect(self::OPERATIONS[$service]['tables'] ?? [])->contains(fn (string $pattern) => fnmatch($pattern, $table));
    }

    /**
     * Runs an operation.
     *
     * @param  array{answer?: ?string, search?: ?string, file?: ?UploadedFile}  $input
     * @return array{message: string}|array{ask: array{type: 'text'|'pick'|'file', label: string, hint?: ?string, required?: bool, options?: list<array{id: string, label: string}>}}
     *
     * @throws RuntimeException with words meant for the person, when it can't be done
     */
    public static function run(string $service, string $table, ?int $id, array $input, ?User $user): array
    {
        return match ($service) {
            'integration.test' => self::test(self::integration($id), $input['answer'] ?? null),
            'bank.accounts' => self::accounts(self::integration($id)),
            'bank.read' => self::read(self::integration($id)->id),
            'bank.read_all' => self::read(null),
            'bank.import' => self::import($id, $input['file'] ?? null),
            'bank.match' => self::match($id, $input['answer'] ?? null, trim((string) ($input['search'] ?? '')), $user),
            'bank.unmatch' => self::unmatch($id, $user),
            default => throw new RuntimeException(__('This button does something this version doesn’t know.')),
        };
    }

    /** @return array<string, mixed> */
    private static function test(Integration $integration, ?string $to): array
    {
        $provider = $integration->provider();
        $ask = $provider->testTo();
        if ($ask !== null && $to === null) {
            return ['ask' => ['type' => 'text', 'label' => $ask['label'], 'hint' => $ask['help'] ?? null, 'required' => $ask['required'] ?? false]];
        }
        $to = trim((string) $to) ?: null;
        throw_if(($ask['required'] ?? false) && $to === null, RuntimeException::class, __('Fill in where to send the test.'));

        return ['message' => $integration->track(fn () => $provider->test($integration, $to))];
    }

    /** @return array{message: string} */
    private static function accounts(Integration $integration): array
    {
        $count = Banks::refreshAccounts($integration);

        return ['message' => trans_choice('{0} The bank listed no accounts.|{1} The bank listed 1 account.|[2,*] The bank listed :count accounts.', $count)];
    }

    /** @return array{message: string} */
    private static function read(?int $integrationId): array
    {
        $counts = Banks::readAll($integrationId);
        $message = __(':accounts accounts read, :lines new lines, :matched matched.', $counts);
        // Why is on the account or connection that failed.
        throw_if($counts['failed'] > 0, RuntimeException::class, $message.' '.__(':failed could not be read: see their last error.', $counts));

        return ['message' => $message];
    }

    /** @return array<string, mixed> */
    private static function import(?int $id, ?UploadedFile $file): array
    {
        $account = DB::table('bank_accounts')->find($id) ?? throw new RuntimeException(__('Record not found.'));
        throw_if($account->integration_id !== null, RuntimeException::class, __('This account is read from the bank; statement files are for accounts without a bank connection.'));
        if (! $file) {
            return ['ask' => ['type' => 'file', 'label' => __('Statement file'), 'hint' => __('The Excel or CSV statement from your internet bank. Lines already kept are not added again.'), 'required' => true]];
        }
        $extension = strtolower($file->getClientOriginalExtension());
        $extension = $extension === 'txt' ? 'csv' : $extension;
        $map = BankStatementImport::preview($file->getRealPath(), $extension, null, $account)['map'];
        $counts = BankStatementImport::import($account, $file->getRealPath(), $extension, $map);

        return ['message' => __(':lines lines in the file, :new new, :matched matched.', $counts)];
    }

    /**
     * Asks which record the line pays: those the rules suggest first, then open ones of the same
     * amount, or, searching, those whose reference has the text. The answer is "rule:record".
     *
     * @return array<string, mixed>
     */
    private static function match(?int $id, ?string $answer, string $search, ?User $user): array
    {
        if ($answer !== null) {
            [$ruleId, $recordId] = [...explode(':', $answer, 2), ''];
            throw_if(! ctype_digit($ruleId) || ! ctype_digit($recordId), RuntimeException::class, __('Pick a record.'));
            BankMatcher::apply((int) $id, (int) $ruleId, (int) $recordId, $user);

            return ['message' => __('The line is matched and the record marked paid.')];
        }

        $line = DB::table('bank_transactions')->find($id) ?? throw new RuntimeException(__('Record not found.'));
        throw_if($line->direction !== 'in', RuntimeException::class, __('Only incoming money can be matched.'));
        throw_if($line->matched_record_id !== null, RuntimeException::class, __('This line is already matched.'));
        $rules = DB::table('bank_match_rules')->where('is_active', true)->orderBy('id')->get();
        throw_if($rules->isEmpty(), RuntimeException::class, __('Add a matching rule first: it says which records a payment can pay.'));

        $options = [];
        foreach ($rules as $rule) {
            $target = BankMatcher::target($rule);
            $suggested = BankMatcher::candidates($rule, $line);
            $rows = BankMatcher::open($rule, $target)
                ->where(fn ($q) => $q->when($search !== '',
                    fn ($q) => $q->whereLike($rule->reference_field, '%'.addcslashes($search, '\\%_').'%'),
                    fn ($q) => $q->where($rule->amount_field, $line->amount)->orWhereIn($target['key'], $suggested)))
                ->limit(self::CHOICES)->get([$target['key'].' as id', $rule->reference_field.' as reference', $rule->amount_field.' as amount']);
            foreach ($rows as $row) {
                $isSuggested = in_array($row->id, $suggested, false);
                $options[] = [
                    'id' => "{$rule->id}:{$row->id}",
                    'label' => ($isSuggested ? '★ ' : '').implode(' · ', array_filter([$row->reference, number_format((float) $row->amount, 2), $rule->name])),
                    'first' => $isSuggested ? 0 : 1,
                ];
            }
        }

        return ['ask' => [
            'type' => 'pick',
            'label' => __('Record it pays'),
            'hint' => $search === '' ? __('★ fits the line’s text. Type a reference to look among all open records.') : null,
            'required' => true,
            'options' => collect($options)->sortBy('first')->take(self::CHOICES)->map(fn (array $o) => ['id' => $o['id'], 'label' => $o['label']])->values()->all(),
        ]];
    }

    /** @return array{message: string} */
    private static function unmatch(?int $id, ?User $user): array
    {
        BankMatcher::undo((int) $id, $user);

        return ['message' => __('The match is undone.')];
    }

    private static function integration(?int $id): Integration
    {
        $integration = Integration::find($id) ?? throw new RuntimeException(__('Record not found.'));
        throw_unless($integration->provider(), RuntimeException::class, __('This kind of integration is no longer offered.'));

        return $integration;
    }
}
