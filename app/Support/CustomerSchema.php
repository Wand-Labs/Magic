<?php

namespace App\Support;

use App\Models\Customer;
use Closure;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * The company a request (or job, or command) works in. All data is in one database; this only
 * remembers which company row is current.
 */
class CustomerSchema
{
    private static ?Customer $current = null;

    public static function use(Customer $customer): void
    {
        self::$current = $customer;
    }

    public static function current(): ?Customer
    {
        return self::$current;
    }

    /** Runs $work inside $customer, then goes back to the customer before (also when it throws). */
    public static function run(Customer $customer, Closure $work): mixed
    {
        $before = self::$current;
        self::use($customer);
        try {
            return $work();
        } finally {
            $before ? self::use($before) : self::forget();
        }
    }

    public static function forget(): void
    {
        self::$current = null;
    }
}
