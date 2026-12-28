<?php

namespace Tests\Feature;

use App\Models\Meta;
use App\Models\MetaType;
use App\Support\CodeFiles;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

class CodeBlocksTest extends TestCase
{
    use RefreshDatabase;

    private function meta(string $code, array $more = []): Meta
    {
        return Meta::create(['code' => $code, 'name' => $code, 'type_id' => MetaType::where('code', 'datagrid')->value('id')] + $more);
    }

    public function test_a_query_is_stored_apart_and_can_be_shared(): void
    {
        $one = $this->meta('cb_one', ['query_string' => 'select 1', 'load_expression_string' => 'a()']);
        $two = $this->meta('cb_two');
        DB::table('meta_query_map')->insert(['meta_id' => $two->id, 'query_id' => DB::table('queries')->where('code', 'cb_one')->value('id')]);

        $two->refresh()->update(['query_string' => 'select 2']);

        $this->assertSame('select 2', $one->refresh()->query_string);
        $this->assertSame('a()', Meta::find($one->id)->toArray()['load_expression_string']);

        $one->update(['query_string' => null]);
        $this->assertSame('select 2', $two->refresh()->query_string);
    }

    public function test_export_and_import_keep_the_files_the_same(): void
    {
        $one = $this->meta('cb_one', ['query_string' => "select 1\n", 'event_expression_string' => 'b()']);
        $path = storage_path('framework/testing/metas');
        $read = fn () => collect(File::allFiles($path))->mapWithKeys(fn ($f) => [$f->getRelativePathname() => $f->getContents()])->sortKeys()->all();

        CodeFiles::export($path);
        $first = $read();
        File::put("{$path}/queries/cb_one.sql", 'select 3');

        $this->assertContains('update queries/cb_one', CodeFiles::import($path, true));
        $this->assertSame("select 1\n", $one->refresh()->query_string);
        CodeFiles::import($path);
        $this->assertSame('select 3', $one->refresh()->query_string);

        File::put("{$path}/queries/cb_one.sql", "select 1\n");
        CodeFiles::import($path);
        CodeFiles::export($path);
        $this->assertSame($first, $read());
        File::deleteDirectory($path);
    }
}
