<?php

namespace Tests\Feature\Documentation;

use App\Support\Documentation\Rag\GuideChunks;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\File;
use Modules\Core\Filament\Pages\CoreDocumentation;
use Modules\Core\Models\Organization;
use Modules\Core\Models\Site;
use Modules\Core\Models\User;
use Modules\FieldOps\Filament\Pages\FieldOpsDocumentation;
use Modules\Mailing\Filament\Pages\MailingDocumentation;
use RuntimeException;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/**
 * CLA-726: RAG foundations. `docs:export-chunks` turns every in-app user guide into one chunk per
 * anchored section (the contract in docs/rag/README.md), and the eval set points at real chunks.
 */
class ExportDocumentationChunksTest extends TestCase
{
    use RefreshDatabase;
    use SeedsPanelSites;

    private const KEYS = [
        'id', 'module', 'locale', 'title', 'heading_path', 'text', 'url', 'urls', 'audience', 'access',
        'source_path', 'content_hash', 'commit',
    ];

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedPanelSites();
        foreach (GuideChunks::ROLES as $role) {
            Role::findOrCreate($role, 'web');
        }
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    /** The filter a retriever applies: at least one allowed role and no denied role. */
    private static function opens(array $rule, array $roles): bool
    {
        return array_intersect($roles, $rule['allow']) !== [] && array_intersect($roles, $rule['deny']) === [];
    }

    private function export(string $name = 'chunks.jsonl'): string
    {
        $path = storage_path('framework/testing/'.$name);
        File::ensureDirectoryExists(dirname($path));

        $this->artisan('docs:export-chunks', ['--output' => $path, '--commit' => 'abc1234'])->assertSuccessful();

        return $path;
    }

    /** @return array<string, array<string, mixed>> chunks by id */
    private function chunks(): array
    {
        $chunks = [];
        foreach (file($this->export(), FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) as $line) {
            $chunk = json_decode($line, true, flags: JSON_THROW_ON_ERROR);
            $this->assertArrayNotHasKey($chunk['id'], $chunks, "duplicate id {$chunk['id']}");
            $chunks[$chunk['id']] = $chunk;
        }

        return $chunks;
    }

    public function test_the_export_is_byte_for_byte_repeatable(): void
    {
        $first = $this->export('first.jsonl');
        $second = $this->export('second.jsonl');

        $this->assertGreaterThan(100, count(file($first)));
        $this->assertSame(hash_file('sha256', $first), hash_file('sha256', $second));
    }

    public function test_every_chunk_follows_the_contract(): void
    {
        foreach ($this->chunks() as $id => $chunk) {
            $this->assertSame(self::KEYS, array_keys($chunk), $id);
            [$module, $locale, $anchor] = explode(':', $id, 3);
            $this->assertSame([$module, $locale], [$chunk['module'], $chunk['locale']], $id);
            $this->assertNotSame('', $chunk['text'], $id);
            $this->assertStringNotContainsString('[[', $chunk['text'], $id);
            $this->assertSame('#'.$anchor, strstr($chunk['url'], '#'), $id);
            $this->assertContains($chunk['url'], $chunk['urls'], $id);
            $this->assertSame(array_keys($chunk['urls']), array_keys($chunk['access']), $id);
            $this->assertSame('end-user', $chunk['audience'], $id);
            $this->assertFileExists(base_path($chunk['source_path']), $id);
            $this->assertSame(hash('sha256', $chunk['text']), $chunk['content_hash'], $id);
            $this->assertSame('abc1234', $chunk['commit'], $id);
            $this->assertNotEmpty($chunk['heading_path'], $id);
        }
    }

    public function test_a_chunk_reads_like_the_guide_section_with_real_button_names(): void
    {
        $chunk = $this->chunks()['Safety:en:action-inspection-regenerate_pdf'];

        $this->assertSame('/documentation/safety#action-inspection-regenerate_pdf', $chunk['url']);
        $this->assertSame('Regenerate PDF', end($chunk['heading_path']));
        $this->assertSame('Safety', $chunk['heading_path'][0]);
    }

    public function test_dutch_guides_are_exported_in_dutch(): void
    {
        $chunks = $this->chunks();

        $this->assertSame('nl', $chunks['Safety:nl:overview']['locale']);
        $this->assertNotSame($chunks['Safety:en:overview']['text'], $chunks['Safety:nl:overview']['text']);
    }

