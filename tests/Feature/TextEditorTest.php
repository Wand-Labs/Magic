<?php

namespace Tests\Feature;

use App\Models\Meta;
use App\Models\MetaParam;
use App\Models\MetaType;
use App\Models\User;
use App\Support\Documents;
use App\Support\RichText;
use App\Support\Xlsx;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/** Text editor fields: formatted text kept as cleaned HTML, plain where only text fits. */
class TextEditorTest extends TestCase
{
    use RefreshDatabase;

    /** @return array<string, array{string, string}> */
    public static function texts(): array
    {
        return [
            'formatting stays' => ['<h2>Шаардлага</h2><p style="color: red; text-align: center">A <b>bold</b><br>line</p><ul><li>One</li></ul>', '<h2>Шаардлага</h2><p style="text-align: center">A <b>bold</b><br>line</p><ul><li>One</li></ul>'],
            'scripts go' => ['<p onclick="x()">Hi<script>alert(1)</script><img src=x onerror=alert(1)><svg><style>x</style></svg></p>', '<p>Hi</p>'],
            'only safe links' => ['<p><a href="java&#10;script:alert(1)">a</a><a href="https://a.mn/?b=1&amp;c=2" onclick="x()">b</a></p>', '<p><a>a</a><a href="https://a.mn/?b=1&amp;c=2" target="_blank" rel="noopener noreferrer">b</a></p>'],
            'escaped text stays text' => ['<p>&lt;script&gt; 1 &lt; 2</p>', '<p>&lt;script&gt; 1 &lt; 2</p>'],
            'plain text becomes paragraphs' => ["A & B < 3\nnext\n\nLast", '<p>A &amp; B &lt; 3<br>next</p><p>Last</p>'],
        ];
    }

    #[DataProvider('texts')]
    public function test_html_is_cleaned_to_a_few_tags(string $given, string $kept): void
    {
        $this->assertSame($kept, RichText::clean($given));
        $this->assertSame($kept, RichText::clean($kept));
    }

    public function test_a_form_keeps_it_cleaned_and_a_document_prints_it(): void
    {
        $user = User::factory()->admin()->create();
        Sanctum::actingAs($user);
        $meta = Meta::create(['code' => 'te_notes', 'name' => 'Notes', 'type_id' => MetaType::where('code', 'model')->value('id'), 'is_active' => true]);
        foreach ([['title', 'string', null], ['body', 'text', 'editor']] as $i => [$field, $type, $render]) {
            MetaParam::create(['main_meta_id' => $meta->id, 'order_number' => $i + 1, 'field_path' => $field, 'param_name' => $field, 'data_type' => $type, 'render_type' => $render, 'is_show' => true]);
        }
        $this->postJson("/api/metas/{$meta->id}/structure/apply")->assertOk();
        $meta->refresh();

        $id = $this->postJson("/api/metas/{$meta->id}/data", ['title' => '<b>x</b>', 'body' => '<p>First <b>bold</b></p><p>Second<script>x</script></p>'])->assertCreated()->json('id');
        $row = DB::table($meta->table_name)->find($id);
        $this->assertSame(['<b>x</b>', '<p>First <b>bold</b></p><p>Second</p>'], [$row->title, $row->body]);

        $layout = Documents::normalize(['sections' => [
            ['kind' => 'free', 'height' => 20, 'elements' => [['type' => 'field', 'field' => 'body'], ['type' => 'text', 'text' => 'Says {body}']]],
            ['kind' => 'text', 'text' => "Note {title}\n\n{body}"],
        ]]);
        $html = Documents::html($meta, $layout, [Documents::record($meta, $id, $user)]);
        $this->assertSame(2, substr_count($html, '<div class="rich"><p>First <b>bold</b></p><p>Second</p></div>'));
        $this->assertStringContainsString("Says First bold<br>\nSecond", $html);
        $this->assertStringContainsString('<p>Note &lt;b&gt;x&lt;/b&gt;</p>', $html);

        // An Excel file has the text alone; one brought in is cleaned too.
        $file = tempnam(sys_get_temp_dir(), 'test').'.xlsx';
        file_put_contents($file, $this->get("/api/metas/{$meta->id}/export")->assertOk()->getContent());
        $this->assertContains("First bold\nSecond", Xlsx::read($file)[1]);
        $sheet = UploadedFile::fake()->createWithContent('rows.xlsx', Xlsx::write('Sheet1', ['title', 'body'], [['Two', '<p onclick="x()">In</p>']]));
        $this->post("/api/metas/{$meta->id}/import", ['file' => $sheet])->assertOk();
        $this->assertDatabaseHas($meta->table_name, ['title' => 'Two', 'body' => '<p>In</p>']);
    }
}
