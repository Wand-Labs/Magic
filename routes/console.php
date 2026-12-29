<?php

use App\Models\Customer;
use App\Models\CustomerUser;
use App\Models\Role;
use App\Models\Schedule as ScheduleModel;
use App\Models\User;
use App\Support\AppFiles;
use App\Support\Banks;
use App\Support\CodeFiles;
use App\Support\Contents;
use App\Support\CoreStructure;
use App\Support\Customers;
use App\Support\CustomerSchema;
use App\Support\DbDialect;
use App\Support\DefaultMetas;
use App\Support\ExchangeRates;
use App\Support\PasswordLinks;
use App\Support\ScheduledForms;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

/**
 * Runs the scheduled forms that are due now, or with a code, that schedule now whether or
 * not it is due. The scheduler below calls it every minute.
 */
Artisan::command('forms:run-scheduled {code? : Run this schedule now, due or not}', function (?string $code = null) {
    if ($code !== null) {
        $schedule = ScheduleModel::where('code', $code)->first();
        if (! $schedule) {
            $this->error("There is no schedule \"{$code}\".");

            return 1;
        }
        $results = [$code => ScheduledForms::runSchedule($schedule)];
    } else {
        $results = ScheduledForms::runDue();
    }

    foreach ($results as $scheduleCode => $runs) {
        foreach ($runs as $run) {
            $this->line("{$scheduleCode}: {$run['process']} over {$run['view']}: {$run['created']} saved, ".count($run['failed']).' failed.'.($run['message'] ? " {$run['message']}" : ''));
        }
    }

    return 0;
})->purpose('Run the scheduled forms that are due');

Schedule::command('customers:each forms:run-scheduled')->everyMinute()->withoutOverlapping()->onOneServer();

/** Mongolbank's exchange rates, fetched once and written into the company (App\Support\ExchangeRates). */
Artisan::command('rates:mongolbank', function () {
    $this->info(ExchangeRates::readMongolbank().' rates kept.');
})->purpose('Read Mongolbank exchange rates');

// Mongolbank publishes in the late afternoon; the morning run catches a missed day.
Schedule::command('customers:each rates:mongolbank')->twiceDaily(9, 18)->timezone(ExchangeRates::TIMEZONE)->withoutOverlapping()->onOneServer();

/** Deletes uploads that no record holds, a day after they came: forms closed without saving. */
Artisan::command('contents:prune', function () {
    $this->info(Contents::pruneStale().' unattached files deleted.');
})->purpose('Delete uploads never saved to a record');

Schedule::command('customers:each contents:prune')->daily()->onOneServer();

/** Writes database/schema/customer-core.sql from this schema: what every new customer schema starts from. */
Artisan::command('customers:dump-main', function () {
    // MySQL's file, or PostgreSQL's own (CoreStructure::mainFile).
    file_put_contents(CoreStructure::mainFile(), CoreStructure::dumpMain());
    $this->info('Wrote '.CoreStructure::mainFile());
})->purpose('Write the main schema structure the single edition builds an empty database from');

Artisan::command('customers:dump-core', function () {
    file_put_contents(CoreStructure::coreFile(), CoreStructure::dump());
    $this->info('Wrote '.CoreStructure::coreFile());
})->purpose('Write the core structure new customer schemas are made from');

/** Writes database/schema/default-metas.json from this customer: the apps every new customer starts with. */
Artisan::command('customers:dump-default-metas', function () {
    file_put_contents(config('customers.default_metas_file'), DefaultMetas::dump());
    $this->info('Wrote '.config('customers.default_metas_file'));
})->purpose('Write the default apps new customers start with');

/** Puts the default apps into every customer (or one, by code); with --replace, those already there are replaced. */
Artisan::command('customers:default-metas {--customer= : Only this customer code} {--replace : Replace default metas that are already there}', function () {
    $customers = Customer::query()->when($this->option('customer'), fn ($q, $code) => $q->where('code', $code))->orderBy('id')->get();
    foreach ($customers as $customer) {
        $result = CustomerSchema::run($customer, fn () => DefaultMetas::install(null, (bool) $this->option('replace')));
        $this->line("{$customer->code}: {$result['metas']} metas added".($result['warnings'] ? ', '.count($result['warnings']).' warnings:' : '.'));
        foreach ($result['warnings'] as $warning) {
            $this->warn("  {$warning}");
        }
    }
})->purpose('Install the default apps into existing customers');

/**
 * Runs the customer migrations in every customer's schema (or one, by code), going on after a
 * failure; the main schema's own migrations run apart (migrate --database=main --path=database/migrations/main).
 */