    public function test_access_lists_the_roles_each_guide_page_lets_in_per_panel(): void
    {
        $chunks = $this->chunks();

        foreach ($chunks as $id => $chunk) {
            foreach ($chunk['access'] as $panel => $rule) {
                $this->assertSame(['allow', 'deny'], array_keys($rule), "{$id} on {$panel}");
                // Clients never reach the panels (EnsurePanelAccess), whatever a page's canAccess() says.
                $this->assertNotContains('client', $rule['allow'], "{$id} on {$panel}");
            }
        }

        $this->assertSame(['super_admin'], $chunks['Core:en:overview']['access']['admin']['allow']);
        $this->assertSame(['super_admin'], $chunks['BertelsUsers:en:overview']['access']['bertels']['allow']);

        $fieldOps = $chunks['FieldOps:en:overview']['access']['admin'];
        $this->assertContains('technician', $fieldOps['allow']);
        $this->assertContains('admin', $fieldOps['allow']);
        $this->assertNotContains('viewer', $fieldOps['allow']);

        $website = $chunks['Website:en:overview']['access'];
        $this->assertSame(['admin', 'bertels'], array_keys($website));
        $this->assertContains('viewer', $website['admin']['allow']);
        $this->assertContains('technician', $website['admin']['deny']);
        $this->assertContains('client', $website['admin']['deny']);
    }

    /**
     * Users hold several roles and some roles take access away (technician, client), so the rule
     * is "an allowed role and no denied role". Real requests by users with two roles must agree.
     */
    public function test_access_holds_for_users_with_several_roles(): void
    {
        $this->withoutVite();
        config(['core.panel_mfa_enforced' => false]);
        $chunks = $this->chunks();

        $cases = [
            ['Mailing', MailingDocumentation::class, ['admin', 'technician']],
            ['Mailing', MailingDocumentation::class, ['viewer', 'client']],
            ['Mailing', MailingDocumentation::class, ['viewer', 'hr_manager']],
            ['FieldOps', FieldOpsDocumentation::class, ['technician', 'viewer']],
            ['Core', CoreDocumentation::class, ['super_admin', 'technician']],
        ];

        foreach ($cases as [$module, $page, $roles]) {
            $user = User::factory()->create(['organization_id' => Organization::claesenId(), 'is_active' => true]);
            $user->syncRoles($roles);
            $this->actingAs($user);
            Filament::setCurrentPanel(Filament::getPanel('admin'));

            $expected = self::opens($chunks["{$module}:en:overview"]['access']['admin'], $roles);
            $status = $this->get($page::getUrl(panel: 'admin'))->getStatusCode();

            $this->assertSame($expected, $status === 200, $module.' '.implode('+', $roles)." got {$status}");
        }
    }

    public function test_the_export_leaves_no_user_signed_in_and_writes_nothing(): void
    {
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $users = User::query()->count();
        $roles = Role::query()->count();

        $this->export();

        $this->assertNull(Auth::user());
        $this->assertSame('admin', Filament::getCurrentPanel()?->getId());
        $this->assertSame($users, User::query()->count());
        $this->assertSame($roles, Role::query()->count());
    }

    public function test_the_export_fails_when_a_panel_site_is_missing(): void
    {
        Site::query()->where('key', config('organizations.panel_sites.bertels'))->delete();

        $this->expectException(RuntimeException::class);
        GuideChunks::all('abc1234');
    }

    public function test_tables_and_code_keep_their_structure_in_the_text(): void
    {
        $html = '<h2 id="who">Who</h2><table><thead><tr><th>Role</th><th>Can</th></tr></thead>'
            .'<tbody><tr><td>Admin</td><td>Everything</td></tr></tbody></table>'
            .'<h3 id="cmd">Command</h3><pre><code>php artisan a'."\n".'php artisan b</code></pre>';

        $sections = GuideChunks::sections($html, 'Guide');

        $this->assertSame("Role | Can\nAdmin | Everything", $sections[0]['text']);
        $this->assertSame(['Guide', 'Who', 'Command'], $sections[1]['heading_path']);
        $this->assertSame("php artisan a\nphp artisan b", $sections[1]['text']);
    }

    public function test_the_eval_set_points_at_exported_chunks(): void
    {
        $chunks = $this->chunks();
        $files = array_merge(
            glob(base_path('docs/rag/eval/*.jsonl')),
            glob(base_path('docs/rag/eval/holdout/*.jsonl')),
        );
        $this->assertNotEmpty($files);

        foreach ($files as $file) {
            $locale = basename($file, '.jsonl');
            foreach (file($file, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) as $number => $line) {
                $case = json_decode($line, true, flags: JSON_THROW_ON_ERROR);
                $where = basename($file).':'.($number + 1);

                $this->assertSame(['question', 'expected', 'source'], array_keys($case), $where);
                $this->assertNotSame('', $case['question'], $where);
                $this->assertNotEmpty($case['expected'], $where);
                foreach ($case['expected'] as $id) {
                    $this->assertArrayHasKey($id, $chunks, "{$where}: {$id} is not an exported chunk");
                    $this->assertSame($locale, $chunks[$id]['locale'], $where);
                }
            }
        }
    }
}
