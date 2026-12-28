<?php

namespace Tests\Feature;

use App\Models\Meta;
use App\Models\MetaType;
use App\Support\AppFiles;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use RuntimeException;
use Tests\TestCase;

class AppFilesTest extends TestCase
{
    use RefreshDatabase;

    public function test_an_app_goes_to_files_and_back(): void
    {
        $type = fn (string $code) => MetaType::where('code', $code)->value('id');
        $grid = Meta::create(['code' => 'af_grid', 'name' => 'Orders', 'type_id' => $type('datagrid'), 'query_string' => 'select 1']);
        $app = Meta::create(['code' => 'af_app', 'name' => 'App', 'type_id' => $type('app'), 'json_config' => ['home_meta_id' => $grid->id]]);
        $app->params()->create(['code' => 'orders', 'name' => 'Orders', 'ref_meta_id' => $grid->id, 'order_number' => 1, 'field_path' => 'orders', 'param_name' => 'orders', 'data_type' => 'string']);
        $path = storage_path('framework/testing/app-files');
        File::deleteDirectory($path);
        $read = fn () => collect(File::allFiles($path))->mapWithKeys(fn ($f) => [$f->getRelativePathname() => $f->getContents()])->sortKeys()->all();

        $this->assertSame(2, AppFiles::export('af_app', $path));
        $first = $read();
        $this->assertSame(['Nothing to change.'], AppFiles::import($path));

        $grid->refresh()->update(['name' => 'Changed', 'query_string' => 'select 2']);
        AppFiles::import($path, true);
        $this->assertSame('Changed', $grid->refresh()->name);
        AppFiles::import($path);
        $this->assertSame(['Orders', 'select 1'], [$grid->refresh()->name, $grid->query_string]);
        AppFiles::export('af_app', $path);
        $this->assertSame($first, $read());

        // Gone from the database: the files bring it back, linked again.
        Meta::whereIn('code', ['af_app', 'af_grid'])->delete();
        AppFiles::import($path);
        $this->assertSame('select 1', Meta::where('code', 'af_grid')->first()->query_string);

        File::put("{$path}/app.json", '{"app":"other"}');
        $this->expectException(RuntimeException::class);
        AppFiles::export('af_app', $path);
    }
}
