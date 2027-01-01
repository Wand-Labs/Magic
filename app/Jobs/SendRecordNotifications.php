<?php

namespace App\Jobs;

use App\Jobs\Middleware\InCustomer;
use App\Models\User;
use App\Support\CustomerSchema;
use App\Support\Notifier;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Traits\Localizable;

/** Sends what notification metas say about a record that changed, as the record was then (Notifier). */
class SendRecordNotifications implements ShouldQueue
{
    use Localizable, Queueable;

    /** Once: a second try would notify the people the first one reached again. */
    public int $tries = 1;

    public ?int $customerId;

    public string $inLocale;

    /**
     * @param  list<int>  $ruleIds  the notification metas
     * @param  array<string, mixed>|null  $record
     * @param  array<string, mixed>|null  $before
     */
    public function __construct(public array $ruleIds, public int $recordId, public ?array $record, public ?array $before, public ?int $statusId, public ?int $actorId)
    {
        $this->customerId = CustomerSchema::current()?->id;
        $this->inLocale = App::getLocale();
    }

    /** @return list<object> */
    public function middleware(): array
    {
        return [new InCustomer];
    }

    public function handle(): void
    {
        $this->withLocale($this->inLocale, fn () => Notifier::deliver(
            $this->ruleIds, $this->record === null ? null : (object) $this->record, $this->recordId,
            $this->actorId ? User::find($this->actorId) : null, $this->before === null ? null : (object) $this->before, $this->statusId,
        ));
    }
}
