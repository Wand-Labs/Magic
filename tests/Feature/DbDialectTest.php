<?php

namespace Tests\Feature;

use App\Support\CoreStructure;
use App\Support\DbDialect;
use Tests\TestCase;

class DbDialectTest extends TestCase
{
    private function usePostgresConfig(): void
    {
        config([
            'database.connections.customer' => ['driver' => 'pgsql', 'search_path' => 'cust_a', 'database' => 'app'],
            'database.connections.main' => ['driver' => 'pgsql', 'search_path' => 'public', 'database' => 'app'],
        ]);
    }

    public function test_postgres_names_a_customer_by_its_search_path_and_searches_ignoring_case(): void
    {
        $this->usePostgresConfig();

        $this->assertTrue(DbDialect::isPostgres());
        $this->assertTrue(DbDialect::hasSchemas());
        $this->assertSame('search_path', DbDialect::schemaKey());
        $this->assertSame('cust_a', DbDialect::schemaOf());
        $this->assertSame('public', DbDialect::schemaOf('main'));
        $this->assertSame('ilike', DbDialect::like());
        $this->assertSame(config('customers.core_file'), CoreStructure::coreFile());
        $this->assertSame(config('customers.main_file'), CoreStructure::mainFile());
    }
}
