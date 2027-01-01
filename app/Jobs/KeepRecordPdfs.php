<?php

namespace App\Jobs;

use App\Jobs\Middleware\InCustomer;
use App\Models\Meta;
use App\Models\User;
use App\Support\CustomerSchema;
use App\Support\Documents;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Traits\Localizable;

/** Makes the PDFs a saved record's document fields keep (Documents::keep). */
class KeepRecordPdfs implements ShouldQueue
{
    use Localizable, Queueable;

    public ?int $customerId;

    public string $inLocale;

    public function __construct(public int $formId, public string $table, public int $recordId, public ?int $userId)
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
        $form = Meta::find($this->formId);
        if ($form) {
            $this->withLocale($this->inLocale, fn () => Documents::keep($form, $this->table, $this->recordId, $this->userId ? User::find($this->userId) : null));
        }
    }
}