Artisan::command('customers:migrate {--customer= : Only this customer code}', function () {
    $failed = false;
    $customers = Customer::query()->when($this->option('customer'), fn ($q, $code) => $q->where('code', $code))->orderBy('id')->get();
    foreach ($customers as $customer) {
        try {
            CustomerSchema::run($customer, fn () => Artisan::call('migrate', ['--database' => 'customer', '--path' => 'database/migrations', '--force' => true]));
            $this->line("{$customer->code}: ok");
        } catch (Throwable $e) {
            $failed = true;
            $this->error("{$customer->code}: FAILED {$e->getMessage()}");
        }
    }

    return $failed ? 1 : 0;
})->purpose('Migrate every customer schema');

/**
 * Runs an artisan command once in every customer (or only one, by code), each inside its schema;
 * a failure in one is reported and the others still run. The scheduler runs customer work this way.
 */
Artisan::command('customers:each {name : The command to run} {--only= : Only this customer code}', function (string $name) {
    $failed = false;
    $customers = Customer::query()->when($this->option('only'), fn ($q, $code) => $q->where('code', $code))->orderBy('id')->get();
    foreach ($customers as $customer) {
        try {
            CustomerSchema::run($customer, fn () => Artisan::call($name, [], $this->output));
        } catch (Throwable $e) {
            $failed = true;
            $this->error("{$customer->code}: FAILED {$e->getMessage()}");
        }
    }

    return $failed ? 1 : 0;
})->purpose('Run a command in every customer');

/**
 * Sets up the single edition (APP_SINGLE=true) on a migrated database: its one customer in this
 * same database, and the first administrator, who gets an email (and the link here) to set their
 * password. Safe to run again: what is there already is kept.
 */
Artisan::command('app:single-setup {--name= : The organisation\'s name} {--admin-email= : The first administrator\'s email} {--admin-name= : Their name}', function () {
    if (! Customers::single()) {
        $this->warn('APP_SINGLE is not true in .env: sign-up stays open until it is.');
    }
    $email = Str::lower(trim((string) $this->option('admin-email')));
    if (! filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $this->error('Give the first administrator\'s --admin-email.');

        return 1;
    }

    // An empty database is built by the migrations.
    if (! Schema::hasTable('metas')) {
        $this->line('Empty database: running the migrations.');
        $this->call('migrate', ['--force' => true]);
    }

    $customer = Customers::only() ?? Customer::create([
        'code' => config('customers.first_code'),
        'name' => $this->option('name') ?: config('app.name'),
        'schema_name' => DbDialect::schemaOf('customer'),
    ]);
    $user = User::where('email', $email)->first()
        ?? User::startAccount(['name' => $this->option('admin-name') ?: Str::before($email, '@'), 'email' => $email, 'password' => Str::random(40)]);
    CustomerUser::firstOrCreate(['customer_id' => $customer->id, 'user_id' => $user->id], ['joined_at' => now()]);
    CustomerSchema::run($customer, function () use ($user) {
        $admin = Role::firstOrCreate(['code' => Role::ADMIN], ['name' => 'Administrator']);
        $user->roles()->syncWithoutDetaching([$admin->id]);
        // The default apps (those already there are kept).
        $installed = DefaultMetas::install($user);
        $this->line("Default apps: {$installed['metas']} metas added.");
    });

    $sent = PasswordLinks::send($user);
    $this->info("{$customer->name} is ready; {$user->email} is its administrator.");
    $this->line($sent['email_sent'] ? 'A set-password email is on its way.' : 'The email could not be sent. Set the password here:');
    if ($sent['link']) {
        $this->line($sent['link']);
    }

    return 0;
})->purpose('Set up the single edition: its one customer and first administrator');

Artisan::command('metas:export {--app= : Code of one app: its screens too} {--path=metas}', function () {
    $path = base_path($this->option('path'));
    $app = $this->option('app');
    $count = $app ? AppFiles::export($app, $path) : CodeFiles::export($path);
    $this->info($app ? "Wrote {$count} metas of {$app}." : "Wrote {$count} queries and scripts.");
})->purpose('Write metas, queries and scripts to files');

Artisan::command('metas:import {--path=metas} {--dry-run}', function () {
    $path = base_path($this->option('path'));
    $dryRun = (bool) $this->option('dry-run');
    // A folder with app.json holds one app's metas too.
    $lines = is_file("{$path}/app.json") ? AppFiles::import($path, $dryRun) : CodeFiles::import($path, $dryRun);
    foreach ($lines as $line) {
        $this->line($line);
    }
})->purpose('Load metas, queries and scripts from files');

/** Reads the bank statements and matches incoming money (App\Support\Banks, BankMatcher). */
Artisan::command('bank:read', function () {
    $counts = Banks::readAll();
    $this->info("{$counts['accounts']} accounts read, {$counts['lines']} new lines, {$counts['matched']} matched, {$counts['failed']} failed.");
})->purpose('Read bank statements and match payments');

Schedule::command('customers:each bank:read')->dailyAt('06:00')->timezone(Banks::TIMEZONE)->withoutOverlapping()->onOneServer();
